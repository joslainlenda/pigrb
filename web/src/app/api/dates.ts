/** Dates métier en heure de Kinshasa, au format AAAA-MM-JJ attendu par l'API. */
const JOUR_KINSHASA = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kinshasa' });

export function aujourdhuiKinshasa(maintenant = new Date()): string {
  return JOUR_KINSHASA.format(maintenant);
}

export function veilleKinshasa(maintenant = new Date()): string {
  return JOUR_KINSHASA.format(new Date(maintenant.getTime() - 24 * 3600 * 1000));
}

/** Veille d'une date AAAA-MM-JJ (calcul en UTC, sans effet de fuseau). */
export function veilleDe(date: string): string {
  const jour = new Date(`${date}T00:00:00Z`);
  jour.setUTCDate(jour.getUTCDate() - 1);
  return jour.toISOString().slice(0, 10);
}
