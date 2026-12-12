<?php

namespace App\Modules\Pigrb\Evaluation;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\EvaluationHistorique;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Vie d'une évaluation : BROUILLON → SOUMISE → A_CORRIGER | VALIDEE.
 *
 * On n'évalue qu'un risque actif dont la fiche est validée, et une seule évaluation est en cours
 * par fiche. Une évaluation validée ne se modifie plus : on en crée une nouvelle version.
 * L'auteur (pigrb.risque.evaluer) ne valide pas sa propre évaluation (pigrb.risque.valider).
 * Les valeurs calculées viennent toujours de CalculRisque, avec la méthode en vigueur.
 */
final class CycleEvaluation
{
    /**
     * action => [statuts de départ, statut d'arrivée, permission, motif obligatoire]
     *
     * @var array<string, array{0: list<StatutEvaluation>, 1: StatutEvaluation, 2: string, 3: bool}>
     */
    public const ACTIONS = [
        'soumettre' => [[StatutEvaluation::Brouillon, StatutEvaluation::ACorriger], StatutEvaluation::Soumise, 'pigrb.risque.evaluer', false],
        'demander_correction' => [[StatutEvaluation::Soumise], StatutEvaluation::ACorriger, 'pigrb.risque.valider', true],
        'valider' => [[StatutEvaluation::Soumise], StatutEvaluation::Validee, 'pigrb.risque.valider', false],
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly SaisieEvaluation $saisie,
        private readonly Taches $taches,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, FicheRisque $fiche, array $entree): Evaluation
    {
        $this->exigerPermission($moi, 'pigrb.risque.evaluer', $fiche);
        if ($raison = $this->obstacle($fiche)) {
            throw new ConflictHttpException($raison);
        }
        $methode = $this->methodeEnVigueur();
        $valide = $this->saisie->valider($entree, $fiche);

        return DB::transaction(function () use ($fiche, $methode, $valide): Evaluation {
            DB::select('SELECT pg_advisory_xact_lock(?)', [$fiche->id]);
            $numero = Evaluation::query()->where('fiche_id', $fiche->id)->max('numero');
            $evaluation = new Evaluation([
                'uuid' => (string) Str::uuid(),
                'fiche_id' => $fiche->id,
                'numero' => (is_numeric($numero) ? (int) $numero : 0) + 1,
                'statut' => StatutEvaluation::Brouillon,
            ]);
            $this->appliquer($evaluation, $valide, $methode);
            $this->tracer($evaluation, 'creer', null, 'Évaluation créée.');
            $this->journal->enregistrer('pigrb.evaluation.creer', 'evaluation', $evaluation->uuid, null,
                SaisieEvaluation::enSaisie($evaluation) + ['score' => $evaluation->score, 'classe' => $evaluation->classe]);

            return $evaluation;
        });
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, Evaluation $evaluation, array $entree): void
    {
        $this->exigerPermission($moi, 'pigrb.risque.evaluer', $evaluation->fiche);
        if ($evaluation->cree_par !== $moi->id) {
            throw new AuthorizationException('Seul l\'auteur de l\'évaluation peut la modifier.');
        }
        if (! $evaluation->statut->modifiable()) {
            throw new ConflictHttpException($evaluation->statut === StatutEvaluation::Validee
                ? 'Une évaluation validée ne se modifie plus : créez une nouvelle évaluation.'
                : 'Une évaluation ne se modifie qu\'en brouillon ou quand une correction est demandée.');
        }
        $methode = $this->methodeEnVigueur();
        $avant = SaisieEvaluation::enSaisie($evaluation);
        $valide = $this->saisie->valider($entree, $evaluation->fiche, $evaluation);

        DB::transaction(function () use ($evaluation, $avant, $valide, $methode): void {
            $this->appliquer($evaluation, $valide, $methode);
            $ecarts = SaisieEvaluation::ecarts($avant, SaisieEvaluation::enSaisie($evaluation));
            if ($ecarts === []) {
                throw ValidationException::withMessages(['evaluation' => 'Aucune valeur n\'a été modifiée.']);
            }
            $this->tracer($evaluation, 'modifier', $evaluation->statut, null, $ecarts);
            $this->journal->enregistrer('pigrb.evaluation.modifier', 'evaluation', $evaluation->uuid,
                array_map(fn (array $e) => $e['avant'], $ecarts), array_map(fn (array $e) => $e['apres'], $ecarts));
        });
    }

