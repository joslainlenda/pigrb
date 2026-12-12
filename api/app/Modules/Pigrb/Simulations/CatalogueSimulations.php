<?php

namespace App\Modules\Pigrb\Simulations;

/**
 * Constantes des simulations (étape 5f). Les modèles et leurs coefficients sont des paramètres
 * méthodologiques : ils relèvent de « pigrb.methode.gerer » (rôle Administrateur PIGRB, comme le
 * prévoit la proposition, section 5).
 */
final class CatalogueSimulations
{
    public const PERMISSION_EXECUTER = 'pigrb.simulation.executer';

    public const PERMISSION_VALIDER = 'pigrb.simulation.valider';

    public const PERMISSION_MODELES = 'pigrb.methode.gerer';

    /** Variables des ratios au PIB recalculés sur les valeurs simulées. */
    public const PIB = 'PIB_NOMINAL';

    public const RATIOS = [
        'RECETTES_TOTALES' => 'recettes_pib',
        'DEPENSES_TOTALES' => 'depenses_pib',
        'SOLDE_BUDGETAIRE' => 'solde_pib',
        'DETTE_PUBLIQUE' => 'dette_pib',
    ];

    /** Durée maximale d'une simulation, en années (au-delà de la première). */
    public const DUREE_MAX = 15;

    /** Coefficients d'un modèle, chocs et hypothèses d'une simulation : nombre maximal. */
    public const ELEMENTS_MAX = 200;

    /**
     * Nombre saisi (virgule décimale et espaces de milliers admis), en texte pour le validateur.
     */
    public static function nombre(mixed $brut): string
    {
        $texte = is_scalar($brut) ? trim((string) $brut) : '';
        $texte = str_replace(["\u{00A0}", "\u{202F}", ' '], '', $texte);
        if (! str_contains($texte, '.') && substr_count($texte, ',') === 1) {
            $texte = str_replace(',', '.', $texte);
        }

        return $texte;
    }
}
