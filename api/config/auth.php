<?php

use App\Modules\Noyau\Models\CompteUtilisateur;

/*
 * Authentification : session Laravel (Sanctum en mode SPA) sur les comptes utilisateurs du noyau.
 * Aucun courtier de réinitialisation Laravel : les liens passent par noyau.jeton_compte.
 */
return [
    'defaults' => [
        'guard' => 'web',
        'passwords' => null,
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'comptes',
        ],
    ],

    'providers' => [
        'comptes' => [
            'driver' => 'eloquent',
            'model' => CompteUtilisateur::class,
        ],
    ],

    'passwords' => [],

    'password_timeout' => 10800,
];
