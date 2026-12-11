// Données FICTIVES communes aux tests des évaluations et de la cartographie (fichiers .spec.ts seulement).
import type {
  Cartographie,
  ClasseCriticite,
  Evaluation,
  ResultatCalcul,
} from '../../api/types-pigrb';
import type { Apercu, EvaluationVersionnee } from './evaluation.service';

export const CLASSES: ClasseCriticite[] = [
  { code: 'FAIBLE', libelle: 'Faible', min: 1, max: 4 },
  { code: 'MODEREE', libelle: 'Modérée', min: 5, max: 9 },
  { code: 'ELEVEE', libelle: 'Élevée', min: 10, max: 14 },
  { code: 'CRITIQUE', libelle: 'Critique', min: 15, max: 25 },
];

const METHODE = {
  uuid: 'm1',
  code: 'PROVISOIRE_2026',
  libelle: 'Valeurs provisoires (fictif)',
  statut: 'PROVISOIRE' as const,
  date_effet: '2026-01-01',
};

const r = (valeur: number | string | null, raison: string | null = null): ResultatCalcul => ({
  valeur,
  statut: raison ? 'NON_CALCULABLE' : 'CALCULE',
  raison,
  formule: 'formule fictive',
});

export function apercuFictif(): Apercu {
  return {
    methode: 'PROVISOIRE_2026',
    unite_montant: 'MDS_CDF',
    impacts: [{ impact_pib: r(1.2), niveau: r(4) }],
    brut: {
      niveau_probabilite: r(3),
      impact_retenu: 0,
      niveau_impact: r(4),
      score: r(12),
      classe: r('ELEVEE'),
      alerte_exceptionnelle: false,
      perte_potentielle: r(1200),
      perte_attendue: r(540),
    },
    residuel: {
      niveau_probabilite: r(null, 'Probabilité non renseignée.'),
      impact_pib: r(null, 'Montant résiduel non renseigné.'),
      niveau_impact: r(null, 'Impact non calculable.'),
      score: r(null, 'Niveau de probabilité non calculable.'),
      classe: r(null, 'Score de criticité non calculable.'),
      perte_attendue: r(null, 'Montant résiduel non renseigné.'),
      variation: r(null, 'Criticité résiduelle non calculable.'),
    },
    methode_detail: { ...METHODE, classes: CLASSES },
  };
}

export function evaluationFictive(
  statut: Evaluation['statut'],
  actions: Evaluation['actions'],
  estAuteur = true,
): EvaluationVersionnee {
  const a = apercuFictif();
  return {
    version: '"3"',
    evaluation: {
      uuid: 'e2',
      numero: 2,
      type: 'ANNUELLE',
      periode: '2026',
      date_evaluation: '2026-11-20',
      statut,
      probabilite: 45,
      niveau_probabilite: 3,
      niveau_impact: 4,
      score: 12,
      classe: 'ELEVEE',
      alerte_exceptionnelle: false,
      perte_attendue: 540,
      score_residuel: null,
      classe_residuelle: null,
      variation_criticite: null,
      unite_montant: 'MDS_CDF',
      auteur: 'FICTIF Analyste',
      validee_le: null,
      fiche: { uuid: 'f1', reference: 'RB-2026-0007', intitule: 'Baisse des cours du cuivre' },
      evenement_declencheur: null,
      commentaire: 'Contexte fictif de l’évaluation.',
      evenement_attendu: 'Baisse durable des cours (fictive).',
      periode_historique: '2015-2025',
      methode_estimation: 'Avis d’experts (fictif)',
      source_probabilite: null,
      niveau_confiance: 'MOYEN',
      justification: 'Justification fictive.',
      perte_potentielle: 1200,
      justification_perte: 'Perte estimée sur un an (fictif).',
      limites_calcul: null,
      commentaire_residuel: null,
      probabilite_residuelle: null,
      justification_probabilite_residuelle: null,
      montant_residuel: null,
      justification_impact_residuel: null,
      impact_pib_residuel: null,
      niveau_probabilite_residuel: null,
      niveau_impact_residuel: null,
      perte_attendue_residuelle: null,
      impacts: [
        {
          nature: 'RECETTES',
          sens: 'DEFAVORABLE',
          montant: 1200,
          pib: 100000,
          periode_pib: '2026',
          secteur: 'Mines',
          variable: null,
          delai: null,
          transmission: null,
          hypotheses: null,
          impact_pib: 1.2,
          niveau: 4,
        },
      ],
      mesures: [
        {
          intitule: 'Fonds de stabilisation (fictif)',
          objectif: null,
          description: 'Réserve constituée en cas de baisse des cours.',
          responsable: null,
          institution: 'Trésor (fictif)',
          cout_estime: 150,
          cout_reel: null,
          statut: 'EN_COURS',
          date_debut: '2026-01-01',
          date_fin_prevue: '2026-12-31',
          resultat: null,
          indicateur: null,
        },
      ],
      sources: [
        {
          uuid: 's1',
          type: 'EN_LIGNE',
          institution: 'Banque centrale (fictive)',
          url: 'https://exemple.test',
          nom_fichier: null,
        },
      ],
      calculs: {
        methode: a.methode,
        unite_montant: 'MDS_CDF',
        impacts: a.impacts,
        brut: a.brut,
        residuel: a.residuel,
      },
      methode: { ...METHODE, classes: CLASSES },
      validateur: null,
      comparaison: {
        uuid: 'e1',
        numero: 1,
        periode: '2025',
        date_evaluation: '2025-11-14',
        probabilite: 30,
        niveau_probabilite: 3,
        niveau_impact: 3,
        score: 9,
        classe: 'MODEREE',
        perte_attendue: 300,
        score_residuel: null,
        ecarts: {
          probabilite: 15,
          niveau_probabilite: 0,
          niveau_impact: 1,
          score: 3,
          perte_attendue: 240,
        },
      },
      est_auteur: estAuteur,
      actions,
      version: 3,
    },
  };
}

