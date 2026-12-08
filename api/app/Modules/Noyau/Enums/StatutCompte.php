<?php

namespace App\Modules\Noyau\Enums;

enum StatutCompte: string
{
    case EnAttenteActivation = 'EN_ATTENTE_ACTIVATION';
    case Actif = 'ACTIF';
    case Desactive = 'DESACTIVE';
    case Revoque = 'REVOQUE';
}
