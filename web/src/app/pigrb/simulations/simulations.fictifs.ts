// Données FICTIVES des tests des simulations (importées par les .spec.ts et l'API simulée des captures).
import type {
  CatalogueSimulations,
  ListeModeles,
  ListeSimulations,
  ModeleSimulation,
  ResultatCalcul,
  Simulation,
  VariableEconomique,
  VersionSimulation,
} from '../../api/types-pigrb';

const VARIABLE: VariableEconomique = {
  code: 'COURS_CUIVRE',
  libelle: 'Cours du cuivre',
  unite: 'USD_TONNE',
  unite_libelle: 'USD/t',
  domaine: 'EXTERIEUR',
  domaine_libelle: 'Secteur extérieur',
  description: null,
};
const RECETTES: VariableEconomique = {
  ...VARIABLE,
  code: 'RECETTES_TOTALES',
  libelle: 'Recettes totales',
  unite: 'MDS_CDF',
  unite_libelle: 'Mds CDF',
  domaine: 'FINANCES_PUBLIQUES',
  domaine_libelle: 'Finances publiques',
};

const MODELE_RESUME = {
  uuid: 'm1',
  code: 'FICTIF',
  libelle: 'Modèle fictif',
  description: 'Coefficients inventés pour les tests.',
  agregation: 'ADDITIF' as const,
  statut: 'ACTIF' as const,
  nombre_coefficients: 1,
  modifie_le: '2026-12-01T09:00:00Z',
};

export function catalogueSimulationsFictif(peut = true): CatalogueSimulations {
  return {
    modeles: [MODELE_RESUME],
    variables: [VARIABLE, RECETTES],
    types: { SCENARIO: 'Scénario', TEST_RESISTANCE: 'Test de résistance' },
    types_coefficient: {
      ELASTICITE: { libelle: 'Élasticité', formule: 'ΔC = C0 × k × ΔS / S0' },
      SENSIBILITE: { libelle: 'Sensibilité', formule: 'ΔC = k × (ΔS / S0 × 100)' },
      MULTIPLICATEUR: { libelle: 'Multiplicateur', formule: 'ΔC = k × ΔS (même unité)' },
      DIRECT: { libelle: 'Coefficient direct', formule: 'ΔC = k × ΔS' },
    },
    modes: { ABSOLU: 'Absolu', RELATIF: 'Relatif (en %)' },
    profils: { PONCTUEL: 'Ponctuel', PERMANENT: 'Permanent', PROGRESSIF: 'Progressif' },
    agregations: { ADDITIF: 'Effets additionnés', MULTIPLICATIF: 'Effets combinés en produit' },
    peut_executer: peut,
    peut_valider: peut,
    peut_gerer_modeles: peut,
  };
}

export function modeleFictif(): ModeleSimulation {
  return {
    ...MODELE_RESUME,
    auteur: 'ADMIN Fictif',
    modifie_par: null,
    coefficients: [
      {
        uuid: 'c1',
        variable_source: 'COURS_CUIVRE',
        variable_cible: 'RECETTES_TOTALES',
        type: 'ELASTICITE',
        valeur: 0.3,
        retard: 0,
        justification: 'Valeur fictive',
        origine: null,
        statut: 'PROVISOIRE',
      },
    ],
    version: 1,
  };
}

export function listeModelesFictive(peut = true): ListeModeles {
  return { donnees: [MODELE_RESUME], peut_gerer: peut };
}

function calcul(valeur: number | null, raison: string | null = null): ResultatCalcul {
  return valeur === null
    ? { valeur: null, statut: 'NON_CALCULABLE', raison, formule: 'Recettes / PIB × 100' }
    : { valeur, statut: 'CALCULE', raison: null, formule: 'Recettes / PIB × 100' };
}

