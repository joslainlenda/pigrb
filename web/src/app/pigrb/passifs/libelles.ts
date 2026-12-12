import type { ActionPassif, NaturePassif, StatutPassif } from '../../api/types-pigrb';

export const LIBELLES_NATURE_PASSIF: Record<NaturePassif, string> = {
  GARANTIE: 'Garantie',
  PPP: 'Partenariat public-privé',
  CONTENTIEUX: 'Contentieux',
  ENGAGEMENT_CONDITIONNEL: 'Autre engagement conditionnel',
};

export const LIBELLES_STATUT_PASSIF: Record<StatutPassif, string> = {
  ACTIF: 'Actif',
  APPELE: 'Appelé',
  ETEINT: 'Éteint',
};

export const LIBELLES_ACTION_PASSIF: Record<ActionPassif, string> = {
  modifier: 'Modifier',
  appeler: 'Enregistrer un appel',
  eteindre: 'Éteindre',
  reactiver: 'Réactiver',
};

export const LIBELLES_HISTORIQUE_PASSIF: Record<string, string> = {
  creer: 'Passif enregistré',
  modifier: 'Passif modifié',
  appeler: 'Appel enregistré',
  eteindre: 'Passif éteint',
  reactiver: 'Passif réactivé',
};

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** Nombre au format français ; « — » pour une valeur absente. */
export function nombre(valeur: number | string | null | undefined): string {
  if (valeur === null || valeur === undefined || valeur === '') {
    return '—';
  }
  const n = typeof valeur === 'number' ? valeur : Number(valeur);
  return Number.isFinite(n) ? NOMBRE.format(n) : '—';
}
