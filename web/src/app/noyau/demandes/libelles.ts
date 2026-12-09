import type { StatutDemande } from '../../api/types';

/** Statuts tels que les voient les gestionnaires (le suivi public a ses propres formulations). */
export const LIBELLES_STATUT_DEMANDE_INTERNE: Record<StatutDemande, string> = {
  EN_ATTENTE: 'En attente',
  EN_VERIFICATION: 'En vérification',
  A_COMPLETER: 'À compléter',
  ACCEPTEE: 'Acceptée',
  REJETEE: 'Rejetée',
};

export const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});

export const JOUR_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});

/** Jours écoulés depuis un horodatage ISO. */
export function joursDepuis(iso: string | undefined, maintenant = Date.now()): number {
  return iso ? Math.floor((maintenant - Date.parse(iso)) / 86_400_000) : 0;
}

/** Délai validé par la DEAMB au-delà duquel une demande non traitée est signalée. */
export const JOURS_ALERTE = 10;
