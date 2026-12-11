<?php

namespace App\Modules\Pigrb\Alertes;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\AlerteHistorique;
use App\Modules\Pigrb\Models\RegleAlerte;

/** Représentations JSON des alertes et des règles (contrat pigrb, schémas Alerte* et RegleAlerte). */
final class PresentationAlerte
{
    public function __construct(
        private readonly GestionAlertes $gestion,
        private readonly Autorisation $autorisation,
    ) {}

    /** @return array<string, mixed> */
    public function resume(Alerte $a): array
    {
        return [
            'uuid' => $a->uuid,
            'titre' => $a->titre,
            'niveau' => $a->niveau,
            'statut' => $a->statut,
            'regle' => ['code' => $a->regle->code, 'type' => $a->regle->type, 'libelle' => $a->regle->libelle],
            'fiche' => ['uuid' => $a->fiche->uuid, 'reference' => $a->fiche->reference, 'intitule' => $a->fiche->intitule],
            'evaluation_uuid' => $a->evaluation?->uuid,
            'mesure_uuid' => $a->mesure?->uuid,
            'valeur_observee' => $a->valeur_observee,
            'valeur_seuil' => $a->valeur_seuil,
            'unite' => $a->unite,
            'detectee_le' => $a->detectee_le->utc()->toIso8601ZuluString(),
            'prise_en_charge_par' => $a->preneur?->agent->nomComplet(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Alerte $a, CompteUtilisateur $moi): array
    {
        $a->loadMissing(['regle', 'fiche', 'evaluation', 'mesure', 'preneur.agent', 'clotureur.agent', 'historique.acteur.agent']);

        return $this->resume($a) + [
            'message' => $a->message,
            'commentaire' => $a->commentaire,
            'prise_en_charge_le' => $a->prise_en_charge_le?->utc()->toIso8601ZuluString(),
            'cloturee_par' => $a->clotureur?->agent->nomComplet(),
            'cloturee_le' => $a->cloturee_le?->utc()->toIso8601ZuluString(),
            'historique' => $a->historique->map(fn (AlerteHistorique $h) => [
                'action' => $h->action,
                'statut_avant' => $h->statut_avant,
                'statut_apres' => $h->statut_apres,
                'commentaire' => $h->commentaire,
                'acteur' => $h->acteur?->agent->nomComplet(),
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'actions' => $this->gestion->actions($moi, $a),
            'version' => $a->version,
        ];
    }

    /** @return array<string, mixed> */
    public function regle(RegleAlerte $r, CompteUtilisateur $moi): array
    {
        return [
            'uuid' => $r->uuid,
            'code' => $r->code,
            'type' => $r->type,
            'type_libelle' => TypesAlerte::TYPES[$r->type][0] ?? $r->type,
            'explication' => TypesAlerte::TYPES[$r->type][2] ?? '',
            'parametre' => TypesAlerte::parametre($r->type),
            'libelle' => $r->libelle,
            'description' => $r->description,
            'classe_code' => $r->classe_code,
            'seuil' => $r->seuil,
            'delai_jours' => $r->delai_jours,
            'niveau' => $r->niveau,
            'actif' => $r->actif,
            'modifiable' => $this->autorisation->possede($moi, GestionAlertes::PERMISSION_PARAMETRER),
            'version' => $r->version,
        ];
    }
}
