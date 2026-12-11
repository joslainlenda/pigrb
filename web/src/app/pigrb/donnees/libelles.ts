import type {
  ActionJeu,
  NatureObservation,
  StatutDonneeRetenue,
  StatutJeu,
} from '../../api/types-pigrb';

export const LIBELLES_STATUT_JEU: Record<StatutJeu, string> = {
  BROUILLON: 'Brouillon',
  SOUMIS: 'Soumis',
  VALIDE: 'Validé',
  REJETE: 'Rejeté',
};

export const LIBELLES_ACTION_JEU: Record<ActionJeu, string> = {
  soumettre: 'Soumettre',
  valider: 'Valider',
  rejeter: 'Rejeter',
  reprendre: 'Reprendre en brouillon',
};

export const LIBELLES_NATURE: Record<NatureObservation, string> = {
  REALISATION: 'Réalisation',
  ESTIMATION: 'Estimation',
  PREVISION: 'Prévision',
};

/** Repère court affiché après une valeur qui n'est pas une réalisation. */
export const REPERES_NATURE: Record<NatureObservation, string> = {
  REALISATION: '',
  ESTIMATION: 'e',
  PREVISION: 'p',
};

export const LIBELLES_RETENUE: Record<StatutDonneeRetenue, string> = {
  ARBITREE: 'Arbitrée',
  UNIQUE: 'Retenue d’office',
  A_ARBITRER: 'À arbitrer',
  AUCUNE: 'Aucune donnée validée',
};

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

export function nombre(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? '—' : NOMBRE.format(valeur);
}
