<?php

namespace App\Modules\Noyau\Enums;

enum TypeStructure: string
{
    case Direction = 'DIRECTION';
    case Division = 'DIVISION';
    case Bureau = 'BUREAU';

    /** Grade du responsable : DIRECTEUR pour la DEAMB, CD pour une division, CB pour un bureau. */
    public function gradeResponsable(): string
    {
        return match ($this) {
            self::Direction => 'DIRECTEUR',
            self::Division => 'CD',
            self::Bureau => 'CB',
        };
    }
}
