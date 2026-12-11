<?php

namespace App\Modules\Pigrb\Donnees;

/**
 * Catalogue initial des données économiques (étape 5e). Liste PROVISOIRE, à valider par la
 * DEAMB : le seeder ne fait que créer ce qui manque, sans jamais écraser une valeur réglée.
 */
final class CatalogueDonnees
{
    public const PERMISSION_SAISIR = 'pigrb.donnee.saisir';

    public const PERMISSION_VALIDER = 'pigrb.donnee.valider';

    /** @var array<string, string> */
    public const UNITES = [
        'MDS_CDF' => 'Mds CDF',
        'MDS_CDF_CONSTANTS' => 'Mds CDF constants',
        'INDICE' => 'indice',
        'POURCENT' => '%',
        'CDF_PAR_USD' => 'CDF pour 1 USD',
        'USD_TONNE' => 'USD la tonne',
        'USD_BARIL' => 'USD le baril',
        'MIO_USD' => 'millions USD',
    ];

    /** @var array<string, string> */
    public const DOMAINES = [
        'SECTEUR_REEL' => 'Secteur réel',
        'PRIX' => 'Prix',
        'FINANCES_PUBLIQUES' => 'Finances publiques',
        'EXTERIEUR' => 'Secteur extérieur',
        'MONETAIRE' => 'Secteur monétaire',
    ];

    /** @var array<string, string> */
    public const NATURES = [
        'REALISATION' => 'Réalisation',
        'ESTIMATION' => 'Estimation',
        'PREVISION' => 'Prévision',
    ];

    /** @var array<string, string> */
    public const TYPES_SOURCE = [
        'NATIONALE' => 'Institution nationale',
        'INTERNATIONALE' => 'Institution internationale',
        'INTERNE' => 'Ministère du Budget',
    ];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> code => [libellé, unité, domaine, description] */
    public const VARIABLES_INITIALES = [
        'PIB_NOMINAL' => ['PIB nominal', 'MDS_CDF', 'SECTEUR_REEL', 'Produit intérieur brut aux prix courants.'],
        'PIB_REEL' => ['PIB réel', 'MDS_CDF_CONSTANTS', 'SECTEUR_REEL', 'Produit intérieur brut aux prix constants, pour la croissance.'],
        'IPC_MOYEN' => ['Indice des prix à la consommation (moyenne annuelle)', 'INDICE', 'PRIX', 'Pour l\'inflation moyenne.'],
        'TAUX_CHANGE_MOYEN' => ['Taux de change moyen', 'CDF_PAR_USD', 'MONETAIRE', 'Francs congolais pour un dollar américain, moyenne de la période.'],
        'RECETTES_TOTALES' => ['Recettes publiques totales', 'MDS_CDF', 'FINANCES_PUBLIQUES', 'Recettes du budget général, dons compris.'],
        'DEPENSES_TOTALES' => ['Dépenses publiques totales', 'MDS_CDF', 'FINANCES_PUBLIQUES', 'Dépenses du budget général.'],
        'SOLDE_BUDGETAIRE' => ['Solde budgétaire', 'MDS_CDF', 'FINANCES_PUBLIQUES', 'Recettes moins dépenses ; négatif en cas de déficit.'],
        'DETTE_PUBLIQUE' => ['Encours de la dette publique', 'MDS_CDF', 'FINANCES_PUBLIQUES', 'Dette intérieure et extérieure en fin de période.'],
        'COURS_CUIVRE' => ['Cours du cuivre', 'USD_TONNE', 'EXTERIEUR', 'Cours moyen sur la période.'],
        'COURS_COBALT' => ['Cours du cobalt', 'USD_TONNE', 'EXTERIEUR', 'Cours moyen sur la période.'],
        'COURS_PETROLE' => ['Cours du pétrole brut', 'USD_BARIL', 'EXTERIEUR', 'Cours moyen sur la période.'],
        'RESERVES_CHANGE' => ['Réserves internationales', 'MIO_USD', 'MONETAIRE', 'Réserves de change en fin de période.'],
    ];

    /** @var array<string, array{0: string, 1: string, 2: string|null}> code => [libellé, type, adresse] */
    public const SOURCES_INITIALES = [
        'BCC' => ['Banque Centrale du Congo', 'NATIONALE', 'https://www.bcc.cd'],
        'INS' => ['Institut National de la Statistique', 'NATIONALE', null],
        'DGDP' => ['Direction Générale de la Dette Publique', 'NATIONALE', null],
        'MIN_BUDGET' => ['Ministère du Budget', 'INTERNE', null],
        'MIN_FINANCES' => ['Ministère des Finances', 'NATIONALE', null],
        'FMI' => ['Fonds monétaire international', 'INTERNATIONALE', 'https://www.imf.org'],
        'BANQUE_MONDIALE' => ['Banque mondiale', 'INTERNATIONALE', 'https://www.worldbank.org'],
    ];
}
