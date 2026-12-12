<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Models\FicheCommentaire;
use App\Modules\Pigrb\Models\FicheHistorique;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Vie d'une fiche du registre :
 * BROUILLON → SOUMIS → A_CORRIGER | VALIDE_TECHNIQUE → VALIDE → CLOTURE.
 * Une fiche à corriger est resoumise par son auteur ; le superviseur peut aussi renvoyer en
 * correction une fiche validée techniquement.
 *
 * Séparation des fonctions : l'auteur ne vérifie ni ne valide sa fiche, et la validation finale
 * n'est pas faite par la personne qui a validé techniquement. Toute étape est inscrite à
 * l'historique de la fiche et au journal d'audit.
 */
final class CycleFiche
{
    /**
     * action => [statuts de départ, statut d'arrivée, permission, motif obligatoire]
     *
     * @var array<string, array{0: list<StatutCircuit>, 1: StatutCircuit, 2: string, 3: bool}>
     */
    public const ACTIONS = [
        'soumettre' => [[StatutCircuit::Brouillon, StatutCircuit::ACorriger], StatutCircuit::Soumis, 'pigrb.risque.saisir', false],
        'demander_correction' => [[StatutCircuit::Soumis, StatutCircuit::ValideTechnique], StatutCircuit::ACorriger, '', true],
        'valider_technique' => [[StatutCircuit::Soumis], StatutCircuit::ValideTechnique, 'pigrb.risque.valider_technique', false],
        'valider' => [[StatutCircuit::ValideTechnique], StatutCircuit::Valide, 'pigrb.risque.valider', false],
        'cloturer' => [[StatutCircuit::Valide], StatutCircuit::Cloture, 'pigrb.risque.cloturer', true],
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly SaisieFiche $saisie,
        private readonly Taches $taches,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): FicheRisque
    {
        // Le formulaire ne demande pas la structure : c'est celle de l'affectation de l'auteur.
        if (! is_string($entree['structure_uuid'] ?? null)) {
            $structure = $moi->agent->affectationEnCours()->with('structure')->first()?->structure;
            if ($structure === null) {
                throw ValidationException::withMessages([
                    'structure_uuid' => 'Votre fiche agent n\'a pas d\'affectation en cours : indiquez la structure concernée.',
                ]);
            }
            $entree['structure_uuid'] = $structure->uuid;
        }
        $fiche = new FicheRisque($this->saisie->valider($entree));
        $this->exigerPermission($moi, 'pigrb.risque.saisir');

        return DB::transaction(function () use ($fiche): FicheRisque {
            $fiche->uuid = (string) Str::uuid();
            $fiche->reference = $this->prochaineReference();
            $fiche->statut_circuit = StatutCircuit::Brouillon;
            $fiche->save();
            $this->tracer($fiche, 'creer', null, 'Fiche créée.');
            $this->journal->enregistrer('pigrb.fiche.creer', 'fiche_risque', $fiche->uuid, null, SaisieFiche::enSaisie($fiche));

            return $fiche;
        });
    }

    /**
     * Modification partielle par l'auteur, tant que la fiche est en brouillon ou à corriger.
     * Les anciennes et nouvelles valeurs vont à l'historique et au journal.
     *
     * @param  array<string, mixed>  $entree
     */
    public function modifier(CompteUtilisateur $moi, FicheRisque $fiche, array $entree): void
    {
        $this->exigerAuteurModifiable($moi, $fiche);
        $avant = SaisieFiche::enSaisie($fiche);
        $fiche->fill($this->saisie->valider($entree, $fiche));
        $this->exigerPermission($moi, 'pigrb.risque.saisir');

        DB::transaction(function () use ($fiche, $avant): void {
            if (! $fiche->isDirty()) {
                throw ValidationException::withMessages(['fiche' => 'Aucune valeur n\'a été modifiée.']);
            }
            $fiche->save();
            $fiche->unsetRelations();

            $ecarts = SaisieFiche::ecarts($avant, SaisieFiche::enSaisie($fiche));
            $this->tracer($fiche, 'modifier', $fiche->statut_circuit, null, $ecarts);
            $this->journal->enregistrer('pigrb.fiche.modifier', 'fiche_risque', $fiche->uuid,
                array_map(fn (array $e) => $e['avant'], $ecarts), array_map(fn (array $e) => $e['apres'], $ecarts));
        });
    }

