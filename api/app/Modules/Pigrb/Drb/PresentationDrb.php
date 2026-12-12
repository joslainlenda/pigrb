<?php

namespace App\Modules\Pigrb\Drb;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\DrbHistorique;
use App\Modules\Pigrb\Models\DrbRisque;

/** Représentations JSON des DRB (contrat pigrb, étape 5h). */
final class PresentationDrb
{
    public function __construct(private readonly CycleDrb $cycle) {}

    /** @return array<string, mixed> */
    public function resume(Drb $d): array
    {
        $d->loadMissing('auteur.agent');
        $retenus = $d->contenu === null ? null : (is_array($d->contenu['risques'] ?? null) ? count($d->contenu['risques']) : 0);

        return [
            'uuid' => $d->uuid,
            'reference' => $d->reference,
            'exercice' => $d->exercice,
            'intitule' => $d->intitule,
            'statut' => $d->statut,
            'numero_production' => $d->numero_production,
            'a_produire' => $d->a_produire,
            'risques_retenus' => $retenus,
            'produite_le' => $d->produite_le?->utc()->toIso8601ZuluString(),
            'diffusee_le' => $d->diffusee_le?->utc()->toIso8601ZuluString(),
            'auteur' => $d->auteur?->agent->nomComplet(),
            'cree_le' => $d->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Drb $d, CompteUtilisateur $moi): array
    {
        $d->loadMissing(['historique.acteur.agent', 'producteur.agent', 'decideur.agent', 'diffuseur.agent']);

        return $this->resume($d) + [
            'synthese' => $d->synthese,
            'motif' => $d->motif,
            'producteur' => $d->producteur?->agent->nomComplet(),
            'soumise_le' => $d->soumise_le?->utc()->toIso8601ZuluString(),
            'decidee_le' => $d->decidee_le?->utc()->toIso8601ZuluString(),
            'decideur' => $d->decideur?->agent->nomComplet(),
            'diffuseur' => $d->diffuseur?->agent->nomComplet(),
            'selection' => $this->selection($d),
            'contenu' => $d->contenu,
            'historique' => $d->historique->map(fn (DrbHistorique $h) => [
                'action' => $h->action,
                'statut_avant' => $h->statut_avant,
                'statut_apres' => $h->statut_apres,
                'commentaire' => $h->commentaire,
                'acteur' => $h->acteur?->agent->nomComplet(),
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'actions' => $this->cycle->actions($moi, $d),
            'version' => $d->version,
        ];
    }

    /**
     * En brouillon : tous les candidats avec les critères du moment et les décisions manuelles.
     * Ensuite : la sélection enregistrée à la dernière production.
     *
     * @return list<array<string, mixed>>
     */
    private function selection(Drb $d): array
    {
        if ($d->statut === 'BROUILLON') {
            return array_map(fn (array $l) => [
                'fiche' => ['uuid' => $l['fiche']->uuid, 'reference' => $l['fiche']->reference, 'intitule' => $l['fiche']->intitule,
                    'famille' => $l['fiche']->famille->libelle],
                'classe' => $l['evaluation']?->classe,
                'score' => $l['evaluation']?->score,
                'perte_attendue' => $l['evaluation']?->perte_attendue,
                'evalue' => $l['evaluation'] !== null,
                'criteres' => $l['criteres'],
                'propose' => $l['propose'],
                'retenu' => $l['retenu'],
                'motif' => $l['motif'],
            ], $this->cycle->lignes($d));
        }

        // Chiffres du document figé (les évaluations ont pu changer depuis la production).
        $figes = [];
        foreach (is_array($d->contenu['risques'] ?? null) ? $d->contenu['risques'] : [] as $r) {
            if (is_array($r) && is_string($r['reference'] ?? null)) {
                $figes[$r['reference']] = is_array($r['evaluation'] ?? null) ? $r['evaluation'] : [];
            }
        }

        return array_values(DrbRisque::query()->where('drb_id', $d->id)->with('fiche.famille')->get()
            ->sortBy(fn (DrbRisque $r) => $r->fiche->reference)
            ->map(fn (DrbRisque $r) => [
                'fiche' => ['uuid' => $r->fiche->uuid, 'reference' => $r->fiche->reference, 'intitule' => $r->fiche->intitule,
                    'famille' => $r->fiche->famille->libelle],
                'classe' => $figes[$r->fiche->reference]['classe'] ?? null,
                'score' => $figes[$r->fiche->reference]['score'] ?? null,
                'perte_attendue' => $figes[$r->fiche->reference]['perte_attendue'] ?? null,
                'evalue' => isset($figes[$r->fiche->reference]) ? $figes[$r->fiche->reference] !== [] : null,
                'criteres' => $r->criteres,
                'propose' => $r->propose,
                'retenu' => $r->retenu,
                'motif' => $r->motif,
            ])->all());
    }
}
