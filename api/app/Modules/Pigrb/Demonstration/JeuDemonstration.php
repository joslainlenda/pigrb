<?php

namespace App\Modules\Pigrb\Demonstration;

/**
 * Jeu de démonstration FICTIF du module PIGRB : 20 risques budgétaires plausibles, leurs
 * évaluations et quelques mesures, pour voir le comportement de l'application. Les montants
 * (milliards de CDF), le PIB et les probabilités sont inventés et ne valent pas estimation.
 *
 * Niveaux visés avec la méthode provisoire (PIB fictif de 185 000 Mds CDF) : 120 → I1,
 * 500 → I2, 1 400 → I3, 3 500 → I4, 7 400 → I5 ; 5 % → P1, 20 % → P2, 40 % → P3, 60 % → P4,
 * 80 % → P5.
 */
final class JeuDemonstration
{
    public const PIB = 185000;

    public const PERIODE = '2026';

    /**
     * Séries annuelles FICTIVES (valeurs inventées) : code => [année => valeur]. 2025 est une
     * estimation, 2026 une prévision ; 2018 sert au calcul des variations de 2019.
     *
     * @var array<string, array<int, float|int>>
     */
    public const SERIES = [
        'PIB_NOMINAL' => [2019 => 78000, 2020 => 86000, 2021 => 105000, 2022 => 128000, 2023 => 150000, 2024 => 168000, 2025 => 178000, 2026 => 185000],
        'PIB_REEL' => [2018 => 30000, 2019 => 31300, 2020 => 31600, 2021 => 33500, 2022 => 36600, 2023 => 39700, 2024 => 42200, 2025 => 44600, 2026 => 47000],
        'IPC_MOYEN' => [2018 => 100, 2019 => 104.7, 2020 => 116.5, 2021 => 126.7, 2022 => 138.5, 2023 => 194, 2024 => 228, 2025 => 249, 2026 => 268],
        'TAUX_CHANGE_MOYEN' => [2018 => 1622, 2019 => 1647, 2020 => 1851, 2021 => 1989, 2022 => 2008, 2023 => 2390, 2024 => 2780, 2025 => 2870, 2026 => 2950],
        'RECETTES_TOTALES' => [2019 => 9800, 2020 => 9600, 2021 => 13200, 2022 => 18700, 2023 => 21000, 2024 => 24500, 2025 => 27100, 2026 => 29500],
        'DEPENSES_TOTALES' => [2019 => 10900, 2020 => 11800, 2021 => 14100, 2022 => 20400, 2023 => 24000, 2024 => 27200, 2025 => 30300, 2026 => 32800],
        'SOLDE_BUDGETAIRE' => [2019 => -1100, 2020 => -2200, 2021 => -900, 2022 => -1700, 2023 => -3000, 2024 => -2700, 2025 => -3200, 2026 => -3300],
        'DETTE_PUBLIQUE' => [2019 => 14000, 2020 => 18500, 2021 => 23000, 2022 => 27500, 2023 => 33000, 2024 => 36000, 2025 => 38500, 2026 => 41000],
        'COURS_CUIVRE' => [2019 => 6000, 2020 => 6180, 2021 => 9320, 2022 => 8820, 2023 => 8480, 2024 => 9150, 2025 => 9600, 2026 => 9200],
        'RESERVES_CHANGE' => [2019 => 1000, 2020 => 710, 2021 => 3500, 2022 => 4600, 2023 => 5100, 2024 => 6000, 2025 => 6200, 2026 => 6000],
    ];

    /**
     * Seconde source, divergente sur deux valeurs (PIB nominal et dette 2025) pour montrer l'arbitrage.
     *
     * @var array<string, array<int, float|int>>
     */
    public const SECONDE_SOURCE = [
        'PIB_NOMINAL' => [2024 => 168000, 2025 => 181000],
        'PIB_REEL' => [2024 => 42200, 2025 => 44600],
        'DETTE_PUBLIQUE' => [2024 => 36000, 2025 => 39200],
    ];

    /** @var array<string, array<int, float|int>> Jeu laissé en attente de validation. */
    public const EN_ATTENTE = [
        'COURS_COBALT' => [2023 => 33000, 2024 => 26000, 2025 => 24000],
    ];