    public function transition(CompteUtilisateur $moi, Evaluation $evaluation, string $action, ?string $motif): void
    {
        [$departs, $arrivee, $permission, $motifObligatoire] = self::ACTIONS[$action];
        if (! in_array($evaluation->statut, $departs, true)) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel de l\'évaluation.');
        }
        $this->exigerPermission($moi, $permission, $evaluation->fiche);

        $estAuteur = $evaluation->cree_par === $moi->id;
        if ($action === 'soumettre' && ! $estAuteur) {
            throw new AuthorizationException('Seul l\'auteur de l\'évaluation peut la soumettre.');
        }
        if ($action !== 'soumettre' && $estAuteur) {
            throw new AuthorizationException('Vous ne pouvez pas valider votre propre évaluation.');
        }

        if ($action === 'soumettre') {
            $erreurs = [];
            if ($evaluation->probabilite === null) {
                $erreurs['probabilite'] = 'Renseignez la probabilité avant de soumettre.';
            }
            if ($evaluation->justification === null) {
                $erreurs['justification'] = 'Justifiez l\'évaluation avant de la soumettre.';
            }
            if ($evaluation->score === null && ! isset($erreurs['probabilite'])) {
                $erreurs['impacts'] = 'La criticité doit être calculable : saisissez au moins un impact défavorable avec son montant et le PIB.';
            }
            if ($erreurs !== []) {
                throw ValidationException::withMessages($erreurs);
            }
        }

        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        if (($motifObligatoire || ($action === 'soumettre' && $evaluation->statut === StatutEvaluation::ACorriger)) && $motif === null) {
            throw ValidationException::withMessages(['motif' => 'Le motif est obligatoire.']);
        }

        DB::transaction(function () use ($moi, $evaluation, $action, $arrivee, $motif): void {
            $avant = $evaluation->statut;
            $evaluation->statut = $arrivee;
            if ($action === 'valider') {
                $evaluation->validee_par = $moi->id;
                $evaluation->validee_le = now()->toImmutable();
            }
            $evaluation->save();
            $this->tracer($evaluation, $action, $avant, $motif);
            $this->journal->enregistrer('pigrb.evaluation.'.$action, 'evaluation', $evaluation->uuid,
                ['statut' => $avant->value], array_filter(['statut' => $arrivee->value, 'motif' => $motif]));
            $this->notifier($moi, $evaluation, $action, $avant, $motif);
        });
    }

    /** Prévient les validateurs d'une évaluation soumise, ou son auteur de la décision. */
    private function notifier(CompteUtilisateur $moi, Evaluation $evaluation, string $action, StatutEvaluation $avant, ?string $motif): void
    {
        $fiche = $evaluation->fiche;
        $nom = "Évaluation n° {$evaluation->numero} de {$fiche->reference}";
        $lien = '/evaluations/'.$evaluation->uuid;
        switch ($action) {
            case 'soumettre':
                $this->taches->auxTitulaires('pigrb.risque.valider', [$moi->id, $evaluation->cree_par], Taches::VALIDER,
                    $avant === StatutEvaluation::ACorriger ? "{$nom} corrigée, à valider" : "{$nom} à valider",
                    "L'évaluation du risque « {$fiche->intitule} » attend sa validation.", $lien);
                break;
            case 'demander_correction':
                $this->taches->auCompte($evaluation->cree_par, $moi->id, Taches::CORRIGER, "{$nom} à corriger", 'Correction demandée : '.$motif, $lien);
                break;
            case 'valider':
                $this->taches->auCompte($evaluation->cree_par, $moi->id, Taches::DECISION, "{$nom} validée",
                    "L'évaluation du risque « {$fiche->intitule} » est validée.", $lien);
                break;
        }
    }

    /** Une évaluation validée est visible de tous ceux qui voient la fiche ; un brouillon, de son seul auteur. */
    public function visible(CompteUtilisateur $moi, Evaluation $evaluation, FicheRisque $fiche): bool
    {
        if ($evaluation->statut === StatutEvaluation::Validee || $evaluation->cree_par === $moi->id) {
            return true;
        }

        return $evaluation->statut !== StatutEvaluation::Brouillon
            && ($this->couvre($moi, 'pigrb.risque.evaluer', $fiche) || $this->couvre($moi, 'pigrb.risque.valider', $fiche));
    }

    /** @return list<string> */
    public function actionsPossibles(CompteUtilisateur $moi, Evaluation $evaluation, FicheRisque $fiche): array
    {
        $possibles = [];
        $estAuteur = $evaluation->cree_par === $moi->id;
        if ($estAuteur && $evaluation->statut->modifiable() && $this->couvre($moi, 'pigrb.risque.evaluer', $fiche)) {
            $possibles[] = 'modifier';
        }
        foreach (self::ACTIONS as $action => [$departs, , $permission]) {
            if (in_array($evaluation->statut, $departs, true) && $this->couvre($moi, $permission, $fiche)
                && ($action === 'soumettre' ? $estAuteur : ! $estAuteur)) {
                $possibles[] = $action;
            }
        }

        return $possibles;
    }

    /** Le compte peut-il ouvrir une nouvelle évaluation de cette fiche maintenant ? */
    public function peutEvaluer(CompteUtilisateur $moi, FicheRisque $fiche): bool
    {
        return $this->couvre($moi, 'pigrb.risque.evaluer', $fiche) && $this->obstacle($fiche) === null
            && MethodeEvaluation::enVigueur() !== null;
    }

    /** Raison pour laquelle la fiche ne peut pas recevoir de nouvelle évaluation, ou null. */
    public function obstacle(FicheRisque $fiche): ?string
    {
        if ($fiche->statut_circuit !== StatutCircuit::Valide || $fiche->statut_risque !== StatutRisque::Actif) {
            return 'Seul un risque actif dont la fiche est validée peut être évalué.';
        }
        if (Evaluation::query()->where('fiche_id', $fiche->id)->where('statut', '<>', StatutEvaluation::Validee->value)->exists()) {
            return 'Une évaluation de ce risque est déjà en cours : terminez-la avant d\'en ouvrir une autre.';
        }

        return null;
    }

    public function methodeEnVigueur(): MethodeEvaluation
    {
        return MethodeEvaluation::enVigueur()
            ?? throw new ConflictHttpException('Aucune version de la méthode d\'évaluation n\'est en vigueur.');
    }

    /**
     * Enregistre la saisie et les valeurs calculées, puis remplace impacts et sources.
     *
     * @param  array{colonnes: array<string, mixed>, impacts: list<array<string, mixed>>, mesures: list<array<string, mixed>>, sources: list<int>}  $valide
     */
    private function appliquer(Evaluation $evaluation, array $valide, MethodeEvaluation $methode): void
    {
        $r = (new CalculRisque($methode->methode()))->evaluer(SaisieEvaluation::pourCalcul($valide['colonnes'], $valide['impacts']));
        $brut = $r['brut'];
        $residuel = $r['residuel'];

        $evaluation->fill($valide['colonnes']);
        $evaluation->fill([
            'methode_id' => $methode->id,
            'niveau_probabilite' => $brut['niveau_probabilite']->entier(),
            'niveau_impact' => $brut['niveau_impact']->entier(),
            'score' => $brut['score']->entier(),
            'classe' => $brut['classe']->calcule() ? $brut['classe']->valeur : null,
            'alerte_exceptionnelle' => $brut['alerte_exceptionnelle'],
            'perte_potentielle' => $brut['perte_potentielle']->nombre(),
            'perte_attendue' => $brut['perte_attendue']->nombre(),
            'impact_pib_residuel' => $residuel['impact_pib']->nombre(),
            'niveau_probabilite_residuel' => $residuel['niveau_probabilite']->entier(),
            'niveau_impact_residuel' => $residuel['niveau_impact']->entier(),
            'score_residuel' => $residuel['score']->entier(),
            'classe_residuelle' => $residuel['classe']->calcule() ? $residuel['classe']->valeur : null,
            'perte_attendue_residuelle' => $residuel['perte_attendue']->nombre(),
            'variation_criticite' => $residuel['variation']->nombre(),
            'unite_montant' => CalculRisque::UNITE_MONTANT,
            'calculs' => self::trace($r),
        ]);
        $evaluation->save();

        $evaluation->impacts()->delete();
        foreach ($valide['impacts'] as $rang => $impact) {
            $evaluation->impacts()->create($impact + [
                'ordre' => $rang + 1,
                'impact_pib' => $r['impacts'][$rang]['impact_pib']->nombre(),
                'niveau' => $r['impacts'][$rang]['niveau']->entier(),
            ]);
        }
        $evaluation->mesures()->delete();
        foreach ($valide['mesures'] as $rang => $mesure) {
            $evaluation->mesures()->create($mesure + ['ordre' => $rang + 1]);
        }
        $evaluation->sources()->sync($valide['sources']);
        $evaluation->unsetRelations();
    }

    /**
     * Trace JSON du calcul : pour chaque grandeur, valeur, statut, raison et formule.
     *
     * @param  array{methode: string, impacts: list<array{impact_pib: Resultat, niveau: Resultat}>, brut: array<string, Resultat|int|bool|null>, residuel: array<string, Resultat>}  $r
     * @return array<string, mixed>
     */
    public static function trace(array $r): array
    {
        $enTableau = fn (array $groupe) => array_map(fn ($v) => $v instanceof Resultat ? $v->enTableau() : $v, $groupe);

        return [
            'methode' => $r['methode'],
            'unite_montant' => CalculRisque::UNITE_MONTANT,
            'impacts' => array_map($enTableau, $r['impacts']),
            'brut' => $enTableau($r['brut']),
            'residuel' => $enTableau($r['residuel']),
        ];
    }

    /** @param  array<string, array{avant: mixed, apres: mixed}>|null  $modifications */
    private function tracer(Evaluation $evaluation, string $action, ?StatutEvaluation $avant, ?string $commentaire, ?array $modifications = null): void
    {
        EvaluationHistorique::query()->create([
            'evaluation_id' => $evaluation->id,
            'action' => $action,
            'statut_avant' => $avant?->value,
            'statut_apres' => $evaluation->statut->value,
            'commentaire' => $commentaire,
            'modifications' => $modifications,
        ]);
    }

    /** Registre commun à toute la DEAMB : la permission vaut pour tous les risques (voir FichesVisibles). */
    private function couvre(CompteUtilisateur $moi, string $permission, FicheRisque $fiche): bool
    {
        return $this->autorisation->possede($moi, $permission);
    }

    private function exigerPermission(CompteUtilisateur $moi, string $permission, FicheRisque $fiche): void
    {
        if (! $this->couvre($moi, $permission, $fiche)) {
            throw new AuthorizationException('Votre rôle ne permet pas cette action.');
        }
    }
}
