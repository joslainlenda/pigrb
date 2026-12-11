<?php

namespace App\Modules\Pigrb\Evaluation;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FamilleRisque;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use App\Modules\Pigrb\Registre\FichesVisibles;

/**
 * Cartographie des risques : risques actifs à fiche validée, dans le périmetre de consultation,
 * chacun avec sa dernière évaluation validée (de la période demandée le cas échéant).
 * Matrice 5 × 5 brute et résiduelle, répartitions, pertes par période et classement multicritère.
 *
 * Les pertes ne sont additionnées que pour une même période (proposition, section 4.1).
 */
final class Cartographie
{
    public function __construct(
        private readonly FichesVisibles $fichesVisibles,
        private readonly ArbreStructures $arbre,
    ) {}

    /**
     * @param  array{famille?: string, structure?: string, horizon?: int, periode?: string, classe?: string, probabilite?: int, impact?: int}  $filtres
     * @return array<string, mixed>
     */
    public function pour(CompteUtilisateur $moi, array $filtres): array
    {
        $methodeModele = MethodeEvaluation::enVigueur();
        $methode = $methodeModele?->methode() ?? Methode::provisoire();
        $classes = $methode->classes();
        $calcul = new CalculRisque($methode);

        $requete = $this->fichesVisibles->requete($moi)
            ->where('statut_circuit', StatutCircuit::Valide->value)
            ->where('statut_risque', StatutRisque::Actif->value)
            ->with(['famille', 'structure']);
        if (isset($filtres['famille'])) {
            $requete->whereHas('famille', fn ($f) => $f->where('code', $filtres['famille']));
        }
        if (isset($filtres['structure'])) {
            $structure = Structure::query()->where('uuid', $filtres['structure'])->first();
            $requete->whereIn('structure_id', $structure ? $this->arbre->couverture($structure->id, true) : []);
        }
        if (isset($filtres['horizon'])) {
            $requete->where('horizon_temporel', $filtres['horizon']);
        }
        $fiches = $requete->orderBy('reference')->get()->keyBy('id');

        // Dernière évaluation validée par fiche (et toutes les périodes, pour le filtre).
        $validees = Evaluation::query()->whereIn('fiche_id', $fiches->keys())
            ->where('statut', StatutEvaluation::Validee->value)->orderByDesc('numero')->get();
        $periodes = $validees->pluck('periode')->unique()->sort()->values()->all();
        if (isset($filtres['periode'])) {
            $validees = $validees->where('periode', $filtres['periode']);
        }
        $dernieres = $validees->unique('fiche_id')->keyBy('fiche_id');

        if (isset($filtres['classe'])) {
            $dernieres = $dernieres->where('classe', $filtres['classe']);
            $fiches = $fiches->only($dernieres->keys()->all());
        }

        // Classement multicritère : critères décroissants de la méthode, valeurs manquantes en dernier.
        $criteres = $methode->hierarchisation();
        $classees = $dernieres->values()->all();
        usort($classees, function (Evaluation $a, Evaluation $b) use ($criteres, $fiches): int {
            foreach ($criteres as $critere) {
                $va = $a->getAttribute($critere);
                $vb = $b->getAttribute($critere);
                if ($va === $vb) {
                    continue;
                }
                if ($va === null || $vb === null) {
                    return $va === null ? 1 : -1;
                }

                return $vb <=> $va;
            }

            return strcmp($fiches->get($a->fiche_id)->reference ?? '', $fiches->get($b->fiche_id)->reference ?? '');
        });

        $risques = [];
        foreach ($classees as $rang => $e) {
            $fiche = $fiches->get($e->fiche_id);
            if ($fiche === null) {
                continue;
            }
            if (isset($filtres['probabilite']) && $e->niveau_probabilite !== $filtres['probabilite']) {
                continue;
            }
            if (isset($filtres['impact']) && $e->niveau_impact !== $filtres['impact']) {
                continue;
            }
            $risques[] = $this->ligne($rang + 1, $fiche, $e);
        }

        $matrice = [];
        for ($p = 5; $p >= 1; $p--) {
            for ($i = 1; $i <= 5; $i++) {
                $classe = $calcul->classe(Resultat::valeur($p * $i, ''));
                $matrice[] = [
                    'probabilite' => $p,
                    'impact' => $i,
                    'score' => $p * $i,
                    'classe' => $classe->calcule() ? $classe->valeur : null,
                    'nombre' => $dernieres->where('niveau_probabilite', $p)->where('niveau_impact', $i)->count(),
                    'nombre_residuel' => $dernieres->where('niveau_probabilite_residuel', $p)->where('niveau_impact_residuel', $i)->count(),
                ];
            }
        }

        $familles = FamilleRisque::query()->where('actif', true)->orderBy('ordre')->get();
        $parFamille = $familles->map(function (FamilleRisque $f) use ($fiches, $dernieres, $classes) {
            $ids = $fiches->where('famille_id', $f->id)->keys();
            // toBase() : only() d'une collection Eloquent filtrerait sur l'id de l'évaluation, pas sur la clé (id de fiche).
            $evaluees = $dernieres->toBase()->only($ids->all());

            return [
                'code' => $f->code,
                'libelle' => $f->libelle,
                'risques' => $ids->count(),
                'evalues' => $evaluees->count(),
                'non_evalues' => $ids->count() - $evaluees->count(),
                'par_classe' => array_map(fn (array $c) => ['code' => $c['code'], 'nombre' => $evaluees->where('classe', $c['code'])->count()], $classes),
            ];
        })->values()->all();

        $pertes = $dernieres->groupBy('periode')->map(fn ($groupe, $periode) => [
            'periode' => (string) $periode,
            'risques' => $groupe->count(),
            'perte_attendue' => $this->somme($groupe->pluck('perte_attendue')->all()),
            'perte_attendue_residuelle' => $this->somme($groupe->pluck('perte_attendue_residuelle')->all()),
        ])->sortBy('periode')->values()->all();

        $scores = $dernieres->pluck('score')->filter(fn ($s) => $s !== null);
        $classeHaute = end($classes);

        return [
            'methode' => $methodeModele === null ? null : [
                'code' => $methodeModele->code, 'libelle' => $methodeModele->libelle,
                'statut' => $methodeModele->statut, 'date_effet' => $methodeModele->date_effet->toDateString(),
            ],
            'classes' => $classes,
            'periodes' => $periodes,
            'indicateurs' => [
                'risques' => $fiches->count(),
                'evalues' => $dernieres->count(),
                'non_evalues' => $fiches->count() - $dernieres->count(),
                'classe_haute' => $classeHaute === false ? 0 : $dernieres->where('classe', $classeHaute['code'])->count(),
                'alertes_exceptionnelles' => $dernieres->where('alerte_exceptionnelle', true)->count(),
                'score_moyen' => $scores->isEmpty() ? null : round((float) $scores->avg(), 1),
                'unite_montant' => CalculRisque::UNITE_MONTANT,
            ],
            'par_classe' => array_map(fn (array $c) => [
                'code' => $c['code'], 'libelle' => $c['libelle'],
                'nombre' => $dernieres->where('classe', $c['code'])->count(),
                'nombre_residuel' => $dernieres->where('classe_residuelle', $c['code'])->count(),
            ], $classes),
            'par_famille' => $parFamille,
            'pertes_par_periode' => $pertes,
            'matrice' => $matrice,
            'risques' => $risques,
            'non_evalues' => $fiches->except($dernieres->keys()->all())->map(fn (FicheRisque $f) => [
                'uuid' => $f->uuid, 'reference' => $f->reference, 'intitule' => $f->intitule,
                'famille' => ['code' => $f->famille->code, 'libelle' => $f->famille->libelle],
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function ligne(int $rang, FicheRisque $fiche, Evaluation $e): array
    {
        return [
            'rang' => $rang,
            'fiche' => ['uuid' => $fiche->uuid, 'reference' => $fiche->reference, 'intitule' => $fiche->intitule],
            'famille' => ['code' => $fiche->famille->code, 'libelle' => $fiche->famille->libelle],
            'structure' => ['code' => $fiche->structure->code, 'libelle' => $fiche->structure->libelle],
            'tendance' => $fiche->tendance,
            'evaluation' => ['uuid' => $e->uuid, 'numero' => $e->numero, 'periode' => $e->periode,
                'date_evaluation' => $e->date_evaluation->toDateString()],
            'probabilite' => $e->probabilite,
            'niveau_probabilite' => $e->niveau_probabilite,
            'niveau_impact' => $e->niveau_impact,
            'score' => $e->score,
            'classe' => $e->classe,
            'alerte_exceptionnelle' => $e->alerte_exceptionnelle,
            'perte_attendue' => $e->perte_attendue,
            'score_residuel' => $e->score_residuel,
            'classe_residuelle' => $e->classe_residuelle,
            'variation_criticite' => $e->variation_criticite,
        ];
    }

    /**
     * Somme des montants calculés ; null si aucun ne l'est (jamais zéro par défaut).
     *
     * @param  array<array-key, mixed>  $montants
     */
    private function somme(array $montants): ?float
    {
        $valeurs = array_filter($montants, 'is_numeric');

        return $valeurs === [] ? null : round(array_sum(array_map('floatval', $valeurs)), 3);
    }
}
