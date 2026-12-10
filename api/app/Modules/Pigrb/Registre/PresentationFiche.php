<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\FicheCommentaire;
use App\Modules\Pigrb\Models\FicheHistorique;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\FicheSource;
use App\Modules\Pigrb\Models\NatureRisque;

/**
 * Forme JSON d'une fiche du registre (schémas FicheRisqueResume et FicheRisque du contrat).
 */
final class PresentationFiche
{
    public function __construct(private readonly CycleFiche $cycle) {}

    /** @return array<string, mixed> */
    public function resume(FicheRisque $fiche): array
    {
        return [
            'uuid' => $fiche->uuid,
            'reference' => $fiche->reference,
            'intitule' => $fiche->intitule,
            'famille' => ['code' => $fiche->famille->code, 'libelle' => $fiche->famille->libelle],
            'categorie' => ['code' => $fiche->categorie->code, 'libelle' => $fiche->categorie->libelle],
            'structure' => ['uuid' => $fiche->structure->uuid, 'code' => $fiche->structure->code, 'libelle' => $fiche->structure->libelle],
            'horizon_temporel' => $fiche->horizon_temporel,
            'date_identification' => $fiche->date_identification->toDateString(),
            'statut_risque' => $fiche->statut_risque->value,
            'statut_circuit' => $fiche->statut_circuit->value,
            'auteur' => $fiche->auteur?->agent->nomComplet(),
            'cree_le' => $fiche->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(FicheRisque $fiche, CompteUtilisateur $moi): array
    {
        $fiche->loadMissing(['famille', 'categorie', 'sousCategorie', 'structure', 'responsable', 'auteur.agent',
            'natureOrigine', 'natureMode', 'natureCaractere']);
        $nature = fn (?NatureRisque $n) => $n === null ? null : ['code' => $n->code, 'libelle' => $n->libelle];

        return $this->resume($fiche) + [
            'description' => $fiche->description,
            'sous_categorie' => $fiche->sousCategorie === null ? null
                : ['code' => $fiche->sousCategorie->code, 'libelle' => $fiche->sousCategorie->libelle],
            'responsable' => $fiche->responsable === null ? null
                : ['uuid' => $fiche->responsable->uuid, 'nom_complet' => $fiche->responsable->nomComplet()],
            'origine_identification' => $fiche->origine_identification,
            'nature_origine' => $nature($fiche->natureOrigine),
            'nature_mode' => $nature($fiche->natureMode),
            'nature_caractere' => $nature($fiche->natureCaractere),
            'date_debut_exposition' => $fiche->date_debut_exposition?->toDateString(),
            'date_fin_exposition' => $fiche->date_fin_exposition?->toDateString(),
            'periode_reference' => $fiche->periode_reference,
            'tendance' => $fiche->tendance,
            'facteurs_declencheurs' => $fiche->facteurs_declencheurs,
            'canaux_transmission' => $fiche->canaux_transmission,
            'est_auteur' => $fiche->cree_par === $moi->id,
            'actions' => $this->cycle->actionsPossibles($moi, $fiche),
            'version' => $fiche->version,
        ];
    }

    /** @return array<string, mixed> */
    public function source(FicheSource $source): array
    {
        return [
            'uuid' => $source->uuid,
            'type' => $source->type,
            'institution' => $source->institution,
            'url' => $source->url,
            'date_consultation' => $source->date_consultation?->toDateString(),
            'date_document' => $source->date_document?->toDateString(),
            'version_document' => $source->version_document,
            'fichier' => $source->document === null ? null : [
                'nom' => $source->document->nom_original,
                'taille' => $source->document->taille,
                'statut_analyse' => $source->document->statut_analyse,
            ],
            'lignes_lues' => $source->lignes_lues,
            'lignes_acceptees' => $source->lignes_acceptees,
            'lignes_rejetees' => $source->lignes_rejetees,
            'rapport_erreurs' => $source->rapport_erreurs,
            'commentaire' => $source->commentaire,
            'auteur' => $source->auteur?->agent->nomComplet(),
            'cree_le' => $source->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function commentaire(FicheCommentaire $commentaire): array
    {
        return [
            'uuid' => $commentaire->uuid,
            'type' => $commentaire->type,
            'texte' => $commentaire->texte,
            'auteur' => $commentaire->auteur?->agent->nomComplet(),
            'cree_le' => $commentaire->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function etape(FicheHistorique $etape): array
    {
        return [
            'horodatage' => $etape->cree_le->utc()->toIso8601ZuluString(),
            'acteur' => $etape->acteur?->agent->nomComplet(),
            'action' => $etape->action,
            'statut_avant' => $etape->statut_avant,
            'statut_apres' => $etape->statut_apres,
            'commentaire' => $etape->commentaire,
            'modifications' => $etape->modifications,
        ];
    }
}
