// Données FICTIVES des tests des données économiques (importées par les seuls fichiers .spec.ts).
import type {
  CatalogueDonnees,
  CelluleDonnees,
  IndicateursDonnees,
  JeuDonnees,
  ListeJeux,
  TableauDonnees,
  VariableEconomique,
} from '../../api/types-pigrb';

const PIB: VariableEconomique = {
  code: 'PIB_NOMINAL',
  libelle: 'PIB nominal',
  unite: 'MDS_CDF',
  unite_libelle: 'Mds CDF',
  domaine: 'SECTEUR_REEL',
  domaine_libelle: 'Secteur réel',
  description: null,
};
const DETTE: VariableEconomique = {
  ...PIB,
  code: 'DETTE_PUBLIQUE',
  libelle: 'Encours de la dette publique',
  domaine: 'FINANCES_PUBLIQUES',
  domaine_libelle: 'Finances publiques',
};

export function catalogueFictif(peut = true): CatalogueDonnees {
  return {
    variables: [PIB, DETTE],
    sources: [
      { code: 'MIN_BUDGET', libelle: 'Ministère du Budget', type: 'INTERNE', url: null },
      { code: 'FMI', libelle: 'Fonds monétaire international', type: 'INTERNATIONALE', url: null },
    ],
    natures: { REALISATION: 'Réalisation', ESTIMATION: 'Estimation', PREVISION: 'Prévision' },
    peut_saisir: peut,
    peut_valider: peut,
  };
}

export function tableauFictif(peutArbitrer = true): TableauDonnees {
  return {
    periodes: ['2024', '2025'],
    lignes: [
      {
        variable: PIB,
        cellules: [
          {
            periode: '2024',
            statut: 'UNIQUE',
            valeur: 168000,
            nature: 'REALISATION',
            source: 'MIN_BUDGET',
            nombre_sources: 2,
          },
          {
            periode: '2025',
            statut: 'A_ARBITRER',
            valeur: null,
            nature: null,
            source: null,
            nombre_sources: 2,
          },
        ],
      },
      {
        variable: DETTE,
        cellules: [
          {
            periode: '2024',
            statut: 'AUCUNE',
            valeur: null,
            nature: null,
            source: null,
            nombre_sources: 0,
          },
          {
            periode: '2025',
            statut: 'ARBITREE',
            valeur: 38500,
            nature: 'ESTIMATION',
            source: 'MIN_BUDGET',
            nombre_sources: 2,
          },
        ],
      },
    ],
    a_arbitrer: 1,
    peut_arbitrer: peutArbitrer,
  };
}

const candidate = (uuid: string, source: string, valeur: number) => ({
  uuid,
  variable_code: 'PIB_NOMINAL',
  periode: '2025',
  valeur,
  unite: 'MDS_CDF',
  nature: 'ESTIMATION' as const,
  commentaire: null,
  jeu: { uuid: 'j-' + uuid, reference: 'JD-2026-000' + uuid.slice(-1), libelle: 'Jeu fictif' },
  source: {
    code: source,
    libelle: source === 'FMI' ? 'Fonds monétaire international' : 'Ministère du Budget',
  },
});

export function celluleFictive(peutArbitrer = true): CelluleDonnees {
  return {
    variable: PIB,
    periode: '2025',
    statut: 'A_ARBITRER',
    retenue: null,
    candidates: [candidate('o1', 'MIN_BUDGET', 178000), candidate('o2', 'FMI', 181000)],
    arbitrage: null,
    peut_arbitrer: peutArbitrer,
  };
}

export function celluleArbitree(): CelluleDonnees {
  const c = celluleFictive();
  return {
    ...c,
    statut: 'ARBITREE',
    retenue: c.candidates[1],
    arbitrage: {
      justification: 'Série la plus récente (fictif).',
      par: 'Superviseur FICTIF',
      le: '2026-12-11T10:00:00Z',
    },
  };
}

export function indicateursFictifs(): IndicateursDonnees {
  const f = 'formule fictive';
  return {
    indicateurs: [
      { code: 'croissance_reelle', libelle: 'Croissance du PIB réel', unite: '%', formule: f },
      { code: 'dette_pib', libelle: 'Dette publique', unite: '% du PIB', formule: f },
    ],
    annees: [
      {
        periode: '2024',
        valeurs: {
          croissance_reelle: { valeur: 6.3, statut: 'CALCULE', raison: null, formule: f },
          dette_pib: { valeur: 21.43, statut: 'CALCULE', raison: null, formule: f },
        },
      },
      {
        periode: '2025',
        valeurs: {
          croissance_reelle: { valeur: 5.69, statut: 'CALCULE', raison: null, formule: f },
          dette_pib: {
            valeur: null,
            statut: 'NON_CALCULABLE',
            raison: 'PIB nominal 2025 : sources divergentes, à arbitrer.',
            formule: f,
          },
        },
      },
    ],
  };
}

export function jeuFictif(
  statut: JeuDonnees['statut'] = 'BROUILLON',
  actions: JeuDonnees['actions'] = ['modifier', 'importer', 'supprimer', 'soumettre'],
): JeuDonnees {
  return {
    uuid: 'j1',
    reference: 'JD-2026-0001',
    libelle: 'Cadrage macroéconomique fictif',
    source: { code: 'MIN_BUDGET', libelle: 'Ministère du Budget' },
    date_publication: '2026-10-15',
    mode: 'IMPORT',
    statut,
    nombre_observations: 2,
    auteur: 'Saisie FICTIF',
    cree_le: '2026-12-11T09:00:00Z',
    description: 'Valeurs inventées.',
    import: {
      nom_fichier: 'cadrage.csv',
      lignes_lues: 3,
      lignes_acceptees: 2,
      lignes_rejetees: 1,
      erreurs: [{ ligne: 4, message: 'Variable inconnue du catalogue : « TAUX_INCONNU ».' }],
    },
    soumis_le: null,
    decide_par: null,
    decide_le: null,
    motif: null,
    observations: [
      {
        uuid: 'o1',
        variable_code: 'PIB_NOMINAL',
        periode: '2025',
        valeur: 178000,
        unite: 'MDS_CDF',
        nature: 'ESTIMATION',
        commentaire: null,
      },
      {
        uuid: 'o2',
        variable_code: 'DETTE_PUBLIQUE',
        periode: '2025',
        valeur: 38500,
        unite: 'MDS_CDF',
        nature: 'REALISATION',
        commentaire: 'Encours fictif',
      },
    ],
    historique: [
      {
        action: 'creer',
        statut_avant: null,
        statut_apres: 'BROUILLON',
        commentaire: null,
        acteur: 'Saisie FICTIF',
        horodatage: '2026-12-11T09:00:00Z',
      },
    ],
    actions,
    version: 3,
  };
}

export function listeJeuxFictive(peutSaisir = true): ListeJeux {
  const {
    uuid,
    reference,
    libelle,
    source,
    date_publication,
    mode,
    statut,
    nombre_observations,
    auteur,
    cree_le,
  } = jeuFictif('VALIDE');
  return {
    donnees: [
      {
        uuid,
        reference,
        libelle,
        source,
        date_publication,
        mode,
        statut,
        nombre_observations,
        auteur,
        cree_le,
      },
    ],
    meta: { page: 1, par_page: 25, total: 1 },
    peut_saisir: peutSaisir,
  };
}
