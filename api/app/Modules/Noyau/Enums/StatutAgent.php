<?php

namespace App\Modules\Noyau\Enums;

enum StatutAgent: string
{
    case Actif = 'ACTIF';
    case Inactif = 'INACTIF';
    case Parti = 'PARTI';
    case Retraite = 'RETRAITE';
    case Decede = 'DECEDE';
}
