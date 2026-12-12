import type { ActionDrb, StatutDrb } from '../../api/types-pigrb';

export const LIBELLES_STATUT_DRB: Record<StatutDrb, string> = {
  BROUILLON: 'Brouillon',
  SOUMISE: 'Soumise',
  VALIDEE: 'Validée',
  REJETEE: 'Rejetée',
  DIFFUSEE: 'Diffusée',
};

export const LIBELLES_ACTION_DRB: Record<ActionDrb, string> = {
  modifier: 'Modifier',
  produire: 'Produire le document',
  soumettre: 'Soumettre',
  supprimer: 'Supprimer',
  valider: 'Valider',
  rejeter: 'Rejeter',
  diffuser: 'Diffuser',
  reprendre: 'Reprendre en brouillon',
};

export const LIBELLES_HISTORIQUE_DRB: Record<string, string> = {
  creer: 'DRB créée',
  modifier: 'Texte modifié',
  retenir: 'Risque retenu',
  ecarter: 'Risque écarté',
  produire: 'Document produit',
  soumettre: 'Soumise à validation',
  valider: 'Validée',
  rejeter: 'Rejetée',
  reprendre: 'Reprise en brouillon',
  diffuser: 'Diffusée',
};

export const LIBELLES_TENDANCE: Record<string, string> = {
  HAUSSE: 'En hausse',
  STABLE: 'Stable',
  BAISSE: 'En baisse',
};

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

export function nombre(valeur: number | string | null | undefined): string {
  if (valeur === null || valeur === undefined || valeur === '') {
    return '—';
  }
  const n = typeof valeur === 'number' ? valeur : Number(valeur);
  return Number.isFinite(n) ? NOMBRE.format(n) : '—';
}
