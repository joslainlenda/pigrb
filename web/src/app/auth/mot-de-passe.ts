import { AbstractControl, ValidationErrors } from '@angular/forms';

/** Règles de l'API (activation et changement) : 12 caractères au moins, une lettre et un chiffre. */
export const CRITERES_MOT_DE_PASSE = [
  { cle: 'longueur', libelle: '12 caractères au moins', respecte: (v: string) => v.length >= 12 },
  { cle: 'lettre', libelle: 'au moins une lettre', respecte: (v: string) => /\p{L}/u.test(v) },
  { cle: 'chiffre', libelle: 'au moins un chiffre', respecte: (v: string) => /\d/.test(v) },
] as const;

export function motDePasseRobuste(controle: AbstractControl<string>): ValidationErrors | null {
  return CRITERES_MOT_DE_PASSE.every((c) => c.respecte(controle.value))
    ? null
    : { robustesse: true };
}

/** Validateur de groupe : « motDePasse » et « confirmation » identiques. */
export function confirmationIdentique(groupe: AbstractControl): ValidationErrors | null {
  const { motDePasse, confirmation } = groupe.value as { motDePasse: string; confirmation: string };
  return confirmation && motDePasse !== confirmation ? { differents: true } : null;
}
