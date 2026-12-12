<?php

namespace App\Modules\Pigrb\Simulations;

use App\Modules\Pigrb\Donnees\CalculIndicateurs;
use App\Modules\Pigrb\Donnees\DonneesRetenues;
use App\Modules\Pigrb\Evaluation\Resultat;
use App\Modules\Pigrb\Models\Coefficient;
use App\Modules\Pigrb\Models\Simulation;
use App\Modules\Pigrb\Models\SimulationChoc;
use App\Modules\Pigrb\Models\SimulationHypothese;
use App\Modules\Pigrb\Models\SimulationResultat;
use App\Modules\Pigrb\Models\SimulationVersion;
use App\Modules\Pigrb\Models\VariableEconomique;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Exécution d'une simulation : rassemble les valeurs de référence (hypothèse de la simulation,
 * sinon donnée retenue de l'étape 5e), appelle le moteur, recalcule les ratios au PIB et enregistre
 * une version figée avec ses résultats. Les montants comparés restent dans l'unité de chaque
 * variable (aucune conversion).
 */
final class ExecutionSimulation
{
    public function __construct(
        private readonly MoteurSimulation $moteur,
        private readonly DonneesRetenues $retenues,
    ) {}

    public function executer(Simulation $simulation, ?int $executant): SimulationVersion
    {
        $simulation->load(['modele.coefficients.variableSource', 'modele.coefficients.variableCible', 'chocs.variable', 'hypotheses.variable']);
        if ($simulation->chocs->isEmpty()) {
            throw ValidationException::withMessages(['chocs' => 'Ajoutez au moins un choc avant d\'exécuter la simulation.']);
        }
        $annees = range($simulation->annee_debut, $simulation->annee_fin);
        $coefficients = GestionModeles::pourMoteur($simulation->modele);
        $chocs = $simulation->chocs->map(fn (SimulationChoc $c) => [
            'variable' => $c->variable->code,
            'mode' => $c->mode,
            'valeur' => (float) $c->valeur,
            'profil' => $c->profil,
            'debut' => $c->annee_debut,
            'fin' => $c->annee_fin,
        ])->all();
        $chocs = array_values($chocs);

        try {
            $touchees = $this->moteur->touchees($chocs, $coefficients);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['modele' => $e->getMessage()]);
        }
        $codes = array_values(array_unique([...$touchees, CatalogueSimulations::PIB, ...array_keys(CatalogueSimulations::RATIOS)]));
        $variables = [];
        foreach (VariableEconomique::query()->whereIn('code', $codes)->get() as $v) {
            $variables[$v->code] = $v;
        }
        [$references, $raisons, $origines] = $this->references($simulation, $variables, $annees);

        $resultats = $this->moteur->executer($annees, $references, $raisons, $chocs, $coefficients, $simulation->modele->agregation);
        $indicateurs = $this->indicateurs($annees, $references, $raisons, $resultats);

        $version = new SimulationVersion([
            'uuid' => (string) Str::uuid(),
            'simulation_id' => $simulation->id,
            'numero' => (is_numeric($max = $simulation->versions()->max('numero')) ? (int) $max : 0) + 1,
            'parametres' => [
                'annees' => [$simulation->annee_debut, $simulation->annee_fin],
                'modele' => [
                    'code' => $simulation->modele->code,
                    'libelle' => $simulation->modele->libelle,
                    'agregation' => $simulation->modele->agregation,
                    'version' => $simulation->modele->version,
                ],
                'coefficients' => $simulation->modele->coefficients->map(fn (Coefficient $c) => [
                    'variable_source' => $c->variableSource->code,
                    'variable_cible' => $c->variableCible->code,
                    'type' => $c->type,
                    'valeur' => (float) $c->valeur,
                    'retard' => $c->retard,
                    'statut' => $c->statut,
                    'justification' => $c->justification,
                    'origine' => $c->source,
                ])->values()->all(),
                'chocs' => $simulation->chocs->map(fn (SimulationChoc $c) => [
                    'variable' => $c->variable->code,
                    'mode' => $c->mode,
                    'valeur' => (float) $c->valeur,
                    'profil' => $c->profil,
                    'annee_debut' => $c->annee_debut,
                    'annee_fin' => $c->annee_fin,
                    'commentaire' => $c->commentaire,
                ])->values()->all(),
                'hypotheses' => $simulation->hypotheses->map(fn (SimulationHypothese $h) => [
                    'variable' => $h->variable->code,
                    'annee' => $h->annee,
                    'valeur' => (float) $h->valeur,
                    'justification' => $h->justification,
                ])->values()->all(),
                'references' => $origines,
            ],
            'indicateurs' => $indicateurs,
            'non_calculables' => 0,
            'executee_le' => CarbonImmutable::now(),
            'executee_par' => $executant,
        ]);
        $version->save();

        $nonCalculables = 0;
        foreach ($resultats as $code => $parAnnee) {
            $variable = $variables[$code] ?? null;
            if (! $variable instanceof VariableEconomique) {
                continue;
            }
            foreach ($parAnnee as $annee => $r) {
                $nonCalculables += $r->calculable() ? 0 : 1;
                SimulationResultat::query()->create([
                    'version_id' => $version->id,
                    'variable_id' => $variable->id,
                    'annee' => $annee,
                    'valeur_reference' => $r->reference,
                    'valeur_simulee' => $r->simulee,
                    'ecart' => $r->ecart(),
                    'ecart_pourcent' => $r->ecartPourcent() === null ? null : round($r->ecartPourcent(), 4),
                    'statut' => $r->statut,
                    'raison' => $r->raison,
                    'contributions' => $r->contributions,
                ]);
            }
        }
        $version->non_calculables = $nonCalculables;
        $version->save();

