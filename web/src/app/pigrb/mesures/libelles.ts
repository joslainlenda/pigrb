import type { ResultatCalcul, StatutMesureRisque } from '../../api/types-pigrb';

export const LIBELLES_STATUT_MESURE_RISQUE: Record<StatutMesureRisque, string> = {
  PLANIFIEE: 'Planifiée',
  EN_COURS: 'En cours',
  REALISEE: 'Réalisée',
  SUSPENDUE: 'Suspendue',
  ABANDONNEE: 'Abandonnée',
};

/** Statuts possibles à la création ; les autres passent par un point de suivi. */
export const STATUTS_CREATION: StatutMesureRisque[] = ['PLANIFIEE', 'EN_COURS'];

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** Pourcentage d'un résultat calculé, ou « non calculable » (la raison va dans le title). */
export function taux(r: ResultatCalcul | null | undefined): string {
  return r && r.statut === 'CALCULE' && typeof r.valeur === 'number'
    ? `${NOMBRE.format(r.valeur)} %`
    : 'Non calculable';
}

/** Avancement en %, ou tiret. */
export function avancement(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? '—' : `${NOMBRE.format(valeur)} %`;
}
