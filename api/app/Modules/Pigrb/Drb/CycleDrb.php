<?php

namespace App\Modules\Pigrb\Drb;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\DrbHistorique;
use App\Modules\Pigrb\Models\DrbRisque;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Circuit d'une DRB : BROUILLON → SOUMISE → VALIDEE ou REJETEE (motif) ; REJETEE ou VALIDEE →
 * BROUILLON ; VALIDEE → DIFFUSEE par une action humaine explicite. La sélection proposée par les
 * critères est corrigée à la main (motif) ; la production fige le document soumis. La personne
 * qui valide n'a ni créé, ni produit, ni soumis la DRB.
 */
final class CycleDrb
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly SelectionDrb $selection,
        private readonly DocumentDrb $document,
        private readonly Taches $taches,
    ) {}

    public function peutPreparer(CompteUtilisateur $moi): bool
    {
        return $this->autorisation->possede($moi, CatalogueDrb::PERMISSION_PREPARER);
    }

    public function peutValider(CompteUtilisateur $moi): bool
    {
        return $this->autorisation->possede($moi, CatalogueDrb::PERMISSION_VALIDER);
    }

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): Drb
    {
        $this->exigerPreparation($moi);
        $valide = $this->valider($entree, true);

        return DB::transaction(function () use ($valide): Drb {
            $exercice = is_numeric($valide['exercice'] ?? null) ? (int) $valide['exercice'] : 0;
            $drb = Drb::query()->create([
                'uuid' => (string) Str::uuid(),
                'reference' => $this->prochaineReference($exercice),
                'exercice' => $exercice,
                'intitule' => $valide['intitule'] ?? '',
                'synthese' => $valide['synthese'] ?? null,
                'statut' => 'BROUILLON',
            ]);
            $this->tracer($drb, 'creer', null, null);
            $this->journal->enregistrer('pigrb.drb.creer', 'drb', $drb->uuid, null, ['reference' => $drb->reference, 'exercice' => $exercice]);

            return $drb;
        });
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, Drb $drb, array $entree): void
    {
        $this->exigerPreparation($moi);
        $this->exigerBrouillon($drb);
        $valide = $this->valider($entree, false);
        $avant = [];
        $apres = [];
        foreach ($valide as $champ => $valeur) {
            if ($drb->getAttribute($champ) !== $valeur) {
                $avant[$champ] = $drb->getAttribute($champ);
                $apres[$champ] = $valeur;
            }
        }
        if ($apres === []) {
            throw ValidationException::withMessages(['drb' => 'Aucune valeur n\'a été modifiée.']);
        }
        DB::transaction(function () use ($drb, $avant, $apres): void {
            $drb->update($apres + ['a_produire' => true]);
            $this->tracer($drb, 'modifier', $drb->statut, null);
            $this->journal->enregistrer('pigrb.drb.modifier', 'drb', $drb->uuid, $avant, $apres);
        });
    }

    /**
     * Retient ou écarte un risque candidat. Revenir à la proposition des critères efface la
     * décision ; s'en écarter demande un motif.
     */
    public function decider(CompteUtilisateur $moi, Drb $drb, string $ficheUuid, bool $retenu, ?string $motif): void
    {
        $this->exigerPreparation($moi);
        $this->exigerBrouillon($drb);
        $candidat = null;
        foreach ($this->selection->candidats() as $c) {
            if ($c['fiche']->uuid === $ficheUuid) {
                $candidat = $c;
            }
        }
        if ($candidat === null) {
            throw ValidationException::withMessages(['fiche' => 'Seul un risque actif à fiche validée peut figurer dans la DRB.']);
        }
        $propose = $candidat['criteres'] !== [];
        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        $ecart = $retenu !== $propose;
        if ($ecart && ($motif === null || mb_strlen($motif) < 5)) {
            throw ValidationException::withMessages(['motif' => $retenu
                ? 'Le motif est obligatoire pour retenir un risque qu\'aucun critère ne propose (5 caractères au moins).'
                : 'Le motif est obligatoire pour écarter un risque proposé par les critères (5 caractères au moins).']);
        }
        DB::transaction(function () use ($moi, $drb, $candidat, $propose, $retenu, $ecart, $motif): void {
            DrbRisque::query()->updateOrCreate(
                ['drb_id' => $drb->id, 'fiche_id' => $candidat['fiche']->id],
                ['propose' => $propose, 'criteres' => $candidat['criteres'], 'retenu' => $retenu,
                    'motif' => $ecart ? $motif : null, 'decide_par' => $ecart ? $moi->id : null],
            );
            $drb->update(['a_produire' => true]);
            $this->tracer($drb, $retenu ? 'retenir' : 'ecarter', $drb->statut, $candidat['fiche']->reference.($motif !== null && $ecart ? ' : '.$motif : ''));
            $this->journal->enregistrer('pigrb.drb.selection', 'drb', $drb->uuid, null,
                ['fiche' => $candidat['fiche']->reference, 'retenu' => $retenu, 'motif' => $ecart ? $motif : null]);
        });
    }

    /**
     * Lignes de sélection à jour : critères actuels, décisions manuelles conservées.
     *
     * @return list<array{fiche: FicheRisque, evaluation: Evaluation|null, criteres: list<string>, propose: bool, retenu: bool, motif: string|null, decide: bool}>
     */
    public function lignes(Drb $drb): array
    {
        $decisions = DrbRisque::query()->where('drb_id', $drb->id)->whereNotNull('decide_par')->get()->keyBy('fiche_id');
        $lignes = [];
        foreach ($this->selection->candidats() as $c) {
            $propose = $c['criteres'] !== [];
            $decision = $decisions->get($c['fiche']->id);
            $lignes[] = $c + [
                'propose' => $propose,
                'retenu' => $decision !== null ? $decision->retenu : $propose,
                'motif' => $decision?->motif,
                'decide' => $decision !== null,
            ];
        }

        return $lignes;
    }

    /** Produit le document : la sélection du moment est enregistrée et le contenu figé. */
    public function produire(CompteUtilisateur $moi, Drb $drb): void
    {
        $this->exigerPreparation($moi);
        $this->exigerBrouillon($drb);
        $lignes = $this->lignes($drb);
        if (! array_filter($lignes, fn (array $l) => $l['retenu'])) {
            throw ValidationException::withMessages(['risques' => 'Aucun risque n\'est retenu : la DRB ne peut pas être produite.']);
        }
        DB::transaction(function () use ($moi, $drb, $lignes): void {
            $maintenant = now()->utc();
            $contenu = $this->document->construire($drb, array_map(fn (array $l) => [
                'fiche' => $l['fiche'], 'evaluation' => $l['evaluation'], 'criteres' => $l['criteres'],
                'retenu' => $l['retenu'], 'propose' => $l['propose'], 'motif' => $l['motif'],
            ], $lignes), $moi->agent->nomComplet(), $maintenant->toIso8601ZuluString());

            $gardees = [];
            foreach ($lignes as $l) {
                if (! $l['retenu'] && ! $l['decide'] && ! $l['propose']) {
                    continue;
                }
                $ligne = DrbRisque::query()->updateOrCreate(
                    ['drb_id' => $drb->id, 'fiche_id' => $l['fiche']->id],
                    ['propose' => $l['propose'], 'criteres' => $l['criteres'], 'retenu' => $l['retenu'], 'motif' => $l['motif']],
                );
                $gardees[] = $ligne->id;
            }
            DrbRisque::query()->where('drb_id', $drb->id)->whereNotIn('id', $gardees)->delete();

            $drb->update([
                'contenu' => $contenu,
                'numero_production' => $drb->numero_production + 1,
                'a_produire' => false,
                'produite_le' => $maintenant,
                'produite_par' => $moi->id,
            ]);
            $this->tracer($drb, 'produire', $drb->statut, sprintf('Production %d : %d risque(s) retenu(s).', $drb->numero_production, count(array_filter($lignes, fn (array $l) => $l['retenu']))));
            $this->journal->enregistrer('pigrb.drb.produire', 'drb', $drb->uuid, null, ['production' => $drb->numero_production]);
        });
    }

    public function transition(CompteUtilisateur $moi, Drb $drb, string $action, ?string $motif): void
    {
        if (! array_key_exists($action, CatalogueDrb::TRANSITIONS)) {
            throw ValidationException::withMessages(['action' => 'Action inconnue.']);
        }
        [$depart, $arrivee] = CatalogueDrb::TRANSITIONS[$action];
        if (in_array($action, ['valider', 'rejeter', 'diffuser'], true)) {
            if (! $this->peutValider($moi)) {
                throw new AuthorizationException('Permission requise : '.CatalogueDrb::PERMISSION_VALIDER.'.');
            }
        } else {
            $this->exigerPreparation($moi);
        }
        if (! in_array($drb->statut, $depart, true)) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel de la DRB.');
        }
        if (in_array($action, ['valider', 'rejeter'], true) && in_array($moi->id, [$drb->cree_par, $drb->produite_par, $drb->soumise_par], true)) {
            throw new AuthorizationException('Séparation des fonctions : la DRB est validée par une personne qui ne l\'a ni créée, ni produite, ni soumise.');
        }
        if ($action === 'soumettre' && ($drb->contenu === null || $drb->a_produire)) {
            throw ValidationException::withMessages(['drb' => 'Produisez la DRB après la dernière modification avant de la soumettre.']);
        }
        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        if (in_array($action, ['rejeter', 'diffuser'], true) && ($motif === null || mb_strlen($motif) < 5)) {
            throw ValidationException::withMessages(['motif' => $action === 'rejeter'
                ? 'Le motif du rejet est obligatoire (5 caractères au moins).'
                : 'Indiquez à qui et comment la DRB est diffusée (5 caractères au moins).']);
        }

        DB::transaction(function () use ($moi, $drb, $action, $arrivee, $motif): void {
            $avant = $drb->statut;
            $maintenant = now()->utc();
            $colonnes = ['statut' => $arrivee];
            match ($action) {
                'soumettre' => $colonnes += ['soumise_le' => $maintenant, 'soumise_par' => $moi->id, 'motif' => null],
                'valider' => $colonnes += ['decidee_le' => $maintenant, 'decidee_par' => $moi->id],
                'rejeter' => $colonnes += ['decidee_le' => $maintenant, 'decidee_par' => $moi->id, 'motif' => $motif],
                'diffuser' => $colonnes += ['diffusee_le' => $maintenant, 'diffusee_par' => $moi->id],
                default => null,
            };
            $drb->update($colonnes);
            $this->tracer($drb, $action, $avant, $motif);
            $this->journal->enregistrer('pigrb.drb.'.$action, 'drb', $drb->uuid, ['statut' => $avant], ['statut' => $arrivee, 'motif' => $motif]);
            $this->notifier($moi, $drb, $action, $motif);
        });
    }

    /** Prévient les validateurs d'une DRB soumise, ou ses préparateurs de la décision. */
    private function notifier(CompteUtilisateur $moi, Drb $drb, string $action, ?string $motif): void
    {
        $nom = "DRB {$drb->reference}";
        $lien = '/drb/'.$drb->uuid;
        switch ($action) {
            case 'soumettre':
                $this->taches->auxTitulaires(CatalogueDrb::PERMISSION_VALIDER, [$moi->id, $drb->cree_par, $drb->produite_par], Taches::VALIDER,
                    "{$nom} à valider", "La déclaration de l'exercice {$drb->exercice} attend sa validation.", $lien);
                break;
            case 'valider':
                $this->taches->auCompte($drb->cree_par, $moi->id, Taches::DECISION, "{$nom} validée",
                    'La déclaration est validée ; sa diffusion reste une action distincte.', $lien);
                break;
            case 'rejeter':
                $this->taches->auCompte($drb->cree_par, $moi->id, Taches::CORRIGER, "{$nom} rejetée", 'Motif : '.$motif, $lien);
                break;
            case 'diffuser':
                $this->taches->auCompte($drb->cree_par, $moi->id, Taches::DECISION, "{$nom} diffusée", 'Mention : '.$motif, $lien);
                break;
        }
    }

    /** Supprime un brouillon jamais soumis, par son auteur. */
    public function supprimer(CompteUtilisateur $moi, Drb $drb): void
    {
        $this->exigerPreparation($moi);
        if ($drb->statut !== 'BROUILLON' || $drb->soumise_le !== null || $drb->cree_par !== $moi->id) {
            throw new ConflictHttpException('Seul l\'auteur peut supprimer une DRB en brouillon jamais soumise.');
        }
        DB::transaction(function () use ($drb): void {
            $this->journal->enregistrer('pigrb.drb.supprimer', 'drb', $drb->uuid, ['reference' => $drb->reference], null);
            $drb->delete();
        });
    }

    /** @return list<string> */
    public function actions(CompteUtilisateur $moi, Drb $drb): array
    {
        $actions = [];
        $prepare = $this->peutPreparer($moi);
        $valide = $this->peutValider($moi);
        $separe = ! in_array($moi->id, [$drb->cree_par, $drb->produite_par, $drb->soumise_par], true);
        if ($prepare && $drb->statut === 'BROUILLON') {
            $actions[] = 'modifier';
            $actions[] = 'produire';
            if ($drb->contenu !== null && ! $drb->a_produire) {
                $actions[] = 'soumettre';
            }
            if ($drb->soumise_le === null && $drb->cree_par === $moi->id) {
                $actions[] = 'supprimer';
            }
        }
        if ($valide && $separe && $drb->statut === 'SOUMISE') {
            $actions[] = 'valider';
            $actions[] = 'rejeter';
        }
        if ($valide && $drb->statut === 'VALIDEE') {
            $actions[] = 'diffuser';
        }
        if ($prepare && in_array($drb->statut, ['REJETEE', 'VALIDEE'], true)) {
            $actions[] = 'reprendre';
        }

        return $actions;
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    private function valider(array $entree, bool $creation): array
    {
        $champs = $creation ? ['exercice', 'intitule', 'synthese'] : ['intitule', 'synthese'];
        $presents = array_intersect_key($entree, array_flip($champs));
        if (! $creation && array_key_exists('exercice', $entree)) {
            throw ValidationException::withMessages(['exercice' => 'L\'exercice d\'une DRB ne change pas : créez-en une autre.']);
        }
        $requis = $creation ? 'required' : 'sometimes';
        $valide = Validator::make($presents, [
            'exercice' => [$requis, 'integer', 'between:2000,2100'],
            'intitule' => [$requis, 'string', 'min:5', 'max:255'],
            'synthese' => ['nullable', 'string', 'max:20000'],
        ])->validate();
        $resultat = [];
        foreach ($valide as $champ => $valeur) {
            if (is_string($champ)) {
                $resultat[$champ] = $champ === 'exercice' ? $valeur : (is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null);
            }
        }

        return $resultat;
    }

    private function exigerPreparation(CompteUtilisateur $moi): void
    {
        if (! $this->peutPreparer($moi)) {
            throw new AuthorizationException('Permission requise : '.CatalogueDrb::PERMISSION_PREPARER.'.');
        }
    }

    private function exigerBrouillon(Drb $drb): void
    {
        if ($drb->statut !== 'BROUILLON') {
            throw new ConflictHttpException('La DRB n\'est modifiable qu\'en brouillon.');
        }
    }

    private function tracer(Drb $drb, string $action, ?string $avant, ?string $commentaire): void
    {
        DrbHistorique::query()->create([
            'drb_id' => $drb->id,
            'action' => $action,
            'statut_avant' => $avant,
            'statut_apres' => $drb->statut,
            'commentaire' => $commentaire === null ? null : mb_substr($commentaire, 0, 2000),
            'cree_par' => auth()->id(),
        ]);
    }

    private function prochaineReference(int $exercice): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.drb.reference'))");
        $prefixe = 'DRB-'.$exercice.'-';
        $derniere = Drb::query()->where('reference', 'like', $prefixe.'%')->orderByDesc('reference')->value('reference');
        $numero = is_string($derniere) ? ((int) substr($derniere, strlen($prefixe))) + 1 : 1;

        return $prefixe.str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
    }
}
