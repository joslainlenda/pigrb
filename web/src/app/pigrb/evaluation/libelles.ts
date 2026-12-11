import type {
  ActionEvaluation,
  NatureImpact,
  SensImpact,
  StatutEvaluation,
  StatutMesure,
  TypeEvaluation,
} from '../../api/types-pigrb';

export const LIBELLES_STATUT_EVALUATION: Record<StatutEvaluation, string> = {
  BROUILLON: 'Brouillon',
  SOUMISE: 'Soumise',
  A_CORRIGER: 'À corriger',
  VALIDEE: 'Validée',
};

export const LIBELLES_TYPE_EVALUATION: Record<TypeEvaluation, string> = {
  INITIALE: 'Initiale',
  ANNUELLE: 'Annuelle',
  EVENEMENTIELLE: 'Événementielle',
};

export const LIBELLES_NATURE_IMPACT: Record<NatureImpact, string> = {
  RECETTES: 'Recettes',
  DEPENSES: 'Dépenses',
  SOLDE: 'Solde budgétaire',
  DETTE: 'Dette',
  TRESORERIE: 'Trésorerie',
};

export const LIBELLES_SENS: Record<SensImpact, string> = {
  DEFAVORABLE: 'Défavorable',
  FAVORABLE: 'Favorable',
  MIXTE: 'Mixte',
};

export const LIBELLES_STATUT_MESURE: Record<StatutMesure, string> = {
  PLANIFIEE: 'Planifiée',
  EN_COURS: 'En cours',
  REALISEE: 'Réalisée',
  SUSPENDUE: 'Suspendue',
};

/** Suggestions pour la méthode d'estimation (le champ reste libre). */
export const METHODES_ESTIMATION = [
  'Données historiques',
  'Modèle économétrique',
  "Jugement d'expert",
  'Analyse par scénario',
];

export const LIBELLES_CONFIANCE: Record<string, string> = {
  FAIBLE: 'Faible',
  MOYEN: 'Moyen',
  ELEVE: 'Élevé',
};

/** Niveaux 1 à 5 des échelles de probabilité et d'impact. */
export const LIBELLES_NIVEAU_PROBABILITE: Record<number, string> = {
  1: 'Très faible',
  2: 'Faible',
  3: 'Moyenne',
  4: 'Forte',
  5: 'Très forte',
};

export const LIBELLES_NIVEAU_IMPACT: Record<number, string> = {
  1: 'Négligeable',
  2: 'Mineur',
  3: 'Modéré',
  4: 'Majeur',
  5: 'Extrême',
};

export const ACTIONS_EVALUATION: Record<
  ActionEvaluation,
  { libelle: string; motif: 'obligatoire' | 'facultatif'; aide: string; succes: string }
> = {
  soumettre: {
    libelle: 'Soumettre',
    motif: 'facultatif',
    aide: "L'évaluation part en validation et n'est plus modifiable.",
    succes: 'Évaluation soumise pour validation.',
  },
  demander_correction: {
    libelle: 'Demander une correction',
    motif: 'obligatoire',
    aide: "L'évaluation revient à son auteur avec ce motif.",
    succes: 'Correction demandée à l’auteur.',
  },
  valider: {
    libelle: 'Valider',
    motif: 'facultatif',
    aide: "L'évaluation devient la référence du risque dans la cartographie. Elle ne sera plus modifiable.",
    succes: 'Évaluation validée.',
  },
};

export const LIBELLES_ETAPE_EVALUATION: Record<string, string> = {
  creer: 'Création',
  modifier: 'Modification',
  soumettre: 'Soumission',
  demander_correction: 'Correction demandée',
  valider: 'Validation',
};

export const LIBELLES_CHAMP_EVALUATION: Record<string, string> = {
  type: 'Type',
  periode: 'Période',
  date_evaluation: "Date d'évaluation",
  evenement_declencheur: 'Événement déclencheur',
  probabilite: 'Probabilité (%)',
  methode_estimation: "Méthode d'estimation",
  source_probabilite: 'Source de la probabilité',
  niveau_confiance: 'Niveau de confiance',
  justification: 'Justification',
  probabilite_residuelle: 'Probabilité résiduelle (%)',
  justification_probabilite_residuelle: 'Justification de la probabilité résiduelle',
  montant_residuel: 'Montant résiduel',
  justification_impact_residuel: "Justification de l'impact résiduel",
  commentaire: 'Contexte',
  evenement_attendu: 'Événement attendu',
  periode_historique: 'Période historique',
  justification_perte: 'Justification de la perte',
  limites_calcul: 'Limites du calcul',
  commentaire_residuel: 'Commentaire sur le résiduel',
  impacts: 'Impacts',
  mesures: "Mesures d'atténuation",
  sources: 'Sources',
};

/** Montant en milliards de CDF, à la française. */
const MONTANT = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 });
const POURCENT = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 4 });

export function montant(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? '—' : `${MONTANT.format(valeur)} Mds CDF`;
}

export function pourcent(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? '—' : `${POURCENT.format(valeur)} %`;
}

/** Rang (1 à 4) d'une classe dans l'échelle de couleurs de criticité, quel que soit leur nombre. */
export function rangClasse(code: string | null | undefined, classes: { code: string }[]): number {
  const i = classes.findIndex((c) => c.code === code);
  if (i < 0) {
    return 0;
  }
  return classes.length < 2 ? 4 : 1 + Math.round((i * 3) / (classes.length - 1));
}
