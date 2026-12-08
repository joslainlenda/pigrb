<?php

/*
 * Mots de passe hachés en Argon2id (règle validée par la DEAMB).
 * Les tests abaissent le coût par variables d'environnement (phpunit.xml).
 */
return [
    'driver' => 'argon2id',

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => true,
];
