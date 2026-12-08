<?php

use App\Modules\Noyau\Http\Controllers\ReferentielController;
use App\Modules\Noyau\Referentiels;
use Illuminate\Support\Facades\Route;

// Contrat : GET /referentiels/{table}. L'authentification sera ajoutée à l'itération 2.
Route::get('referentiels/{table}', [ReferentielController::class, 'index'])
    ->whereIn('table', Referentiels::TABLES)
    ->name('referentiels.index');
