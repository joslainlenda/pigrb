<?php

namespace App\Modules\Noyau\Documents;

use RuntimeException;

/** L'antivirus ne répond pas : le document reste EN_ATTENTE et sera repris à la prochaine passe. */
final class AntivirusIndisponible extends RuntimeException {}
