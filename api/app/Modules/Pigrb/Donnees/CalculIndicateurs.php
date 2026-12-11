<?php

namespace App\Modules\Pigrb\Donnees;

use App\Modules\Pigrb\Evaluation\Resultat;

/**
 * Indicateurs dérivés des données retenues, par année. Chaque indicateur est une valeur ou
 * « non calculable » avec la raison ; une donnée manquante ou à arbitrer n'est jamais
 * remplacée par zéro.
 */
final class CalculIndicateurs
{
    /** code => [libellé, unité, formule] */
    public const INDICATEURS = [
        'croissance_reelle' => ['Croissance du PIB réel', '%', '(PIB réel de l\'année ÷ PIB réel de l\'année précédente − 1) × 100'],
        'inflation_moyenne' => ['Inflation moyenne', '%', '(IPC moyen de l\'année ÷ IPC moyen de l\'année précédente − 1) × 100'],
        'variation_change' => ['Variation du taux de change (hausse = dépréciation du CDF)', '%', '(taux moyen de l\'année ÷ taux moyen de l\'année précédente − 1) × 100'],
        'recettes_pib' => ['Recettes publiques', '% du PIB', 'recettes totales ÷ PIB nominal × 100'],
        'depenses_pib' => ['Dépenses publiques', '% du PIB', 'dépenses totales ÷ PIB nominal × 100'],
        'solde_pib' => ['Solde budgétaire', '% du PIB', 'solde budgétaire ÷ PIB nominal × 100'],
        'dette_pib' => ['Dette publique', '% du PIB', 'encours de la dette ÷ PIB nominal × 100'],
    ];

    public function __construct(private readonly DonneesRetenues $retenues) {}

    /** @return array<string, Resultat> */
    public function annee(int $annee): array
    {
        $a = (string) $annee;
        $p = (string) ($annee - 1);

        return [
            'croissance_reelle' => $this->variation('PIB_REEL', $a, $p, self::INDICATEURS['croissance_reelle'][2]),
            'inflation_moyenne' => $this->variation('IPC_MOYEN', $a, $p, self::INDICATEURS['inflation_moyenne'][2]),
            'variation_change' => $this->variation('TAUX_CHANGE_MOYEN', $a, $p, self::INDICATEURS['variation_change'][2]),
            'recettes_pib' => $this->ratio('RECETTES_TOTALES', $a, self::INDICATEURS['recettes_pib'][2]),
            'depenses_pib' => $this->ratio('DEPENSES_TOTALES', $a, self::INDICATEURS['depenses_pib'][2]),
            'solde_pib' => $this->ratio('SOLDE_BUDGETAIRE', $a, self::INDICATEURS['solde_pib'][2]),
            'dette_pib' => $this->ratio('DETTE_PUBLIQUE', $a, self::INDICATEURS['dette_pib'][2]),
        ];
    }

    public function variation(string $code, string $periode, string $precedente, string $formule): Resultat
    {
        $actuelle = $this->retenues->valeur($code, $periode, $raison);
        if ($actuelle === null) {
            return Resultat::impossible((string) $raison, $formule);
        }
        $avant = $this->retenues->valeur($code, $precedente, $raison);
        if ($avant === null) {
            return Resultat::impossible((string) $raison, $formule);
        }
        if ($avant == 0.0) {
            return Resultat::impossible("Valeur nulle en {$precedente} : variation impossible.", $formule);
        }

        return Resultat::valeur(round(($actuelle / $avant - 1) * 100, 2), $formule);
    }

    public function ratio(string $code, string $periode, string $formule): Resultat
    {
        $numerateur = $this->retenues->valeur($code, $periode, $raison);
        if ($numerateur === null) {
            return Resultat::impossible((string) $raison, $formule);
        }
        $pib = $this->retenues->valeur('PIB_NOMINAL', $periode, $raison);
        if ($pib === null) {
            return Resultat::impossible((string) $raison, $formule);
        }
        if ($pib <= 0.0) {
            return Resultat::impossible("PIB nominal {$periode} nul ou négatif.", $formule);
        }

        return Resultat::valeur(round($numerateur / $pib * 100, 2), $formule);
    }
}