        return $version;
    }

    /**
     * Valeurs de référence par variable et par année : hypothèse de la simulation, sinon donnée
     * retenue. L'origine de chaque valeur est gardée dans la version.
     *
     * @param  array<string, VariableEconomique>  $variables
     * @param  list<int>  $annees
     * @return array{0: array<string, array<int, float|null>>, 1: array<string, array<int, string>>, 2: list<array<string, mixed>>}
     */
    private function references(Simulation $simulation, array $variables, array $annees): array
    {
        $hypotheses = [];
        foreach ($simulation->hypotheses as $h) {
            $hypotheses[$h->variable->code][$h->annee] = $h;
        }
        $this->retenues->precharger(array_values(array_map(fn (VariableEconomique $v) => $v->id, $variables)), array_map('strval', $annees));

        $references = [];
        $raisons = [];
        $origines = [];
        foreach ($variables as $code => $variable) {
            foreach ($annees as $annee) {
                $hypothese = $hypotheses[$code][$annee] ?? null;
                if ($hypothese !== null) {
                    $references[$code][$annee] = (float) $hypothese->valeur;
                    $origines[] = ['variable' => $code, 'annee' => $annee, 'valeur' => (float) $hypothese->valeur, 'origine' => 'HYPOTHESE', 'detail' => $hypothese->justification];

                    continue;
                }
                $retenue = $this->retenues->pour($variable->id, (string) $annee);
                $observation = $retenue['observation'];
                if ($observation === null) {
                    $references[$code][$annee] = null;
                    $raisons[$code][$annee] = match ($retenue['statut']) {
                        DonneesRetenues::A_ARBITRER => "{$variable->libelle} {$annee} : sources divergentes, à arbitrer (ou saisir une hypothèse).",
                        default => "{$variable->libelle} {$annee} : aucune donnée validée ni hypothèse.",
                    };
                    $origines[] = ['variable' => $code, 'annee' => $annee, 'valeur' => null, 'origine' => 'ABSENTE', 'detail' => $raisons[$code][$annee]];

                    continue;
                }
                $references[$code][$annee] = $observation->nombre();
                $origines[] = [
                    'variable' => $code, 'annee' => $annee, 'valeur' => $observation->nombre(), 'origine' => 'DONNEE_RETENUE',
                    'detail' => $observation->jeu->reference.' · '.$observation->jeu->source->libelle,
                ];
            }
        }

        return [$references, $raisons, $origines];
    }

    /**
     * Ratios au PIB de référence et simulés : une variable non touchée garde sa référence ; une
     * valeur absente ou non calculable rend le ratio non calculable.
     *
     * @param  list<int>  $annees
     * @param  array<string, array<int, float|null>>  $references
     * @param  array<string, array<int, string>>  $raisons
     * @param  array<string, array<int, ResultatSimulation>>  $resultats
     * @return list<array<string, mixed>>
     */
    private function indicateurs(array $annees, array $references, array $raisons, array $resultats): array
    {
        $valeur = function (string $code, int $annee, bool $simulee) use ($references, $raisons, $resultats): Resultat {
            if ($simulee && isset($resultats[$code][$annee])) {
                $r = $resultats[$code][$annee];

                return $r->simulee === null ? Resultat::impossible((string) $r->raison, $code) : Resultat::valeur($r->simulee, $code);
            }
            $v = $references[$code][$annee] ?? null;

            return $v === null ? Resultat::impossible($raisons[$code][$annee] ?? "{$code} {$annee} : valeur absente.", $code) : Resultat::valeur($v, $code);
        };

        $sortie = [];
        foreach (CatalogueSimulations::RATIOS as $code => $cle) {
            [$libelle, $unite, $formule] = CalculIndicateurs::INDICATEURS[$cle];
            $parAnnee = [];
            foreach ($annees as $annee) {
                $ligne = ['annee' => $annee];
                foreach (['reference' => false, 'simulee' => true] as $nom => $simulee) {
                    $num = $valeur($code, $annee, $simulee);
                    $pib = $valeur(CatalogueSimulations::PIB, $annee, $simulee);
                    $ligne[$nom] = match (true) {
                        ! $num->calcule() => Resultat::impossible((string) $num->raison, $formule),
                        ! $pib->calcule() => Resultat::impossible((string) $pib->raison, $formule),
                        $pib->nombre() == 0.0 => Resultat::impossible("PIB nominal {$annee} nul.", $formule),
                        default => Resultat::valeur(round((float) $num->nombre() / (float) $pib->nombre() * 100, 2), $formule),
                    };
                }
                $ligne['ecart_points'] = $ligne['reference']->calcule() && $ligne['simulee']->calcule()
                    ? round((float) $ligne['simulee']->nombre() - (float) $ligne['reference']->nombre(), 2) : null;
                $ligne['reference'] = $ligne['reference']->enTableau();
                $ligne['simulee'] = $ligne['simulee']->enTableau();
                $parAnnee[] = $ligne;
            }
            $sortie[] = ['code' => $cle, 'libelle' => $libelle, 'unite' => $unite, 'formule' => $formule, 'annees' => $parAnnee];
        }

        return $sortie;
    }
}
