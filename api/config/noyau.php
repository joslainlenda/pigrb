<?php

/*
 * Paramètres du noyau commun. Les délais sont ceux validés par la DEAMB (docs/decisions.md).
 */
return [
    'demandes' => [
        // Preuve de travail anti-robot : nombre de bits nuls en tête de SHA-256(défi:solution).
        'defi_difficulte' => (int) env('NOYAU_DEFI_DIFFICULTE', 18),
        'defi_minutes' => 30,
        'envois_par_heure_et_ip' => 5,
        'envois_par_jour_et_telephone' => 3,
        'jours_alerte' => 10,
        'jours_complement' => 20,
        'mois_purge_rejets' => 3,
        'photo_ko_max' => 5 * 1024,
        // Disque des documents : s3 (MinIO) en déploiement, local en développement.
        'disque' => env('NOYAU_DISQUE_DOCUMENTS', env('FILESYSTEM_DISK', 'local')),
    ],

    // Utilisateurs connectés : compte dont la session a servi dans les N dernières minutes.
    'connectes' => [
        'minutes' => (int) env('NOYAU_CONNECTES_MINUTES', 5),
    ],

    // Analyse antivirus des fichiers reçus : clamd (démon ClamAV) en ligne ; « developpement » par
    // défaut sur le poste local (APP_ENV=local), où les fichiers sont déclarés sains dès le dépôt.
    'antivirus' => [
        'pilote' => env('NOYAU_ANTIVIRUS', env('APP_ENV') === 'local' ? 'developpement' : 'clamd'),
        'hote' => env('NOYAU_CLAMD_HOTE', '127.0.0.1'),
        'port' => (int) env('NOYAU_CLAMD_PORT', 3310),
    ],

    // Durée de validité d'un lien signé vers un document.
    'documents' => [
        'minutes_lien' => 5,
    ],
];
