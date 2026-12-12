// Données FICTIVES des tests de la DRB et du tableau de bord (importées par les .spec.ts et l'API simulée des captures).
import type {
  ActionDrb,
  CriteresDrb,
  DocumentDrb,
  Drb,
  ListeDrb,
  StatutDrb,
  TableauDeBordPigrb,
} from '../../api/types-pigrb';
import { synthesePassifsFictive } from '../passifs/passifs.fictifs';

const CLASSES = [
  { code: 'FAIBLE', libelle: 'Faible', nombre: 1, nombre_residuel: 3 },
  { code: 'MODEREE', libelle: 'Modérée', nombre: 8, nombre_residuel: 9 },
  { code: 'ELEVEE', libelle: 'Élevée', nombre: 1, nombre_residuel: 2 },
  { code: 'CRITIQUE', libelle: 'Critique', nombre: 5, nombre_residuel: 1 },
];

export function criteresDrbFictifs(peut = true): CriteresDrb {
  const critere = (
    code: string,
    type: CriteresDrb['criteres'][number]['type'],
    libelle: string,
    actif: boolean,
    parametre: 'classe_code' | 'seuil' | null,
    classe: string | null = null,
  ) => ({
    uuid: `c-${code}`,
    code,
    type,
    type_libelle: libelle,
    explication: `Explication fictive du critère ${libelle.toLowerCase()}.`,
    parametre,
    libelle,
    description: null,
    classe_code: classe,
    seuil: null,
    actif,
    version: 1,
  });
  return {
    criteres: [
      critere(
        'CLASSE_ELEVEE',
        'CLASSE_MINIMALE',
        'Risques de criticité élevée ou critique',
        true,
        'classe_code',
        'ELEVEE',
      ),
      critere(
        'EXCEPTIONNEL',
        'ALERTE_EXCEPTIONNELLE',
        'Risques en alerte exceptionnelle',
        true,
        null,
      ),
      critere(
        'PERTE_ATTENDUE',
        'PERTE_ATTENDUE_MINIMALE',
        'Risques à forte perte attendue',
        false,
        'seuil',
      ),
    ],
    types: {},
    statuts: {
      BROUILLON: 'Brouillon',
      SOUMISE: 'Soumise',
      VALIDEE: 'Validée',
      REJETEE: 'Rejetée',
      DIFFUSEE: 'Diffusée',
    },
    peut_regler: peut,
    peut_preparer: peut,
    peut_valider: peut,
  };
}

export function documentDrbFictif(): DocumentDrb {
  return {
    reference: 'DRB-2027-01',
    exercice: 2027,
    intitule: 'Déclaration fictive 2027',
    synthese: 'Synthèse fictive de la déclaration.',
    numero_production: 1,
    produite_le: '2026-12-10T09:00:00Z',
    produite_par: 'Analyste FICTIF',
    unite_montant: 'MDS_CDF',
    methode: { code: 'PROVISOIRE_2026', libelle: 'Valeurs provisoires', statut: 'PROVISOIRE' },
    criteres: [
      {
        code: 'CLASSE_ELEVEE',
        type: 'CLASSE_MINIMALE',
        libelle: 'Risques de criticité élevée ou critique',
        classe_code: 'ELEVEE',
        seuil: null,
      },
    ],
    indicateurs: { risques_retenus: 2, proposes: 2, ajoutes: 1, non_evalues: 0 },
    par_classe: CLASSES.map((c) => ({
      code: c.code,
      libelle: c.libelle,
      nombre: c.code === 'CRITIQUE' ? 1 : c.code === 'MODEREE' ? 1 : 0,
    })),
    par_famille: [{ code: 'R1', libelle: 'Risques macroéconomiques', nombre: 2 }],
    pertes_par_periode: [
      {
        periode: '2026',
        risques: 2,
        perte_attendue: 1250.5,
        perte_attendue_residuelle: 600,
        non_calculables: 0,
      },
    ],
    risques: [
      {
        rang: 1,
        reference: 'RB-2026-0001',
        intitule: 'Baisse fictive des cours du cuivre',
        famille: { code: 'R1', libelle: 'Risques macroéconomiques' },
        categorie: 'Matières premières',
        structure: 'Bureau risques macro-économiques',
        description: 'Description fictive du risque.',
        facteurs_declencheurs: 'Facteurs fictifs',
        canaux_transmission: 'Recettes minières (fictif)',
        horizon_temporel: 1,
        tendance: 'HAUSSE',
        origine: 'CRITERE',
        criteres: ['CLASSE_ELEVEE'],
        motif: null,
        evaluation: {
          numero: 2,
          periode: '2026',
          date_evaluation: '2026-11-20',
          probabilite: 60,
          niveau_probabilite: 4,
          niveau_impact: 5,
          score: 20,
          classe: 'CRITIQUE',
          alerte_exceptionnelle: false,
          perte_potentielle: 2000,
          perte_attendue: 1200,
          classe_residuelle: 'ELEVEE',
          perte_attendue_residuelle: 580,
        },
        mesures: [
          {
            reference: 'RB-2026-0001-M01',
            intitule: 'Réserve fictive',
            statut: 'EN_COURS',
            avancement: 40,
            date_fin_prevue: '2027-06-30',
          },
        ],
        passifs: [],
      },
      {
        rang: 2,
        reference: 'RB-2026-0009',
        intitule: 'Refinancement fictif des titres publics',
        famille: { code: 'R1', libelle: 'Risques macroéconomiques' },
        categorie: 'Dette',
        structure: 'Bureau risques budgétaires spécifiques',
        description: 'Description fictive.',
        facteurs_declencheurs: null,
        canaux_transmission: null,
        horizon_temporel: 3,
        tendance: 'STABLE',
        origine: 'AJOUT',
        criteres: [],
        motif: 'Suivi par le cabinet (fictif).',
        evaluation: {
          numero: 1,
          periode: '2026',
          date_evaluation: '2026-11-21',
          probabilite: 30,
          niveau_probabilite: 2,
          niveau_impact: 3,
          score: 6,
          classe: 'MODEREE',
          alerte_exceptionnelle: false,
          perte_potentielle: 170,
          perte_attendue: 50.5,
          classe_residuelle: 'FAIBLE',
          perte_attendue_residuelle: 20,
        },
        mesures: [],
        passifs: [],
      },
    ],
    ecartes: [
      {
        reference: 'RB-2026-0004',
        intitule: 'Risque fictif écarté',
        criteres: ['CLASSE_ELEVEE'],
        motif: 'Couvert ailleurs (fictif).',
      },
    ],
    passifs: synthesePassifsFictive(),
  };
}

