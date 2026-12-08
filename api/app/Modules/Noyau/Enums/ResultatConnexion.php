<?php

namespace App\Modules\Noyau\Enums;

enum ResultatConnexion: string
{
    case Succes = 'SUCCES';
    case Echec = 'ECHEC';
    case Verrouille = 'VERROUILLE';
}
