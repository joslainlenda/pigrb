<?php

namespace App\Modules\Pigrb\Enums;

/** Statut du risque lui-même, distinct du circuit de validation (référence, section 3.4). */
enum StatutRisque: string
{
    case Actif = 'ACTIF';
    case Inactif = 'INACTIF';
    case Cloture = 'CLOTURE';
}
