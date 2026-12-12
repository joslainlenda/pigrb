<?php

namespace App\Modules\Pigrb\Drb;

use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\CritereDrb;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use App\Modules\Pigrb\Models\PassifEventuel;

/**
 * Risques candidats à la DRB et critères qu'ils satisfont. Candidats : risques actifs à fiche
 * validée. Un risque est proposé s'il satisfait au moins un critère actif ; un critère qui
 * demande une évaluation n'est jamais satisfait sans évaluation validée.
 */
final class SelectionDrb
{
    /**
     * @return list<array{fiche: FicheRisque, evaluation: Evaluation|null, criteres: list<string>}>
     */
    public function candidats(): array
    {
        $fiches = FicheRisque::query()
            ->where('statut_circuit', StatutCircuit::Valide->value)
            ->where('statut_risque', StatutRisque::Actif->value)
            ->with(['famille', 'categorie', 'structure'])->orderBy('reference')->get();
        $dernieres = [];
        foreach (Evaluation::query()->whereIn('fiche_id', $fiches->modelKeys())
            ->where('statut', StatutEvaluation::Validee->value)->orderByDesc('numero')->get() as $e) {
            $dernieres[$e->fiche_id] ??= $e;
        }
        $avecPassif = array_flip(array_values(PassifEventuel::query()->whereIn('fiche_id', $fiches->modelKeys())
            ->where('statut', '<>', 'ETEINT')->distinct()->pluck('fiche_id')->filter(fn ($id) => is_int($id))->all()));
        $criteres = CritereDrb::query()->where('actif', true)->orderBy('ordre')->get();
        $rangs = $this->rangsClasses();

        $candidats = [];
        foreach ($fiches as $fiche) {
            $e = $dernieres[$fiche->id] ?? null;
            $satisfaits = [];
            foreach ($criteres as $c) {
                if ($this->satisfait($c, $fiche, $e, isset($avecPassif[$fiche->id]), $rangs)) {
                    $satisfaits[] = $c->code;
                }
            }
            $candidats[] = ['fiche' => $fiche, 'evaluation' => $e, 'criteres' => $satisfaits];
        }

        return $candidats;
    }

    /** @param  array<string, int>  $rangs */
    private function satisfait(CritereDrb $c, FicheRisque $fiche, ?Evaluation $e, bool $passif, array $rangs): bool
    {
        return match ($c->type) {
            'CLASSE_MINIMALE' => $e !== null && $e->classe !== null && $c->classe_code !== null
                && isset($rangs[$e->classe], $rangs[$c->classe_code]) && $rangs[$e->classe] >= $rangs[$c->classe_code],
            'ALERTE_EXCEPTIONNELLE' => $e !== null && $e->alerte_exceptionnelle,
            'PERTE_ATTENDUE_MINIMALE' => $e !== null && $e->perte_attendue !== null && $c->seuil !== null
                && $e->perte_attendue >= $c->seuil,
            'PASSIF_LIE' => $passif,
            'TENDANCE_HAUSSE' => $fiche->tendance === 'HAUSSE',
            default => false,
        };
    }

    /** @return array<string, int> code de classe => rang (1 = la plus faible) dans la méthode en vigueur */
    private function rangsClasses(): array
    {
        $methode = MethodeEvaluation::enVigueur()?->methode() ?? Methode::provisoire();
        $rangs = [];
        foreach ($methode->classes() as $i => $classe) {
            $rangs[$classe['code']] = $i + 1;
        }

        return $rangs;
    }
}
