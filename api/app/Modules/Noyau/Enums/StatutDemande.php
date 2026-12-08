<?php

namespace App\Modules\Noyau\Enums;

enum StatutDemande: string
{
    case EnAttente = 'EN_ATTENTE';
    case EnVerification = 'EN_VERIFICATION';
    case ACompleter = 'A_COMPLETER';
    case Acceptee = 'ACCEPTEE';
    case Rejetee = 'REJETEE';
}