export function drbFictive(
  statut: StatutDrb = 'BROUILLON',
  actions: ActionDrb[] = ['modifier', 'produire', 'soumettre', 'supprimer'],
): Drb {
  return {
    uuid: 'd1',
    reference: 'DRB-2027-01',
    exercice: 2027,
    intitule: 'Déclaration fictive 2027',
    statut,
    numero_production: 1,
    a_produire: false,
    risques_retenus: 2,
    produite_le: '2026-12-10T09:00:00Z',
    diffusee_le: null,
    auteur: 'Analyste FICTIF',
    cree_le: '2026-12-09T09:00:00Z',
    synthese: 'Synthèse fictive de la déclaration.',
    motif: null,
    producteur: 'Analyste FICTIF',
    soumise_le: null,
    decidee_le: null,
    decideur: null,
    diffuseur: null,
    selection: [
      {
        fiche: {
          uuid: 'f1',
          reference: 'RB-2026-0001',
          intitule: 'Baisse fictive des cours du cuivre',
          famille: 'Risques macroéconomiques',
        },
        classe: 'CRITIQUE',
        score: 20,
        perte_attendue: 1200,
        evalue: true,
        criteres: ['CLASSE_ELEVEE'],
        propose: true,
        retenu: true,
        motif: null,
      },
      {
        fiche: {
          uuid: 'f4',
          reference: 'RB-2026-0004',
          intitule: 'Risque fictif écarté',
          famille: 'Risques macroéconomiques',
        },
        classe: 'ELEVEE',
        score: 12,
        perte_attendue: 300,
        evalue: true,
        criteres: ['CLASSE_ELEVEE'],
        propose: true,
        retenu: false,
        motif: 'Couvert ailleurs (fictif).',
      },
      {
        fiche: {
          uuid: 'f9',
          reference: 'RB-2026-0009',
          intitule: 'Refinancement fictif des titres publics',
          famille: 'Risques macroéconomiques',
        },
        classe: 'MODEREE',
        score: 6,
        perte_attendue: 50.5,
        evalue: true,
        criteres: [],
        propose: false,
        retenu: true,
        motif: 'Suivi par le cabinet (fictif).',
      },
      {
        fiche: {
          uuid: 'f7',
          reference: 'RB-2026-0007',
          intitule: 'Risque fictif non évalué',
          famille: 'Risques budgétaires spécifiques',
        },
        classe: null,
        score: null,
        perte_attendue: null,
        evalue: false,
        criteres: [],
        propose: false,
        retenu: false,
        motif: null,
      },
    ],
    contenu: documentDrbFictif(),
    historique: [
      {
        action: 'produire',
        statut_avant: 'BROUILLON',
        statut_apres: 'BROUILLON',
        commentaire: 'Production 1 : 2 risque(s) retenu(s).',
        acteur: 'Analyste FICTIF',
        horodatage: '2026-12-10T09:00:00Z',
      },
      {
        action: 'creer',
        statut_avant: null,
        statut_apres: 'BROUILLON',
        commentaire: null,
        acteur: 'Analyste FICTIF',
        horodatage: '2026-12-09T09:00:00Z',
      },
    ],
    actions,
    version: 4,
  };
}