export function versionFictive(numero = 1): VersionSimulation {
  return {
    numero,
    executee_le: '2026-12-10T08:00:00Z',
    executee_par: 'ANALYSTE Fictif',
    non_calculables: 2,
    parametres: {
      annees: [2027, 2028],
      modele: { code: 'FICTIF', libelle: 'Modèle fictif', agregation: 'ADDITIF', version: 1 },
      coefficients: [
        {
          variable_source: 'COURS_CUIVRE',
          variable_cible: 'RECETTES_TOTALES',
          type: 'ELASTICITE',
          valeur: 0.3,
          retard: 0,
          statut: 'PROVISOIRE',
          justification: 'Valeur fictive',
          origine: null,
        },
      ],
      chocs: [
        {
          variable: 'COURS_CUIVRE',
          mode: 'RELATIF',
          valeur: -20,
          profil: 'PONCTUEL',
          annee_debut: 2027,
          annee_fin: null,
          commentaire: null,
        },
      ],
      hypotheses: [],
      references: [
        { variable: 'COURS_CUIVRE', annee: 2027, valeur: 9000, origine: 'HYPOTHESE', detail: null },
        {
          variable: 'COURS_CUIVRE',
          annee: 2028,
          valeur: null,
          origine: 'ABSENTE',
          detail: 'Aucune donnée',
        },
      ],
    },
    variables: [
      {
        variable: VARIABLE,
        annees: [
          {
            annee: 2027,
            reference: 9000,
            simulee: 7200,
            ecart: -1800,
            ecart_pourcent: -20,
            statut: 'CALCULE',
            raison: null,
            contributions: [],
          },
          {
            annee: 2028,
            reference: null,
            simulee: null,
            ecart: null,
            ecart_pourcent: null,
            statut: 'NON_CALCULABLE',
            raison: 'Cours du cuivre 2028 : aucune donnée validée ni hypothèse.',
            contributions: [],
          },
        ],
      },
      {
        variable: RECETTES,
        annees: [
          {
            annee: 2027,
            reference: 20000,
            simulee: 18800,
            ecart: -1200,
            ecart_pourcent: -6,
            statut: 'CALCULE',
            raison: null,
            contributions: [
              { source: 'COURS_CUIVRE', type: 'ELASTICITE', retard: 0, effet: -1200 },
            ],
          },
          {
            annee: 2028,
            reference: null,
            simulee: null,
            ecart: null,
            ecart_pourcent: null,
            statut: 'NON_CALCULABLE',
            raison: 'Recettes totales 2028 : aucune donnée validée ni hypothèse.',
            contributions: [],
          },
        ],
      },
    ],
    indicateurs: [
      {
        code: 'recettes_pib',
        libelle: 'Recettes en % du PIB',
        unite: '%',
        formule: 'Recettes / PIB × 100',
        annees: [
          { annee: 2027, reference: calcul(10), simulee: calcul(9.4), ecart_points: -0.6 },
          {
            annee: 2028,
            reference: calcul(null, 'PIB absent'),
            simulee: calcul(null, 'PIB absent'),
            ecart_points: null,
          },
        ],
      },
    ],
  };
}

export function simulationFictive(
  statut: Simulation['statut'] = 'BROUILLON',
  actions: Simulation['actions'] = ['modifier', 'executer', 'supprimer', 'soumettre'],
  avecResultats = true,
): Simulation {
  return {
    uuid: 's1',
    reference: 'SIM-2026-0001',
    intitule: 'Baisse fictive du cours du cuivre',
    type: 'TEST_RESISTANCE',
    modele: { code: 'FICTIF', libelle: 'Modèle fictif' },
    annee_debut: 2027,
    annee_fin: 2028,
    statut,
    a_executer: !avecResultats,
    derniere_execution: avecResultats ? '2026-12-10T08:00:00Z' : null,
    nombre_versions: avecResultats ? 1 : 0,
    auteur: 'ANALYSTE Fictif',
    cree_le: '2026-12-09T08:00:00Z',
    description: null,
    chocs: [
      {
        uuid: 'ch1',
        variable: 'COURS_CUIVRE',
        mode: 'RELATIF',
        valeur: -20,
        profil: 'PONCTUEL',
        annee_debut: 2027,
        annee_fin: null,
        commentaire: null,
      },
    ],
    hypotheses: [],
    risques: [{ uuid: 'f1', reference: 'RB-2026-0001', intitule: 'Baisse des cours (fictif)' }],
    soumise_le: null,
    decide_par: null,
    decide_le: null,
    motif: null,
    version_validee: null,
    versions: avecResultats
      ? [
          {
            numero: 1,
            executee_le: '2026-12-10T08:00:00Z',
            executee_par: 'ANALYSTE Fictif',
            non_calculables: 2,
          },
        ]
      : [],
    resultats: avecResultats ? versionFictive() : null,
    historique: [
      {
        action: 'creer',
        statut_avant: null,
        statut_apres: 'BROUILLON',
        commentaire: null,
        acteur: 'ANALYSTE Fictif',
        horodatage: '2026-12-09T08:00:00Z',
      },
    ],
    actions,
    version: 3,
  };
}

export function listeSimulationsFictive(peut = true): ListeSimulations {
  const { uuid, reference, intitule, type, modele, annee_debut, annee_fin, statut, a_executer } =
    simulationFictive();
  return {
    donnees: [
      {
        uuid,
        reference,
        intitule,
        type,
        modele,
        annee_debut,
        annee_fin,
        statut,
        a_executer,
        derniere_execution: '2026-12-10T08:00:00Z',
        nombre_versions: 1,
        auteur: 'ANALYSTE Fictif',
        cree_le: '2026-12-09T08:00:00Z',
      },
    ],
    meta: { page: 1, par_page: 25, total: 1 },
    peut_executer: peut,
  };
}