    /**
     * Modèle de transmission FICTIF : coefficients inventés pour la démonstration, à ne jamais
     * prendre pour des valeurs méthodologiques (elles sont à établir et valider par la DEAMB).
     *
     * @var array{code: string, libelle: string, description: string, agregation: string, coefficients: list<array{variable_source: string, variable_cible: string, type: string, valeur: float|int, retard: int, justification: string}>}
     */
    public const MODELE = [
        'code' => 'DEMONSTRATION',
        'libelle' => 'Modèle de transmission de démonstration',
        'description' => 'Coefficients inventés pour la démonstration ; ils ne résultent d\'aucune estimation.',
        'agregation' => 'ADDITIF',
        'coefficients' => [
            ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'RECETTES_TOTALES', 'type' => 'ELASTICITE', 'valeur' => 0.35, 'retard' => 0, 'justification' => 'Valeur fictive (démonstration).'],
            ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'PIB_NOMINAL', 'type' => 'ELASTICITE', 'valeur' => 0.1, 'retard' => 0, 'justification' => 'Valeur fictive (démonstration).'],
            ['variable_source' => 'TAUX_CHANGE_MOYEN', 'variable_cible' => 'DEPENSES_TOTALES', 'type' => 'ELASTICITE', 'valeur' => 0.25, 'retard' => 0, 'justification' => 'Valeur fictive (démonstration).'],
            ['variable_source' => 'TAUX_CHANGE_MOYEN', 'variable_cible' => 'DETTE_PUBLIQUE', 'type' => 'ELASTICITE', 'valeur' => 0.4, 'retard' => 0, 'justification' => 'Part fictive de la dette en devises (démonstration).'],
            ['variable_source' => 'COURS_PETROLE', 'variable_cible' => 'DEPENSES_TOTALES', 'type' => 'SENSIBILITE', 'valeur' => 12, 'retard' => 0, 'justification' => 'Valeur fictive (démonstration).'],
            ['variable_source' => 'RECETTES_TOTALES', 'variable_cible' => 'SOLDE_BUDGETAIRE', 'type' => 'DIRECT', 'valeur' => 1, 'retard' => 0, 'justification' => 'Identité comptable : solde = recettes - dépenses.'],
            ['variable_source' => 'DEPENSES_TOTALES', 'variable_cible' => 'SOLDE_BUDGETAIRE', 'type' => 'DIRECT', 'valeur' => -1, 'retard' => 0, 'justification' => 'Identité comptable : solde = recettes - dépenses.'],
            ['variable_source' => 'SOLDE_BUDGETAIRE', 'variable_cible' => 'DETTE_PUBLIQUE', 'type' => 'DIRECT', 'valeur' => -1, 'retard' => 1, 'justification' => 'Déficit financé par l\'endettement, l\'année suivante (hypothèse fictive).'],
        ],
    ];

    /** @var array<string, array<int, float|int>> Hypothèses FICTIVES au-delà des séries (2027 et 2028). */
    public const HYPOTHESES = [
        'PIB_NOMINAL' => [2027 => 196000, 2028 => 208000],
        'COURS_CUIVRE' => [2027 => 9300, 2028 => 9400],
        'TAUX_CHANGE_MOYEN' => [2027 => 3030, 2028 => 3100],
        'RECETTES_TOTALES' => [2027 => 31500, 2028 => 33600],
        'DEPENSES_TOTALES' => [2027 => 34900, 2028 => 37000],
        'SOLDE_BUDGETAIRE' => [2027 => -3400, 2028 => -3400],
        'DETTE_PUBLIQUE' => [2027 => 44400, 2028 => 47800],
    ];

    /**
     * Simulations FICTIVES : la première validée, la seconde laissée en brouillon exécuté.
     * risque : intitulé de la fiche du registre de démonstration à lier.
     *
     * @var list<array{intitule: string, description: string, type: string, debut: int, fin: int, risque: string, valider: bool, chocs: list<array{variable: string, mode: string, valeur: float|int, profil: string, annee_debut: int, annee_fin: ?int, commentaire: string}>}>
     */
    public const SIMULATIONS = [
        [
            'intitule' => 'Chute durable de 30 % du cours du cuivre',
            'description' => 'Test de résistance de démonstration : le cuivre perd 30 % dès 2026 et ne se redresse pas.',
            'type' => 'TEST_RESISTANCE', 'debut' => 2026, 'fin' => 2028,
            'risque' => 'Baisse des cours du cuivre et du cobalt', 'valider' => true,
            'chocs' => [['variable' => 'COURS_CUIVRE', 'mode' => 'RELATIF', 'valeur' => -30, 'profil' => 'PERMANENT', 'annee_debut' => 2026, 'annee_fin' => null, 'commentaire' => 'Choc fictif (démonstration).']],
        ],
        [
            'intitule' => 'Dépréciation progressive du franc de 20 %',
            'description' => 'Scénario de démonstration : le franc se déprécie progressivement de 20 % entre 2026 et 2028.',
            'type' => 'SCENARIO', 'debut' => 2026, 'fin' => 2028,
            'risque' => 'Dépréciation du franc congolais', 'valider' => false,
            'chocs' => [['variable' => 'TAUX_CHANGE_MOYEN', 'mode' => 'RELATIF', 'valeur' => 20, 'profil' => 'PROGRESSIF', 'annee_debut' => 2026, 'annee_fin' => 2028, 'commentaire' => 'Choc fictif (démonstration).']],
        ],
    ];

    /**
     * Passifs éventuels FICTIFS (Mds CDF) ; risque : intitulé de la fiche du registre à lier.
     * appel : montant appelé cumulé à enregistrer après création ; eteindre : passif éteint.
     *
     * @var list<array{intitule: string, nature: string, description: string, beneficiaire: string, institution: ?string, fondement: ?string, date_octroi: ?string, date_echeance: ?string, montant_maximal: float|int, probabilite_appel: float|int|null, justification_probabilite: ?string, risque: ?string, appel: float|int|null, eteindre: bool}>
     */
    public const PASSIFS = [
        [
            'intitule' => 'Garantie d\'un emprunt de l\'entreprise publique d\'électricité', 'nature' => 'GARANTIE',
            'description' => 'Garantie de l\'État sur un emprunt bancaire destiné à la réhabilitation de centrales hydroélectriques.',
            'beneficiaire' => 'Entreprise publique d\'électricité (fictive)', 'institution' => 'Banque commerciale (fictive)',
            'fondement' => 'Convention de garantie (fictive)', 'date_octroi' => '2024-04-15', 'date_echeance' => '2027-04-15',
            'montant_maximal' => 1450, 'probabilite_appel' => 25, 'justification_probabilite' => 'Trésorerie tendue et pertes techniques élevées (démonstration).',
            'risque' => 'Dégradation financière d\'une entreprise publique d\'électricité', 'appel' => 180, 'eteindre' => false,
        ],
        [
            'intitule' => 'Garantie des titres émis par la société de transport urbain', 'nature' => 'GARANTIE',
            'description' => 'Garantie de l\'État sur un emprunt obligataire pour le renouvellement du parc d\'autobus.',
            'beneficiaire' => 'Société de transport urbain (fictive)', 'institution' => 'Investisseurs institutionnels (fictifs)',
            'fondement' => 'Arrêté de garantie (fictif)', 'date_octroi' => '2025-01-20', 'date_echeance' => '2029-01-20',
            'montant_maximal' => 620, 'probabilite_appel' => 10, 'justification_probabilite' => 'Recettes régulières, encours modéré (démonstration).',
            'risque' => 'Appel des garanties accordées par l\'État', 'appel' => null, 'eteindre' => false,
        ],
        [
            'intitule' => 'Indemnité de résiliation du PPP de la route de contournement', 'nature' => 'PPP',
            'description' => 'Indemnité due au partenaire privé en cas de résiliation anticipée du contrat de concession routière.',
            'beneficiaire' => 'Concessionnaire routier (fictif)', 'institution' => null,
            'fondement' => 'Contrat de concession, clause de résiliation (fictif)', 'date_octroi' => '2023-09-01', 'date_echeance' => '2043-09-01',
            'montant_maximal' => 2300, 'probabilite_appel' => 8, 'justification_probabilite' => 'Trafic inférieur aux prévisions du contrat (démonstration).',
            'risque' => 'Résiliation anticipée d\'un contrat de PPP routier', 'appel' => null, 'eteindre' => false,
        ],
        [
            'intitule' => 'Litige commercial avec un fournisseur d\'équipements', 'nature' => 'CONTENTIEUX',
            'description' => 'Réclamation d\'un fournisseur pour des livraisons contestées, pendante devant une juridiction arbitrale.',
            'beneficiaire' => 'Fournisseur d\'équipements (fictif)', 'institution' => 'Juridiction arbitrale (fictive)',
            'fondement' => 'Requête d\'arbitrage (fictive)', 'date_octroi' => '2025-06-10', 'date_echeance' => null,
            'montant_maximal' => 340, 'probabilite_appel' => null, 'justification_probabilite' => null,
            'risque' => null, 'appel' => null, 'eteindre' => false,
        ],
        [
            'intitule' => 'Garantie d\'un crédit de campagne agricole', 'nature' => 'GARANTIE',
            'description' => 'Garantie de l\'État sur un crédit de campagne, remboursé à l\'échéance par l\'emprunteur.',
            'beneficiaire' => 'Office agricole (fictif)', 'institution' => 'Banque de développement (fictive)',
            'fondement' => 'Convention de garantie (fictive)', 'date_octroi' => '2024-02-01', 'date_echeance' => '2026-02-01',
            'montant_maximal' => 150, 'probabilite_appel' => 5, 'justification_probabilite' => 'Crédit remboursé (démonstration).',
            'risque' => null, 'appel' => null, 'eteindre' => true,
        ],
    ];

    /** DRB FICTIVE : produite, soumise par l'analyste et validée par le superviseur, non diffusée. */
    public const DRB = [
        'exercice' => 2027,
        'intitule' => 'Déclaration sur les risques budgétaires 2027 (démonstration)',
        'synthese' => 'Document de démonstration : les risques, montants et appréciations sont inventés. '
            .'Les risques retenus sont ceux que les critères provisoires proposent (criticité élevée ou critique, '
            .'alerte exceptionnelle, passif éventuel lié), plus un risque ajouté à la main.',
        'ajout' => 'Difficultés de refinancement des titres publics',
        'motif_ajout' => 'Risque suivi de près par le cabinet malgré une criticité modérée (démonstration).',
    ];

    /** Données brutes ; à lire par risques(), qui en donne le type. */
    private const RISQUES = [
        [
            'famille' => 'R1', 'categorie' => 'R1_MATIERES_PREMIERES',
            'intitule' => 'Baisse des cours du cuivre et du cobalt',
            'description' => 'Une baisse durable des cours mondiaux du cuivre et du cobalt réduirait les recettes minières (redevances, impôt sur les bénéfices, dividendes).',
            'facteurs' => 'Ralentissement de la demande mondiale, hausse de l\'offre, stocks élevés.',
            'canaux' => 'Recettes minières, recettes de TVA à l\'import, réserves de change.',
            'structure' => 'BUR-RB-MACRO', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'EXOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-01-20', 'etat' => 'VALIDE',
            'evaluations' => [
                ['2026-03-15', 40, ['RECETTES' => 3500], 'VALIDEE', [20, 1800], 'INITIALE'],
                ['2026-10-05', 60, ['RECETTES' => 3500, 'SOLDE' => 1400], 'VALIDEE', [40, 1800], 'EVENEMENTIELLE'],
            ],
            'mesures' => [[
                'intitule' => 'Réserve de précaution sur les recettes minières', 'description' => 'Mettre en réserve une partie des recettes minières excédentaires pour amortir une baisse des cours.',
                'debut' => '2026-04-01', 'fin' => '2026-12-31', 'cout' => 900,
                'suivis' => [['2026-06-30', 'EN_COURS', 30, 250, 'Première tranche mise en réserve.'], ['2026-09-30', 'EN_COURS', 55, 480, 'Deuxième tranche mise en réserve.']],
            ]],
        ],
        [
            'famille' => 'R1', 'categorie' => 'R1_CHANGE',
            'intitule' => 'Dépréciation du franc congolais',
            'description' => 'Une dépréciation marquée du franc congolais renchérirait le service de la dette en devises et certaines dépenses courantes.',
            'facteurs' => 'Baisse des réserves de change, choc sur les termes de l\'échange, financement monétaire.',
            'canaux' => 'Service de la dette extérieure, dépenses en devises, inflation importée.',
            'structure' => 'BUR-RB-MACRO', 'horizon' => 1, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'INDIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-01-25', 'etat' => 'VALIDE',
            'evaluations' => [['2026-04-10', 60, ['DETTE' => 3500, 'DEPENSES' => 1400], 'VALIDEE', [40, 1400], 'INITIALE']],
            'mesures' => [[
                'intitule' => 'Couverture d\'une partie du service de la dette en devises', 'description' => 'Constituer un compte de couverture alimenté chaque mois pour le service de la dette en devises.',
                'debut' => '2026-03-01', 'fin' => '2026-09-30', 'cout' => 600,
                'suivis' => [['2026-07-15', 'EN_COURS', 40, 200, 'Alimentation du compte en retard sur le calendrier.']],
            ]],
        ],
        [
            'famille' => 'R1', 'categorie' => 'R1_INFLATION',
            'intitule' => 'Résurgence de l\'inflation',
            'description' => 'Une accélération de l\'inflation augmenterait les dépenses indexées et la pression sur les salaires publics.',
            'facteurs' => 'Hausse des prix alimentaires et des carburants, dépréciation monétaire.',
            'canaux' => 'Dépenses de biens et services, revendications salariales.',
            'structure' => 'BUR-RB-MACRO', 'horizon' => 1, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'INDIRECT', 'caractere' => null, 'identifie_le' => '2026-02-03', 'etat' => 'VALIDE',
            'evaluations' => [['2026-04-20', 40, ['DEPENSES' => 1400], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R1', 'categorie' => 'R1_CROISSANCE',
            'intitule' => 'Ralentissement de la croissance économique',
            'description' => 'Une croissance plus faible que prévu réduirait l\'assiette fiscale et les recettes courantes.',
            'facteurs' => 'Baisse de la production minière, recul de l\'investissement.',
            'canaux' => 'Recettes fiscales et non fiscales.',
            'structure' => 'BUR-RB-MACRO', 'horizon' => 3, 'tendance' => 'BAISSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => null, 'identifie_le' => '2026-02-10', 'etat' => 'VALIDE',
            'evaluations' => [['2026-05-05', 20, ['RECETTES' => 1400], 'VALIDEE', [10, 900], 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R1', 'categorie' => 'R1_ECONOMIE_CHINOISE',
            'intitule' => 'Ralentissement de la demande chinoise',
            'description' => 'Un ralentissement de l\'économie chinoise, premier acheteur des minerais, pèserait sur les volumes exportés.',
            'facteurs' => 'Crise immobilière, baisse de la production industrielle.',
            'canaux' => 'Recettes d\'exportation et recettes minières.',
            'structure' => 'BUR-RB-MACRO', 'horizon' => 3, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'INDIRECT', 'caractere' => null, 'identifie_le' => '2026-02-18', 'etat' => 'VALIDE',
            'evaluations' => [['2026-05-12', 20, ['RECETTES' => 3500], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R2', 'categorie' => 'R2_REFINANCEMENT',
            'intitule' => 'Difficultés de refinancement des titres publics',
            'description' => 'Une faible demande aux adjudications de bons du Trésor obligerait à recourir à des financements plus coûteux.',
            'facteurs' => 'Liquidité bancaire réduite, concentration des échéances.',
            'canaux' => 'Trésorerie de l\'État, charge d\'intérêts.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-03-02', 'etat' => 'VALIDE',
            'evaluations' => [['2026-05-20', 40, ['TRESORERIE' => 1400, 'DETTE' => 500], 'VALIDEE', [20, 900], 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R2', 'categorie' => 'R2_TAUX_INTERET',
            'intitule' => 'Hausse des taux d\'intérêt des emprunts extérieurs',
            'description' => 'Un resserrement des conditions financières mondiales augmenterait le coût des nouveaux emprunts à taux variable.',
            'facteurs' => 'Politique monétaire des grandes banques centrales.',
            'canaux' => 'Charge d\'intérêts de la dette extérieure.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 3, 'tendance' => 'BAISSE',
            'origine' => 'EXOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-03-05', 'etat' => 'VALIDE',
            'evaluations' => [['2026-06-02', 60, ['DETTE' => 500], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R2', 'categorie' => 'R2_GARANTIES',
            'intitule' => 'Appel des garanties accordées par l\'État',
            'description' => 'La défaillance d\'emprunteurs garantis entraînerait l\'appel de garanties de l\'État.',
            'facteurs' => 'Difficultés financières des bénéficiaires de garanties.',
            'canaux' => 'Dépenses imprévues, dette publique.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 3, 'tendance' => 'STABLE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-03-10', 'etat' => 'VALIDE',
            'evaluations' => [['2026-06-10', 20, ['DETTE' => 3500], 'VALIDEE', [10, 1400], 'INITIALE']],
            'mesures' => [[
                'intitule' => 'Registre des garanties et suivi des bénéficiaires', 'description' => 'Tenir le registre des garanties accordées et suivre chaque trimestre la situation des bénéficiaires.',
                'debut' => '2026-02-01', 'fin' => '2026-08-31', 'cout' => 40,
                'suivis' => [['2026-05-31', 'EN_COURS', 60, 25, 'Registre constitué, suivi en place.'], ['2026-08-20', 'REALISEE', 100, 38, 'Premier rapport trimestriel produit.']],
            ]],
        ],
        [
            'famille' => 'R3', 'categorie' => 'R3_ENTREPRISES',
            'intitule' => 'Dégradation financière d\'une entreprise publique d\'électricité',
            'description' => 'Les pertes d\'exploitation d\'une entreprise publique d\'électricité (cas fictif) pourraient exiger des transferts de l\'État.',
            'facteurs' => 'Tarifs inférieurs aux coûts, impayés, vétusté des installations.',
            'canaux' => 'Subventions et transferts, reprise de dettes.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 3, 'tendance' => 'HAUSSE',
            'origine' => 'ENDOGENE', 'mode' => 'INDIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-03-18', 'etat' => 'VALIDE',
            'evaluations' => [['2026-06-25', 60, ['DEPENSES' => 3500], 'VALIDEE', [40, 1400], 'INITIALE']],
            'mesures' => [[
                'intitule' => 'Contrat de performance avec l\'entreprise', 'description' => 'Conclure un contrat de performance fixant des objectifs de recouvrement et de réduction des pertes.',
                'debut' => '2027-01-01', 'fin' => '2027-12-31', 'cout' => 150, 'suivis' => [],
            ]],
        ],
        [
            'famille' => 'R3', 'categorie' => 'R3_PPP',
            'intitule' => 'Résiliation anticipée d\'un contrat de PPP routier',
            'description' => 'La résiliation d\'un partenariat public-privé routier (cas fictif) ouvrirait droit à une indemnité au partenaire.',
            'facteurs' => 'Litige sur les péages, trafic inférieur aux prévisions.',
            'canaux' => 'Indemnités de résiliation, reprise des dettes du projet.',
            'structure' => 'BUR-RB-INST', 'horizon' => 5, 'tendance' => 'STABLE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-09-14', 'etat' => 'VALIDE_TECHNIQUE',
            'evaluations' => [], 'mesures' => [],
        ],
        [
            'famille' => 'R4', 'categorie' => 'R4_CREDIT',
            'intitule' => 'Hausse des créances en souffrance des banques',
            'description' => 'La montée des prêts non performants fragiliserait les banques et pourrait appeler un soutien public.',
            'facteurs' => 'Ralentissement économique, retards de paiement de l\'État.',
            'canaux' => 'Recapitalisation, garanties de dépôts.',
            'structure' => 'BUR-RB-INST', 'horizon' => 3, 'tendance' => 'STABLE',
            'origine' => 'ENDOGENE', 'mode' => 'INDIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-04-02', 'etat' => 'VALIDE',
            'evaluations' => [['2026-07-01', 20, ['DEPENSES' => 500], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R4', 'categorie' => 'R4_SYSTEMIQUE',
            'intitule' => 'Faillite d\'une banque d\'importance systémique',
            'description' => 'Peu probable, la faillite d\'une grande banque (cas fictif) aurait un coût budgétaire très élevé.',
            'facteurs' => 'Choc de liquidité, fraude, contagion.',
            'canaux' => 'Recapitalisation, garantie des dépôts, perte de recettes.',
            'structure' => 'BUR-RB-INST', 'horizon' => 5, 'tendance' => 'STABLE',
            'origine' => 'ENDOGENE', 'mode' => 'INDIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-04-08', 'etat' => 'VALIDE',
            'evaluations' => [['2026-07-08', 5, ['DEPENSES' => 7400], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R5', 'categorie' => 'R5_SECURITE',
            'intitule' => 'Dégradation de la situation sécuritaire dans l\'Est',
            'description' => 'Une aggravation des conflits dans l\'Est augmenterait les dépenses de défense et d\'assistance humanitaire.',
            'facteurs' => 'Reprise des hostilités, déplacements de populations.',
            'canaux' => 'Dépenses de sécurité, pertes de recettes locales.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-01-12', 'etat' => 'VALIDE',
            'evaluations' => [
                ['2026-02-20', 60, ['DEPENSES' => 3500], 'VALIDEE', [40, 3500], 'INITIALE'],
                ['2026-09-15', 80, ['DEPENSES' => 3500, 'RECETTES' => 500], 'VALIDEE', [60, 3500], 'EVENEMENTIELLE'],
            ],
            'mesures' => [[
                'intitule' => 'Provision pour dépenses sécuritaires imprévues', 'description' => 'Inscrire une provision dans la loi de finances pour les dépenses sécuritaires imprévues.',
                'debut' => '2026-01-01', 'fin' => '2026-12-31', 'cout' => 1200,
                'suivis' => [['2026-06-30', 'EN_COURS', 50, 700, 'Provision consommée à moitié au premier semestre.']],
            ]],
        ],
        [
            'famille' => 'R5', 'categorie' => 'R5_SANTE',
            'intitule' => 'Épidémie exigeant une riposte sanitaire',
            'description' => 'Une épidémie d\'ampleur nationale nécessiterait une riposte sanitaire financée sur le budget.',
            'facteurs' => 'Foyers épidémiques, faible couverture vaccinale.',
            'canaux' => 'Dépenses de santé imprévues.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 1, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'DIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-04-15', 'etat' => 'VALIDE',
            'evaluations' => [['2026-07-20', 40, ['DEPENSES' => 500], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R6', 'categorie' => 'R6_MASSE_SALARIALE',
            'intitule' => 'Dérapage de la masse salariale',
            'description' => 'Des recrutements et revalorisations non budgétisés feraient dépasser l\'enveloppe de la masse salariale.',
            'facteurs' => 'Accords salariaux, recrutements hors plan, agents fictifs sur les listes de paie.',
            'canaux' => 'Dépenses de personnel.',
            'structure' => 'BUR-RB-INST', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-02-25', 'etat' => 'VALIDE',
            'evaluations' => [
                ['2026-05-28', 80, ['DEPENSES' => 1400], 'VALIDEE', [60, 1400], 'INITIALE'],
                ['2026-11-20', 60, ['DEPENSES' => 1400], 'SOUMISE', [40, 900], 'ANNUELLE'],
            ],
            'mesures' => [],
        ],
        [
            'famille' => 'R6', 'categorie' => 'R6_AIDE_EXTERIEURE',
            'intitule' => 'Retard des appuis budgétaires extérieurs',
            'description' => 'Le report des décaissements d\'appuis budgétaires créerait un besoin de trésorerie en cours d\'année.',
            'facteurs' => 'Conditions de décaissement non remplies, calendrier des revues.',
            'canaux' => 'Trésorerie, report de dépenses.',
            'structure' => 'BUR-RB-INST', 'horizon' => 1, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-03-22', 'etat' => 'VALIDE',
            'evaluations' => [['2026-08-05', 40, ['TRESORERIE' => 3500], 'VALIDEE', [20, 1400], 'INITIALE']],
            'mesures' => [],
        ],
        [
            'famille' => 'R7', 'categorie' => 'R7_INONDATIONS',
            'intitule' => 'Inondations urbaines à Kinshasa',
            'description' => 'Des pluies diluviennes provoquant des inondations exigeraient des dépenses de reconstruction.',
            'facteurs' => 'Pluies intenses, urbanisation non maîtrisée, drainage insuffisant.',
            'canaux' => 'Dépenses de reconstruction et d\'assistance.',
            'structure' => 'BUR-RB-MODEL', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'EXOGENE', 'mode' => 'DIRECT', 'caractere' => 'CONTINGENT', 'identifie_le' => '2026-11-18', 'etat' => 'SOUMIS',
            'evaluations' => [], 'mesures' => [],
        ],
        [
            'famille' => 'R7', 'categorie' => 'R7_SECHERESSES',
            'intitule' => 'Sécheresse et baisse de la production agricole',
            'description' => 'Une sécheresse prolongée réduirait la production agricole et augmenterait les importations alimentaires.',
            'facteurs' => 'Déficit pluviométrique.',
            'canaux' => 'Subventions alimentaires, recettes douanières.',
            'structure' => 'BUR-RB-MODEL', 'horizon' => 3, 'tendance' => 'STABLE',
            'origine' => 'EXOGENE', 'mode' => 'INDIRECT', 'caractere' => null, 'identifie_le' => '2026-10-30', 'etat' => 'A_CORRIGER',
            'evaluations' => [], 'mesures' => [],
        ],
        [
            'famille' => 'R6', 'categorie' => 'R6_POLITIQUE_FISCALE',
            'intitule' => 'Moins-values de recettes liées aux exonérations',
            'description' => 'La multiplication des exonérations accordées hors loi de finances réduirait les recettes attendues.',
            'facteurs' => 'Régimes dérogatoires, conventions d\'investissement.',
            'canaux' => 'Recettes fiscales et douanières.',
            'structure' => 'BUR-RB-INST', 'horizon' => 1, 'tendance' => 'HAUSSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => null, 'identifie_le' => '2026-12-01', 'etat' => 'BROUILLON',
            'evaluations' => [], 'mesures' => [],
        ],
        [
            'famille' => 'R5', 'categorie' => 'R5_EVENEMENTS',
            'intitule' => 'Surcoût de l\'organisation d\'un événement sportif régional',
            'description' => 'Le dépassement du budget d\'organisation d\'un événement sportif (cas fictif) aurait pesé sur les dépenses.',
            'facteurs' => 'Retards de chantier, révision des devis.',
            'canaux' => 'Dépenses d\'investissement et de fonctionnement.',
            'structure' => 'BUR-RB-SPEC', 'horizon' => 1, 'tendance' => 'BAISSE',
            'origine' => 'ENDOGENE', 'mode' => 'DIRECT', 'caractere' => 'EXPLICITE', 'identifie_le' => '2026-01-08', 'etat' => 'CLOTURE',
            'evaluations' => [['2026-02-10', 20, ['DEPENSES' => 500], 'VALIDEE', null, 'INITIALE']],
            'mesures' => [],
        ],
    ];

    /**
     * etat : statut du circuit à atteindre. evaluations : [date, probabilité, impacts
     * [nature => montant], statut final, résiduel [probabilité, montant] ou null, type].
     *
     * @return list<array{
     *     famille: string, categorie: string, intitule: string, description: string,
     *     facteurs: string, canaux: string, structure: string, horizon: int, tendance: string,
     *     origine: string, mode: ?string, caractere: ?string, identifie_le: string, etat: string,
     *     evaluations: list<array{0: string, 1: float, 2: array<string, float>, 3: string, 4: ?array{0: float, 1: float}, 5: string}>,
     *     mesures: list<array{intitule: string, description: string, debut: string, fin: string, cout: ?float, suivis: list<array{0: string, 1: string, 2: ?float, 3: ?float, 4: string}>}>
     * }>
     */
    public static function risques(): array
    {
        return self::RISQUES;
    }
}
