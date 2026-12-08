<?php

/*
 * Seules les valeurs propres au projet sont redéfinies ; le reste vient du framework.
 * Français et UTC par défaut, même sans .env (CI, hébergement).
 */
return [
    'timezone' => env('APP_TIMEZONE', 'UTC'),
    'locale' => env('APP_LOCALE', 'fr'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'fr'),
    'faker_locale' => env('APP_FAKER_LOCALE', 'fr_FR'),
];
