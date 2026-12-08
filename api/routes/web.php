<?php

use Illuminate\Support\Facades\Route;

// L'interface est servie par l'application Angular ; l'API n'expose ici que son état.
Route::get('/', fn () => response()->json(['application' => 'PIGRB', 'api' => '/api/v1']));
