<?php

namespace App\Modules\Pigrb\Mesures;

use App\Modules\Pigrb\Evaluation\Resultat;
use App\Modules\Pigrb\Models\MesureAttenuation;

/**
 * Calculs des mesures d'atténuation (référence, section 7). Comme CalculRisque : une valeur, ou
 * « non calculable » avec la raison, jamais zéro par défaut. Montants en milliards de CDF.
 */
final class CalculMesure
{
    /** Statuts qui n'attendent plus d'exécution. */
    public const TERMINES = ['REALISEE', 'ABANDONNEE'];

    /** Taux d'exécution financière = coût exécuté / coût estimé × 100. */
    public static function tauxExecution(?float $execute, ?float $estime): Resultat
    {
        $formule = 'coût exécuté / coût estimé × 100';
        if ($estime === null) {
            return Resultat::impossible('Coût estimé non renseigné.', $formule);
        }
        if ($estime == 0.0) {
            return Resultat::impossible('Coût estimé nul : le taux n\'a pas de sens.', $formule);
        }
        if ($execute === null) {
            return Resultat::impossible('Coût exécuté non renseigné.', $formule);
        }

        return Resultat::valeur(round($execute / $estime * 100, 2), $formule);
    }

    /** Une mesure est en retard si sa fin prévue est passée sans qu'elle soit réalisée ou abandonnée. */
    public static function enRetard(MesureAttenuation $mesure, string $aujourdhui): bool
    {
        return $mesure->date_fin_prevue !== null
            && $mesure->date_fin_prevue->toDateString() < $aujourdhui
            && ! in_array($mesure->statut, self::TERMINES, true);
    }

    /** Réduction de la perte attendue = perte attendue brute − perte attendue résiduelle. */
    public static function reductionPerte(?float $brute, ?float $residuelle): Resultat
    {
        $formule = 'perte attendue brute − perte attendue résiduelle';
        if ($brute === null || $residuelle === null) {
            return Resultat::impossible($brute === null ? 'Perte attendue brute non calculable.' : 'Perte attendue résiduelle non calculable.', $formule);
        }

        return Resultat::valeur(round($brute - $residuelle, 3), $formule);
    }

    /** Réduction relative = (brute − résiduelle) / brute × 100. */
    public static function reductionPerteRelative(?float $brute, ?float $residuelle): Resultat
    {
        $formule = '(perte attendue brute − perte attendue résiduelle) / perte attendue brute × 100';
        if ($brute === null || $residuelle === null) {
            return Resultat::impossible($brute === null ? 'Perte attendue brute non calculable.' : 'Perte attendue résiduelle non calculable.', $formule);
        }
        if ($brute == 0.0) {
            return Resultat::impossible('Perte attendue brute nulle.', $formule);
        }

        return Resultat::valeur(round(($brute - $residuelle) / $brute * 100, 2), $formule);
    }

    /**
     * Moyenne des valeurs renseignées.
     *
     * @param  list<float>  $valeurs
     */
    public static function moyenne(array $valeurs, string $formule, string $raisonVide): Resultat
    {
        if ($valeurs === []) {
            return Resultat::impossible($raisonVide, $formule);
        }

        return Resultat::valeur(round(array_sum($valeurs) / count($valeurs), 2), $formule);
    }
}
