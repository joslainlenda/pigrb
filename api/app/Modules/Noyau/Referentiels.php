<?php

namespace App\Modules\Noyau;

/**
 * Les six référentiels du noyau (schéma « reference ») et leurs colonnes propres,
 * exposées dans le champ « attributs » du contrat (schéma ValeurReferentiel).
 */
final class Referentiels
{
    public const TABLES = [
        'grade',
        'niveau_etudes',
        'position_administrative',
        'etat_civil',
        'banque',
        'type_element_remuneration',
    ];

    /** @var array<string, list<string>> */
    public const ATTRIBUTS = [
        'grade' => ['responsable_structure'],
        'niveau_etudes' => [],
        'position_administrative' => [],
        'etat_civil' => ['exige_conjoint'],
        'banque' => ['code_swift'],
        'type_element_remuneration' => ['question', 'exige_compte'],
    ];
}