    public function transition(CompteUtilisateur $moi, FicheRisque $fiche, string $action, ?string $motif): void
    {
        [$departs, $arrivee, $permission, $motifObligatoire] = self::ACTIONS[$action];

        if (! in_array($fiche->statut_circuit, $departs, true)) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel de la fiche.');
        }

        // Le renvoi en correction relève de l'analyste avant la validation technique, du superviseur après.
        if ($action === 'demander_correction') {
            $permission = $fiche->statut_circuit === StatutCircuit::Soumis ? 'pigrb.risque.valider_technique' : 'pigrb.risque.valider';
        }
        $this->exigerPermission($moi, $permission);

        $estAuteur = $fiche->cree_par === $moi->id;
        if ($action === 'soumettre' && ! $estAuteur) {
            throw new AuthorizationException('Seul l\'auteur de la fiche peut la soumettre.');
        }
        if ($action !== 'soumettre' && $estAuteur) {
            throw new AuthorizationException('Vous ne pouvez pas vérifier ni valider votre propre fiche.');
        }
        if ($action === 'valider' && $fiche->valide_technique_par === $moi->id) {
            throw new AuthorizationException('La validation finale doit être faite par une autre personne que la validation technique.');
        }

        // Section « Traçabilité et source » du modèle de la DEAMB : au moins une source pour soumettre.
        if ($action === 'soumettre' && ! $fiche->sources()->exists()) {
            throw ValidationException::withMessages(['sources' => 'Ajoutez au moins une source avant de soumettre la fiche.']);
        }

        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        // La resoumission d'une fiche corrigée porte la réponse de l'auteur.
        if ($motifObligatoire || ($action === 'soumettre' && $fiche->statut_circuit === StatutCircuit::ACorriger)) {
            if ($motif === null) {
                throw ValidationException::withMessages(['motif' => 'Le motif est obligatoire.']);
            }
        }

        DB::transaction(function () use ($moi, $fiche, $action, $arrivee, $motif): void {
            $avant = $fiche->statut_circuit;
            $fiche->statut_circuit = $arrivee;
            if ($action === 'valider_technique') {
                $fiche->valide_technique_par = $moi->id;
            } elseif ($action === 'valider') {
                $fiche->valide_par = $moi->id;
            } elseif ($action === 'demander_correction') {
                $fiche->valide_technique_par = null;
                $fiche->valide_par = null;
            } elseif ($action === 'cloturer') {
                $fiche->statut_risque = StatutRisque::Cloture;
            }
            $fiche->save();

            if ($motif !== null) {
                FicheCommentaire::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'fiche_id' => $fiche->id,
                    'type' => match ($action) {
                        'demander_correction' => 'DEMANDE_CORRECTION',
                        'soumettre' => 'REPONSE',
                        'cloturer' => 'CLOTURE',
                        default => 'VALIDATION',
                    },
                    'texte' => $motif,
                ]);
            }

