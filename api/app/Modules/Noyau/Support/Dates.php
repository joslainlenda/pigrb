<?php

namespace App\Modules\Noyau\Support;

use Carbon\CarbonImmutable;

/**
 * Les dates métier (début et fin d'attribution, d'affectation…) s'apprécient en heure de Kinshasa.
 */
final class Dates
{
    public const FUSEAU = 'Africa/Kinshasa';

    public static function aujourdhui(): string
    {
        return CarbonImmutable::now(self::FUSEAU)->toDateString();
    }
}
