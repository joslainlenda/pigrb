<?php

namespace App\Modules\Pigrb\Passifs;

/**
 * Catalogue PROVISOIRE des passifs éventuels (étape 5g), à valider par la DEAMB : natures,
 * statuts et actions. Montants en milliards de CDF, comme les évaluations.
 */
final class CataloguePassifs
{
    public const PERMISSION = 'pigrb.passif.gerer';

    public const NATURES = [
        'GARANTIE' => 'Garantie de l\'État',
        'PPP' => 'Partenariat public-privé',
        'CONTENTIEUX' => 'Contentieux contre l\'État',
        'ENGAGEMENT_CONDITIONNEL' => 'Autre engagement conditionnel',
    ];

    public const STATUTS = [
        'ACTIF' => 'Actif',
        'APPELE' => 'Appelé',
        'ETEINT' => 'Éteint',
    ];

    /** Action => statuts de départ ; l'arrivée dépend de l'action (voir GestionPassifs). */
    public const ACTIONS = [
        'appeler' => ['ACTIF', 'APPELE'],
        'eteindre' => ['ACTIF', 'APPELE'],
        'reactiver' => ['ETEINT'],
    ];

    /** Horizon des échéances proches, en jours (valeur provisoire). */
    public const HORIZON_ECHEANCE = 365;
}
