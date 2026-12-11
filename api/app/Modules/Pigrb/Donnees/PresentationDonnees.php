<?php

namespace App\Modules\Pigrb\Donnees;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\JeuHistorique;
use App\Modules\Pigrb\Models\Observation;
use App\Modules\Pigrb\Models\SourceDonnees;
use App\Modules\Pigrb\Models\VariableEconomique;

/** Représentations JSON des données économiques (contrat pigrb, étape 5e). */
final class PresentationDonnees
{
    public function __construct(private readonly CycleJeu $cycle) {}

    /** @return array<string, mixed> */
    public function variable(VariableEconomique $v): array
    {
        return [
            'code' => $v->code,
            'libelle' => $v->libelle,
            'unite' => $v->unite,
            'unite_libelle' => CatalogueDonnees::UNITES[$v->unite] ?? $v->unite,
            'domaine' => $v->domaine,
            'domaine_libelle' => CatalogueDonnees::DOMAINES[$v->domaine] ?? $v->domaine,
            'description' => $v->description,
        ];
    }

    /** @return array<string, mixed> */
    public function source(SourceDonnees $s): array
    {
        return ['code' => $s->code, 'libelle' => $s->libelle, 'type' => $s->type, 'url' => $s->url];
    }

    /** @return array<string, mixed> */
    public function resume(JeuDonnees $j): array
    {
        return [
            'uuid' => $j->uuid,
            'reference' => $j->reference,
            'libelle' => $j->libelle,
            'source' => ['code' => $j->source->code, 'libelle' => $j->source->libelle],
            'date_publication' => $j->date_publication?->toDateString(),
            'mode' => $j->mode,
            'statut' => $j->statut,
            'nombre_observations' => is_numeric($j->getAttribute('observations_count')) ? (int) $j->getAttribute('observations_count') : $j->observations()->count(),
            'auteur' => $j->auteur?->agent->nomComplet(),
            'cree_le' => $j->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(JeuDonnees $j, CompteUtilisateur $moi): array
    {
        $j->loadMissing(['source', 'auteur.agent', 'decideur.agent', 'observations.variable', 'historique.acteur.agent']);
        $observations = $j->observations->sortBy([fn (Observation $a, Observation $b) => $a->variable->ordre <=> $b->variable->ordre, fn (Observation $a, Observation $b) => strcmp($a->periode, $b->periode)]);

        return $this->resume($j) + [
            'description' => $j->description,
            'import' => $j->lignes_lues === null ? null : [
                'nom_fichier' => $j->nom_fichier,
                'lignes_lues' => $j->lignes_lues,
                'lignes_acceptees' => $j->lignes_acceptees,
                'lignes_rejetees' => $j->lignes_rejetees,
                'erreurs' => $j->erreurs ?? [],
            ],
            'soumis_le' => $j->soumis_le?->utc()->toIso8601ZuluString(),
            'decide_par' => $j->decideur?->agent->nomComplet(),
            'decide_le' => $j->decide_le?->utc()->toIso8601ZuluString(),
            'motif' => $j->motif,
            'observations' => $observations->map(fn (Observation $o) => $this->observation($o))->values()->all(),
            'historique' => $j->historique->map(fn (JeuHistorique $h) => [
                'action' => $h->action,
                'statut_avant' => $h->statut_avant,
                'statut_apres' => $h->statut_apres,
                'commentaire' => $h->commentaire,
                'acteur' => $h->acteur?->agent->nomComplet(),
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'actions' => $this->cycle->actions($moi, $j),
            'version' => $j->version,
        ];
    }

    /** @return array<string, mixed> */
    public function observation(Observation $o): array
    {
        return [
            'uuid' => $o->uuid,
            'variable_code' => $o->variable->code,
            'periode' => $o->periode,
            'valeur' => $o->nombre(),
            'unite' => $o->variable->unite,
            'nature' => $o->nature,
            'commentaire' => $o->commentaire,
        ];
    }

    /**
     * Observation candidate à la donnée retenue, avec son jeu et sa source.
     *
     * @return array<string, mixed>
     */
    public function candidate(Observation $o): array
    {
        return $this->observation($o) + [
            'jeu' => ['uuid' => $o->jeu->uuid, 'reference' => $o->jeu->reference, 'libelle' => $o->jeu->libelle],
            'source' => ['code' => $o->jeu->source->code, 'libelle' => $o->jeu->source->libelle],
        ];
    }
}
