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
