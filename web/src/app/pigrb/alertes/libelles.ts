import type { ActionAlerte, NiveauAlerte, RegleAlerte, StatutAlerte } from '../../api/types-pigrb';

export const LIBELLES_STATUT_ALERTE: Record<StatutAlerte, string> = {
  NOUVELLE: 'Nouvelle',
  PRISE_EN_CHARGE: 'Prise en charge',
  RESOLUE: 'Résolue',
  IGNOREE: 'Ignorée',
  LEVEE: 'Levée',
};

export const LIBELLES_NIVEAU_ALERTE: Record<NiveauAlerte, string> = {
  CRITIQUE: 'Critique',
  ATTENTION: 'Attention',
  INFORMATION: 'Information',
};

export const NIVEAUX_ALERTE: NiveauAlerte[] = ['CRITIQUE', 'ATTENTION', 'INFORMATION'];

export const LIBELLES_ACTION_ALERTE: Record<ActionAlerte, string> = {
  prendre_en_charge: 'Prendre en charge',
  resoudre: 'Résoudre',
  ignorer: 'Ignorer',
  rouvrir: 'Rouvrir',
};

/** Explication affichée au-dessus du commentaire de chaque action. */
export const AIDES_ACTION_ALERTE: Record<ActionAlerte, string> = {
  prendre_en_charge:
    'Vous devenez la personne qui suit cette alerte. Le commentaire est facultatif.',
  resoudre: 'Indiquez ce qui a été fait pour traiter la situation.',
  ignorer: 'Indiquez pourquoi cette alerte ne demande pas de traitement.',
  rouvrir: 'Indiquez pourquoi le traitement doit reprendre.',
};

/** Le commentaire est exigé par l'API pour toutes les actions sauf la prise en charge. */
export function commentaireExige(action: ActionAlerte): boolean {
  return action !== 'prendre_en_charge';
}

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** Valeur d'une alerte avec son unité (« 14 points », « 45 jours »), ou tiret. */
export function valeurAlerte(valeur: number | null | undefined, unite: string | null): string {
  if (valeur === null || valeur === undefined) {
    return '—';
  }
  return unite ? `${NOMBRE.format(valeur)} ${unite}` : NOMBRE.format(valeur);
}

/** Paramètre d'une règle, en clair ; la classe est désignée par son libellé si on le connaît. */
export function parametreRegle(r: RegleAlerte, classes: Record<string, string> = {}): string {
  switch (r.parametre) {
    case 'classe_code':
      return r.classe_code ? `Classe « ${classes[r.classe_code] ?? r.classe_code} »` : '—';
    case 'seuil':
      return r.seuil === null
        ? '—'
        : `Hausse d'au moins ${NOMBRE.format(r.seuil)} point${r.seuil > 1 ? 's' : ''}`;
    case 'delai_jours':
      return r.delai_jours === null
        ? '—'
        : r.delai_jours === 0
          ? 'Dès le lendemain de l’échéance'
          : `Au-delà de ${r.delai_jours} jour${r.delai_jours > 1 ? 's' : ''}`;
    default:
      return 'Sans paramètre';
  }
}
