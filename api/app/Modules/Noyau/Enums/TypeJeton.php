<?php

namespace App\Modules\Noyau\Enums;

enum TypeJeton: string
{
    case Activation = 'ACTIVATION';
    case Reinitialisation = 'REINITIALISATION';
}
