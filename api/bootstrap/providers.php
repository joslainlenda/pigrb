<?php

use App\Modules\Messagerie\MessagerieServiceProvider;
use App\Modules\Noyau\NoyauServiceProvider;
use App\Modules\Pigrb\PigrbServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    NoyauServiceProvider::class,
    PigrbServiceProvider::class,
    MessagerieServiceProvider::class,
];
