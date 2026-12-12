<?php

namespace App\Modules\Pigrb\Drb;

use App\Modules\Pigrb\Evaluation\CalculRisque;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\CritereDrb;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Passifs\CalculPassif;
use App\Modules\Pigrb\Passifs\CataloguePassifs;
use App\Modules\Pigrb\Passifs\PresentationPassif;

/**
 * Contenu figé d'une DRB : risques retenus (fiche, dernière évaluation validée, mesures,
 * passifs liés), répartitions, critères appliqués, risques proposés mais écartés (avec le motif)
 * et synthèse des passifs éventuels. Les pertes ne sont additionnées que pour une même période.
 */
final class DocumentDrb
{
    public function __construct(private readonly PresentationPassif $passifs) {}

    /**
     * @param  list<array{fiche: FicheRisque, evaluation: Evaluation|null, criteres: list<string>, retenu: bool, propose: bool, motif: string|null}>  $lignes
     * @return array<string, mixed>
     */
    public function construire(Drb $drb, array $lignes, string $producteur, string $horodatage): array
    {
        $methodeModele = MethodeEvaluation::enVigueur();
        $classes = ($methodeModele?->methode() ?? Methode::provisoire())->classes();
        $rangs = [];
        foreach ($classes as $i => $c) {
            $rangs[$c['code']] = $i + 1;
        }

        $retenues = array_values(array_filter($lignes, fn (array $l) => $l['retenu']));
        usort($retenues, function (array $a, array $b) use ($rangs): int {
            $ea = $a['evaluation'];
            $eb = $b['evaluation'];
            $ra = $ea?->classe !== null ? ($rangs[$ea->classe] ?? 0) : 0;
            $rb = $eb?->classe !== null ? ($rangs[$eb->classe] ?? 0) : 0;

            return [$rb, $eb->score ?? -1, $a['fiche']->reference] <=> [$ra, $ea->score ?? -1, $b['fiche']->reference];
        });

        $ids = array_map(fn (array $l) => $l['fiche']->id, $retenues);
        $mesures = [];
        foreach (MesureAttenuation::query()->whereIn('fiche_id', $ids)->with('fiche')->orderBy('numero')->get() as $m) {
            $mesures[$m->fiche_id][] = [
                'reference' => $m->reference(),
                'intitule' => $m->intitule,
                'statut' => $m->statut,
                'avancement' => $m->avancement,
                'date_fin_prevue' => $m->date_fin_prevue?->toDateString(),
            ];
        }
        $passifs = [];
        foreach (PassifEventuel::query()->whereIn('fiche_id', $ids)->where('statut', '<>', 'ETEINT')->orderBy('reference')->get() as $p) {
            if ($p->fiche_id === null) {
                continue;
            }
            $passifs[$p->fiche_id][] = [
                'reference' => $p->reference,
                'intitule' => $p->intitule,
                'nature' => CataloguePassifs::NATURES[$p->nature] ?? $p->nature,
                'encours' => CalculPassif::encours($p->montant_maximal, $p->montant_appele),
                'exposition' => CalculPassif::exposition($p->statut, $p->montant_maximal, $p->montant_appele, $p->probabilite_appel)->enTableau(),
            ];
        }

        $risques = [];
        foreach ($retenues as $rang => $l) {
            $f = $l['fiche'];
            $e = $l['evaluation'];
            $risques[] = [
                'rang' => $rang + 1,
                'reference' => $f->reference,
                'intitule' => $f->intitule,
                'famille' => ['code' => $f->famille->code, 'libelle' => $f->famille->libelle],
                'categorie' => $f->categorie->libelle,
                'structure' => $f->structure->libelle,
                'description' => $f->description,
                'facteurs_declencheurs' => $f->facteurs_declencheurs,
                'canaux_transmission' => $f->canaux_transmission,
                'horizon_temporel' => $f->horizon_temporel,
                'tendance' => $f->tendance,
                'origine' => $l['propose'] ? 'CRITERE' : 'AJOUT',
                'criteres' => $l['criteres'],
                'motif' => $l['motif'],
                'evaluation' => $e === null ? null : [
                    'numero' => $e->numero,
                    'periode' => $e->periode,
                    'date_evaluation' => $e->date_evaluation->toDateString(),
                    'probabilite' => $e->probabilite,
                    'niveau_probabilite' => $e->niveau_probabilite,
                    'niveau_impact' => $e->niveau_impact,
                    'score' => $e->score,
                    'classe' => $e->classe,
                    'alerte_exceptionnelle' => $e->alerte_exceptionnelle,
                    'perte_potentielle' => $e->perte_potentielle,
                    'perte_attendue' => $e->perte_attendue,
                    'classe_residuelle' => $e->classe_residuelle,
                    'perte_attendue_residuelle' => $e->perte_attendue_residuelle,
                ],
                'mesures' => $mesures[$f->id] ?? [],
                'passifs' => $passifs[$f->id] ?? [],
            ];
        }

        $evaluees = array_values(array_filter(array_map(fn (array $l) => $l['evaluation'], $retenues)));
        $parPeriode = [];
        foreach ($evaluees as $e) {
            $p = $e->periode;
            $parPeriode[$p] ??= ['periode' => $p, 'risques' => 0, 'perte_attendue' => null, 'perte_attendue_residuelle' => null, 'non_calculables' => 0];
            $parPeriode[$p]['risques']++;
            if ($e->perte_attendue === null) {
                $parPeriode[$p]['non_calculables']++;
            } else {
                $parPeriode[$p]['perte_attendue'] = round(($parPeriode[$p]['perte_attendue'] ?? 0.0) + $e->perte_attendue, 3);
            }
            if ($e->perte_attendue_residuelle !== null) {
                $parPeriode[$p]['perte_attendue_residuelle'] = round(($parPeriode[$p]['perte_attendue_residuelle'] ?? 0.0) + $e->perte_attendue_residuelle, 3);
            }
        }
        ksort($parPeriode);

        $familles = [];
        foreach ($retenues as $l) {
            $code = $l['fiche']->famille->code;
            $familles[$code] ??= ['code' => $code, 'libelle' => $l['fiche']->famille->libelle, 'nombre' => 0];
            $familles[$code]['nombre']++;
        }
        ksort($familles);

        return [
            'reference' => $drb->reference,
            'exercice' => $drb->exercice,
            'intitule' => $drb->intitule,
            'synthese' => $drb->synthese,
            'numero_production' => $drb->numero_production + 1,
            'produite_le' => $horodatage,
            'produite_par' => $producteur,
            'unite_montant' => CalculRisque::UNITE_MONTANT,
            'methode' => $methodeModele === null ? null : [
                'code' => $methodeModele->code, 'libelle' => $methodeModele->libelle, 'statut' => $methodeModele->statut,
            ],
            'criteres' => CritereDrb::query()->where('actif', true)->orderBy('ordre')->get()->map(fn (CritereDrb $c) => [
                'code' => $c->code, 'type' => $c->type, 'libelle' => $c->libelle,
                'classe_code' => $c->classe_code, 'seuil' => $c->seuil,
            ])->values()->all(),
            'indicateurs' => [
                'risques_retenus' => count($retenues),
                'proposes' => count(array_filter($lignes, fn (array $l) => $l['propose'])),
                'ajoutes' => count(array_filter($retenues, fn (array $l) => ! $l['propose'])),
                'non_evalues' => count($retenues) - count($evaluees),
            ],
            'par_classe' => array_map(fn (array $c) => [
                'code' => $c['code'], 'libelle' => $c['libelle'],
                'nombre' => count(array_filter($evaluees, fn (Evaluation $e) => $e->classe === $c['code'])),
            ], $classes),
            'par_famille' => array_values($familles),
            'pertes_par_periode' => array_values($parPeriode),
            'risques' => $risques,
            'ecartes' => array_values(array_map(fn (array $l) => [
                'reference' => $l['fiche']->reference, 'intitule' => $l['fiche']->intitule,
                'criteres' => $l['criteres'], 'motif' => $l['motif'],
            ], array_filter($lignes, fn (array $l) => $l['propose'] && ! $l['retenu']))),
            'passifs' => $this->passifs->synthese(PassifEventuel::query()->get()),
        ];
    }
}
