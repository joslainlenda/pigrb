<?php

namespace App\Modules\Pigrb\Passifs;

use App\Modules\Pigrb\Evaluation\Resultat;

/**
 * Calculs d'un passif éventuel (étape 5g), sans accès à la base. Une valeur manquante rend le
 * résultat non calculable avec la raison ; elle n'est jamais remplacée par zéro. Seul un passif
 * éteint a une exposition nulle : c'est un fait constaté, pas une valeur manquante.
 */
final class CalculPassif
{
    public const FORMULE_ENCOURS = 'Encours exposé = montant maximal − montant déjà appelé';

    public const FORMULE_EXPOSITION = 'Exposition attendue = encours exposé × probabilité d\'appel';

    public const FORMULE_PIB = 'Exposition en % du PIB = exposition attendue / PIB nominal × 100';

    public static function encours(float $maximal, float $appele): float
    {
        return round(max(0.0, $maximal - $appele), 3);
    }

    public static function exposition(string $statut, float $maximal, float $appele, ?float $probabilite): Resultat
    {
        if ($statut === 'ETEINT') {
            return Resultat::valeur(0.0, 'Passif éteint : plus d\'exposition');
        }
        if ($probabilite === null) {
            return Resultat::impossible('Probabilité d\'appel non renseignée.', self::FORMULE_EXPOSITION);
        }

        return Resultat::valeur(round(self::encours($maximal, $appele) * $probabilite / 100, 3), self::FORMULE_EXPOSITION);
    }

    /** @param  string|null  $raisonPib  raison donnée par les données retenues si le PIB manque */
    public static function expositionPib(Resultat $exposition, ?string $periode, ?float $pib, ?string $raisonPib): Resultat
    {
        if (! $exposition->calcule()) {
            return Resultat::impossible((string) $exposition->raison, self::FORMULE_PIB);
        }
        if ($periode === null) {
            return Resultat::impossible('Année du PIB de référence non renseignée.', self::FORMULE_PIB);
        }
        if ($pib === null) {
            return Resultat::impossible($raisonPib ?? "PIB nominal {$periode} absent.", self::FORMULE_PIB);
        }
        if ($pib == 0.0) {
            return Resultat::impossible("PIB nominal {$periode} nul.", self::FORMULE_PIB);
        }

        return Resultat::valeur(round((float) $exposition->nombre() / $pib * 100, 3), self::FORMULE_PIB);
    }
}
