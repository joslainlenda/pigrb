import type { ActionFiche, StatutCircuit, StatutRisque } from '../../api/types-pigrb';

export const LIBELLES_CIRCUIT: Record<StatutCircuit, string> = {
  BROUILLON: 'Brouillon',
  SOUMIS: 'Soumise',
  A_CORRIGER: 'À corriger',
  VALIDE_TECHNIQUE: 'Validée (technique)',
  VALIDE: 'Validée',
  CLOTURE: 'Clôturée',
};

export const LIBELLES_RISQUE: Record<StatutRisque, string> = {
  ACTIF: 'Actif',
  INACTIF: 'Inactif',
  CLOTURE: 'Clôturé',
};

export const LIBELLES_HORIZON: Record<number, string> = {
  1: 'Court terme (1 an)',
  3: 'Moyen terme (3 ans)',
  5: 'Long terme (5 ans)',
};

export const LIBELLES_TENDANCE: Record<string, string> = {
  HAUSSE: 'En hausse',
  STABLE: 'Stable',
  BAISSE: 'En baisse',
};

/** Boutons du circuit : libellé, motif exigé et texte d'aide de la fenêtre. */
export const ACTIONS_CIRCUIT: Record<
  ActionFiche,
  { libelle: string; motif: 'obligatoire' | 'facultatif'; aide: string; succes: string }
> = {
  soumettre: {
    libelle: 'Soumettre',
    motif: 'facultatif',
    aide: "La fiche part en vérification technique et n'est plus modifiable.",
    succes: 'Fiche soumise pour vérification.',
  },
  demander_correction: {
    libelle: 'Demander une correction',
    motif: 'obligatoire',
    aide: 'La fiche revient à son auteur avec ce motif ; il la corrige puis la soumet de nouveau.',
    succes: 'Correction demandée à l’auteur.',
  },
  valider_technique: {
    libelle: 'Valider (technique)',
    motif: 'facultatif',
    aide: 'La fiche passe à la validation finale, par une autre personne que vous.',
    succes: 'Validation technique enregistrée.',
  },
  valider: {
    libelle: 'Valider',
    motif: 'facultatif',
    aide: 'La fiche entre au registre comme risque validé.',
    succes: 'Fiche validée.',
  },
  cloturer: {
    libelle: 'Clôturer le risque',
    motif: 'obligatoire',
    aide: 'Le risque est clôturé : il reste consultable mais ne bouge plus.',
    succes: 'Risque clôturé.',
  },
};

export const LIBELLES_ETAPE: Record<string, string> = {
  creer: 'Création',
  modifier: 'Modification',
  soumettre: 'Soumission',
  demander_correction: 'Correction demandée',
  valider_technique: 'Validation technique',
  valider: 'Validation',
  cloturer: 'Clôture',
};

export const LIBELLES_COMMENTAIRE: Record<string, string> = {
  OBSERVATION: 'Observation',
  DEMANDE_CORRECTION: 'Demande de correction',
  REPONSE: 'Réponse',
  VALIDATION: 'Validation',
  CLOTURE: 'Clôture',
};

export const LIBELLES_SOURCE: Record<string, string> = {
  EN_LIGNE: 'Source en ligne',
  DOCUMENT: 'Document',
  IMPORT: 'Fichier de données',
};

/** Champs de la fiche (forme saisie), pour l'historique des modifications. */
export const LIBELLES_CHAMP_FICHE: Record<string, string> = {
  intitule: 'Intitulé',
  description: 'Description',
  date_identification: "Date d'identification",
  responsable_agent_uuid: 'Responsable',
  structure_uuid: 'Structure',
  origine_identification: "Origine de l'identification",
  famille_code: 'Famille',
  categorie_code: 'Catégorie',
  sous_categorie_code: 'Sous-catégorie',
  nature_origine_code: 'Origine',
  nature_mode_code: 'Mode',
  nature_caractere_code: 'Caractère',
  horizon_temporel: 'Horizon',
  date_debut_exposition: "Début d'exposition",
  date_fin_exposition: "Fin d'exposition",
  periode_reference: 'Période de référence',
  tendance: 'Tendance',
  statut_risque: 'Statut du risque',
  facteurs_declencheurs: 'Facteurs déclencheurs',
  canaux_transmission: 'Canaux de transmission',
};

/** Étapes du circuit dans l'ordre, pour la frise de la fiche. */
export const ETAPES_CIRCUIT: StatutCircuit[] = [
  'BROUILLON',
  'SOUMIS',
  'VALIDE_TECHNIQUE',
  'VALIDE',
  'CLOTURE',
];