            $this->tracer($fiche, $action, $avant, $motif);
            $this->journal->enregistrer('pigrb.fiche.'.$action, 'fiche_risque', $fiche->uuid,
                ['statut_circuit' => $avant->value], array_filter(['statut_circuit' => $arrivee->value, 'motif' => $motif]));
            $this->notifier($moi, $fiche, $action, $avant, $motif);
        });
    }

    /** Prévient qui doit agir à l'étape suivante, ou l'auteur de la décision qui le concerne. */
    private function notifier(CompteUtilisateur $moi, FicheRisque $fiche, string $action, StatutCircuit $avant, ?string $motif): void
    {
        $nom = "Fiche {$fiche->reference}";
        $lien = '/risques/'.$fiche->uuid;
        $quoi = '« '.$fiche->intitule.' »';
        switch ($action) {
            case 'soumettre':
                $this->taches->auxTitulaires('pigrb.risque.valider_technique', [$moi->id, $fiche->cree_par], Taches::VERIFIER,
                    $avant === StatutCircuit::ACorriger ? "{$nom} corrigée, à vérifier" : "{$nom} à vérifier",
                    "{$quoi} a été soumise et attend la validation technique.", $lien);
                break;
            case 'valider_technique':
                $this->taches->auxTitulaires('pigrb.risque.valider', [$moi->id, $fiche->cree_par], Taches::VALIDER,
                    "{$nom} à valider", "{$quoi} est validée techniquement et attend la validation finale.", $lien);
                $this->taches->auCompte($fiche->cree_par, $moi->id, Taches::DECISION,
                    "{$nom} validée techniquement", "{$quoi} passe à la validation finale.", $lien);
                break;
            case 'demander_correction':
                $this->taches->auCompte($fiche->cree_par, $moi->id, Taches::CORRIGER, "{$nom} à corriger", 'Correction demandée : '.$motif, $lien);
                break;
            case 'valider':
                $this->taches->auCompte($fiche->cree_par, $moi->id, Taches::DECISION, "{$nom} validée", "{$quoi} est validée et entre au registre.", $lien);
                break;
            case 'cloturer':
                $this->taches->auCompte($fiche->cree_par, $moi->id, Taches::DECISION, "{$nom} clôturée", 'Motif : '.$motif, $lien);
                break;
        }
    }

    /**
     * Actions que le compte peut faire maintenant sur la fiche (pour l'affichage des boutons).
     *
     * @return list<string>
     */
    public function actionsPossibles(CompteUtilisateur $moi, FicheRisque $fiche): array
    {
        $possibles = [];
        $estAuteur = $fiche->cree_par === $moi->id;
        if ($estAuteur && $fiche->statut_circuit->modifiable() && $this->couvre($moi, 'pigrb.risque.saisir', $fiche)) {
            $possibles[] = 'modifier';
        }
        foreach (self::ACTIONS as $action => [$departs, , $permission]) {
            if (! in_array($fiche->statut_circuit, $departs, true)) {
                continue;
            }
            if ($action === 'demander_correction') {
                $permission = $fiche->statut_circuit === StatutCircuit::Soumis ? 'pigrb.risque.valider_technique' : 'pigrb.risque.valider';
            }
            $autorise = $this->couvre($moi, $permission, $fiche)
                && ($action === 'soumettre' ? $estAuteur : ! $estAuteur)
                && ! ($action === 'valider' && $fiche->valide_technique_par === $moi->id);
            if ($autorise) {
                $possibles[] = $action;
            }
        }

        return $possibles;
    }

    public function exigerAuteurModifiable(CompteUtilisateur $moi, FicheRisque $fiche): void
    {
        $this->exigerPermission($moi, 'pigrb.risque.saisir');
        if ($fiche->cree_par !== $moi->id) {
            throw new AuthorizationException('Seul l\'auteur de la fiche peut la modifier.');
        }
        if (! $fiche->statut_circuit->modifiable()) {
            throw new ConflictHttpException('Une fiche ne se modifie qu\'en brouillon ou quand une correction est demandée.');
        }
    }

    /** @param  array<string, array{avant: mixed, apres: mixed}>|null  $modifications */
    private function tracer(FicheRisque $fiche, string $action, ?StatutCircuit $avant, ?string $commentaire, ?array $modifications = null): void
    {
        FicheHistorique::query()->create([
            'fiche_id' => $fiche->id,
            'action' => $action,
            'statut_avant' => $avant?->value,
            'statut_apres' => $fiche->statut_circuit->value,
            'commentaire' => $commentaire,
            'modifications' => $modifications,
        ]);
    }

    /**
     * Registre commun à toute la DEAMB : la permission vaut pour toutes les fiches, quel que
     * soit le périmètre du rôle. La structure de la fiche reste une information.
     */
    private function couvre(CompteUtilisateur $moi, string $permission, FicheRisque $fiche): bool
    {
        return $this->autorisation->possede($moi, $permission);
    }

    private function exigerPermission(CompteUtilisateur $moi, string $permission): void
    {
        if (! $this->autorisation->possede($moi, $permission)) {
            throw new AuthorizationException('Votre rôle ne permet pas cette action.');
        }
    }

    /** RB-AAAA-NNNN, numérotation continue par année (heure de Kinshasa). */
    private function prochaineReference(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.fiche_risque.reference'))");
        $prefixe = 'RB-'.substr(Dates::aujourdhui(), 0, 4).'-';
        /** @var string|null $derniere */
        $derniere = FicheRisque::query()->where('reference', 'like', $prefixe.'%')->orderByDesc('reference')->value('reference');
        $numero = $derniere === null ? 1 : ((int) substr($derniere, strlen($prefixe))) + 1;

        return $prefixe.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }
}
