<?php

namespace App\Modules\Pigrb\Enums;

/** Circuit de validation d'une fiche de risque (référence, section 15). */
enum StatutCircuit: string
{
    case Brouillon = 'BROUILLON';
    case Soumis = 'SOUMIS';
    case ACorriger = 'A_CORRIGER';
    case ValideTechnique = 'VALIDE_TECHNIQUE';
    case Valide = 'VALIDE';
    case Cloture = 'CLOTURE';

    /** Seuls un brouillon et une fiche renvoyée en correction se modifient. */
    public function modifiable(): bool
    {
        return in_array($this, [self::Brouillon, self::ACorriger], true);
    }
}
