/** Dates métier en heure de Kinshasa, au format AAAA-MM-JJ attendu par l'API. */
const JOUR_KINSHASA = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kinshasa' });

export function aujourdhuiKinshasa(maintenant = new Date()): string {
  return JOUR_KINSHASA.format(maintenant);
}

export function veilleKinshasa(maintenant = new Date()): string {
  return JOUR_KINSHASA.format(new Date(maintenant.getTime() - 24 * 3600 * 1000));
}
