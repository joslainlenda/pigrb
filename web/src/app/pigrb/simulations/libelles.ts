import type {
  ActionSimulation,
  StatutSimulation,
  TypeCoefficient,
  TypeSimulation,
} from '../../api/types-pigrb';

export const LIBELLES_STATUT_SIMULATION: Record<StatutSimulation, string> = {
  BROUILLON: 'Brouillon',
  SOUMISE: 'Soumise',
  VALIDEE: 'Validée',
  REJETEE: 'Rejetée',
};

export const LIBELLES_TYPE_SIMULATION: Record<TypeSimulation, string> = {
  SCENARIO: 'Scénario',
  TEST_RESISTANCE: 'Test de résistance',
};

export const LIBELLES_ACTION_SIMULATION: Record<ActionSimulation, string> = {
  soumettre: 'Soumettre',
  valider: 'Valider',
  rejeter: 'Rejeter',
  reprendre: 'Reprendre en brouillon',
};

export const LIBELLES_TYPE_COEFFICIENT: Record<TypeCoefficient, string> = {
  ELASTICITE: 'Élasticité',
  SENSIBILITE: 'Sensibilité',
  MULTIPLICATEUR: 'Multiplicateur',
  DIRECT: 'Coefficient direct',
};

export const LIBELLES_ORIGINE_REFERENCE: Record<string, string> = {
  HYPOTHESE: 'Hypothèse',
  DONNEE_RETENUE: 'Donnée retenue',
  ABSENTE: 'Absente',
};

export const LIBELLES_HISTORIQUE_SIMULATION: Record<string, string> = {
  creer: 'Simulation créée',
  modifier: 'Paramètres modifiés',
  executer: 'Exécutée',
  soumettre: 'Soumise à validation',
  valider: 'Validée',
  rejeter: 'Rejetée',
  reprendre: 'Reprise en brouillon',
};

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
const SIGNE = new Intl.NumberFormat('fr-FR', {
  maximumFractionDigits: 2,
  signDisplay: 'exceptZero',
});

export function nombre(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? '—' : NOMBRE.format(valeur);
}

/** Écart avec son signe (+ ou −). */
export function ecart(valeur: number | null | undefined, suffixe = ''): string {
  return valeur === null || valeur === undefined ? '—' : SIGNE.format(valeur) + suffixe;
}