export function listeDrbFictive(peut = true): ListeDrb {
  const d = drbFictive('VALIDEE');
  return {
    donnees: [
      {
        uuid: d.uuid,
        reference: d.reference,
        exercice: d.exercice,
        intitule: d.intitule,
        statut: d.statut,
        numero_production: d.numero_production,
        a_produire: false,
        risques_retenus: 2,
        produite_le: d.produite_le,
        diffusee_le: null,
        auteur: d.auteur,
        cree_le: d.cree_le,
      },
    ],
    meta: { page: 1, par_page: 25, total: 1 },
    peut_preparer: peut,
  };
}

export function tableauDeBordFictif(): TableauDeBordPigrb {
  const premier = {
    rang: 1,
    fiche: {
      uuid: 'f1',
      reference: 'RB-2026-0001',
      intitule: 'Baisse fictive des cours du cuivre',
    },
    famille: { code: 'R1', libelle: 'Risques macroéconomiques' },
    structure: { code: 'BUR-RB-MACRO', libelle: 'Bureau risques macro-économiques' },
    tendance: 'HAUSSE' as const,
    evaluation: { uuid: 'e1', numero: 2, periode: '2026', date_evaluation: '2026-11-20' },
    probabilite: 60,
    niveau_probabilite: 4,
    niveau_impact: 5,
    score: 20,
    classe: 'CRITIQUE',
    alerte_exceptionnelle: false,
    perte_attendue: 1200,
    score_residuel: 12,
    classe_residuelle: 'ELEVEE',
    variation_criticite: -40,
  };
  return {
    genere_le: '2026-12-12T08:00:00Z',
    unite_montant: 'MDS_CDF',
    risques: {
      indicateurs: {
        risques: 16,
        evalues: 15,
        non_evalues: 1,
        classe_haute: 5,
        alertes_exceptionnelles: 1,
        score_moyen: 11.4,
        unite_montant: 'MDS_CDF',
      },
      methode: {
        uuid: '00000000-0000-4000-8000-0000000000e1',
        code: 'PROVISOIRE_2026',
        libelle: 'Valeurs provisoires',
        statut: 'PROVISOIRE',
        date_effet: '2026-01-01',
      },
      par_classe: CLASSES,
      par_famille: [],
      premiers: [premier],
    },
    financier: {
      pertes_par_periode: [
        { periode: '2026', risques: 15, perte_attendue: 4820.4, perte_attendue_residuelle: 2210 },
      ],
      passifs: synthesePassifsFictive(),
    },
    mesures: {
      total: 5,
      par_statut: [
        { statut: 'PLANIFIEE', nombre: 1 },
        { statut: 'EN_COURS', nombre: 2 },
        { statut: 'REALISEE', nombre: 1 },
        { statut: 'SUSPENDUE', nombre: 1 },
        { statut: 'ABANDONNEE', nombre: 0 },
      ],
      en_retard: 1,
      avancement_moyen: { valeur: 36.7, statut: 'CALCULE', raison: null, formule: 'moyenne' },
      taux_execution: {
        valeur: null,
        statut: 'NON_CALCULABLE',
        raison: 'Coût estimé non renseigné.',
        formule: 'coût exécuté / coût estimé × 100',
      },
    },
    circuit: {
      fiches: [
        { statut: 'BROUILLON', nombre: 1 },
        { statut: 'SOUMIS', nombre: 1 },
        { statut: 'A_CORRIGER', nombre: 1 },
        { statut: 'VALIDE_TECHNIQUE', nombre: 1 },
        { statut: 'VALIDE', nombre: 15 },
        { statut: 'CLOTURE', nombre: 1 },
      ],
      evaluations_soumises: 1,
      evaluations_a_corriger: 0,
      jeux_soumis: 1,
      simulations_soumises: 0,
      drb_soumises: 0,
      drb_validees_non_diffusees: 1,
    },
    alertes: {
      ouvertes: 9,
      par_niveau: [
        { niveau: 'INFORMATION', nombre: 2 },
        { niveau: 'ATTENTION', nombre: 4 },
        { niveau: 'CRITIQUE', nombre: 3 },
      ],
    },
  };
}

/** Méthode en vigueur réduite à ce que lisent les écrans de la DRB (classes ordonnées). */
export function methodesFictives() {
  return [
    {
      en_vigueur: true,
      regles: {
        classes: CLASSES.map(({ code, libelle }) => ({ code, libelle })),
      },
    },
  ];
}
