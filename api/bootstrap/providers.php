<?php

use App\Modules\Noyau\NoyauServiceProvider;
use App\Modules\Pigrb\PigrbServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    NoyauServiceProvider::class,
    PigrbServiceProvider::class,
];
