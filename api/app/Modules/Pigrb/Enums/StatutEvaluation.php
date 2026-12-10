<?php

namespace App\Modules\Pigrb\Enums;

/** Circuit d'une évaluation : une évaluation validée ne se modifie plus (proposition, section 4.2). */
enum StatutEvaluation: string
{
    case Brouillon = 'BROUILLON';
    case Soumise = 'SOUMISE';
    case ACorriger = 'A_CORRIGER';
    case Validee = 'VALIDEE';

    public function modifiable(): bool
    {
        return in_array($this, [self::Brouillon, self::ACorriger], true);
    }
}