export function carteFictive(): Cartographie {
  const ligne = (n: number, p: number, i: number, classe: string, famille: string) => ({
    rang: n,
    fiche: { uuid: 'f' + n, reference: `RB-2026-000${n}`, intitule: `Risque fictif ${n}` },
    famille: { code: famille, libelle: 'Famille fictive' },
    structure: { code: 'BUR-RB-MACRO', libelle: 'Bureau' },
    tendance: 'HAUSSE' as const,
    evaluation: { uuid: 'e' + n, numero: 1, periode: '2026', date_evaluation: '2026-11-20' },
    probabilite: 50,
    niveau_probabilite: p,
    niveau_impact: i,
    score: p * i,
    classe,
    alerte_exceptionnelle: false,
    perte_attendue: 100 * n,
    score_residuel: null,
    classe_residuelle: null,
    variation_criticite: null,
  });
  const risques = [ligne(1, 5, 4, 'CRITIQUE', 'R1'), ligne(2, 3, 4, 'ELEVEE', 'R2')];
  const matrice = [];
  for (let p = 5; p >= 1; p--) {
    for (let i = 1; i <= 5; i++) {
      const s = p * i;
      matrice.push({
        probabilite: p,
        impact: i,
        score: s,
        classe: CLASSES.find((c) => s >= c.min && s <= c.max)!.code,
        nombre: risques.filter((x) => x.niveau_probabilite === p && x.niveau_impact === i).length,
        nombre_residuel: p === 2 && i === 2 ? 2 : 0,
      });
    }
  }
  return {
    methode: METHODE,
    classes: CLASSES,
    periodes: ['2026'],
    indicateurs: {
      risques: 3,
      evalues: 2,
      non_evalues: 1,
      classe_haute: 1,
      alertes_exceptionnelles: 0,
      score_moyen: 16,
      unite_montant: 'MDS_CDF',
    },
    par_classe: CLASSES.map((c) => ({
      code: c.code,
      libelle: c.libelle,
      nombre: risques.filter((x) => x.classe === c.code).length,
      nombre_residuel: 0,
    })),
    par_famille: [
      {
        code: 'R1',
        libelle: 'Macro',
        risques: 1,
        evalues: 1,
        non_evalues: 0,
        par_classe: CLASSES.map((c) => ({ code: c.code, nombre: c.code === 'CRITIQUE' ? 1 : 0 })),
      },
      {
        code: 'R2',
        libelle: 'Dette',
        risques: 1,
        evalues: 1,
        non_evalues: 0,
        par_classe: CLASSES.map((c) => ({ code: c.code, nombre: c.code === 'ELEVEE' ? 1 : 0 })),
      },
      {
        code: 'R4',
        libelle: 'Banques',
        risques: 1,
        evalues: 0,
        non_evalues: 1,
        par_classe: CLASSES.map((c) => ({ code: c.code, nombre: 0 })),
      },
    ],
    pertes_par_periode: [
      { periode: '2026', risques: 2, perte_attendue: 300, perte_attendue_residuelle: null },
    ],
    matrice,
    risques,
    non_evalues: [
      {
        uuid: 'f3',
        reference: 'RB-2026-0003',
        intitule: 'Risque fictif non évalué',
        famille: { code: 'R4', libelle: 'Banques' },
      },
    ],
  };
}
