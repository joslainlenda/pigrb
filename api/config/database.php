<?php

/*
 * Seule la connexion PostgreSQL est redéfinie ; le reste vient des valeurs par défaut du framework.
 * Le chemin de recherche couvre les trois schémas du modèle, pour que migrate:fresh les vide tous.
 */
return [
    'default' => env('DB_CONNECTION', 'pgsql'),

    'connections' => [
        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'pigrb'),
            'username' => env('DB_USERNAME', 'pigrb'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public,reference,noyau,audit,pigrb,messagerie',
            // Horodatages stockés et lus en UTC ; l'affichage en heure de Kinshasa se fait côté interface.
            'timezone' => 'UTC',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],
    ],
];
