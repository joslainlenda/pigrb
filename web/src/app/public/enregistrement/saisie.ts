import { AbstractControl, ValidationErrors, ValidatorFn } from '@angular/forms';

/** Règles du formulaire public, alignées sur la validation de l'API (SaisieDemande.php). */

export const NOM_PROPRE = /^[A-Za-zÀ-ÖØ-öø-ÿ' -]+$/;
export const MATRICULE = /^(\d ?)?\d{3} ?\d{3}$/;

/** Numéro congolais normalisé « +243XXXXXXXXX », ou null s'il n'est pas reconnu. */
export function normaliserTelephone(saisie: string): string | null {
  let chiffres = saisie.replace(/[\s.\-()/]+/g, '');
  if (chiffres.startsWith('+243')) {
    chiffres = chiffres.slice(4);
  } else if (chiffres.startsWith('00243')) {
    chiffres = chiffres.slice(5);
  } else if (chiffres.startsWith('243') && chiffres.length === 12) {
    chiffres = chiffres.slice(3);
  } else if (chiffres.startsWith('0') && chiffres.length === 10) {
    chiffres = chiffres.slice(1);
  }
  return /^[1-9]\d{8}$/.test(chiffres) ? `+243${chiffres}` : null;
}

export function telephoneCongolais(
  controle: AbstractControl<string | null>,
): ValidationErrors | null {
  const valeur = controle.value?.trim();
  return !valeur || normaliserTelephone(valeur) ? null : { telephone: true };
}

/** L'agent a au moins « ans » ans à la date du jour. */
export function ageMinimum(ans: number): ValidatorFn {
  return (controle: AbstractControl<string | null>) => {
    const valeur = controle.value;
    if (!valeur) {
      return null;
    }
    const limite = new Date();
    limite.setFullYear(limite.getFullYear() - ans);
    return valeur <= limite.toISOString().slice(0, 10) && valeur > '1930-01-01'
      ? null
      : { age: true };
  };
}

export function pasDansLeFutur(controle: AbstractControl<string | null>): ValidationErrors | null {
  const valeur = controle.value;
  return !valeur || valeur <= new Date().toISOString().slice(0, 10) ? null : { futur: true };
}

/** Message d'erreur lisible pour un contrôle invalide. */
export function messageErreur(erreurs: ValidationErrors | null): string | null {
  if (!erreurs) {
    return null;
  }
  if (erreurs['required']) {
    return 'Ce champ est obligatoire.';
  }
  if (erreurs['pattern']) {
    return 'Le format est invalide.';
  }
  if (erreurs['minlength']) {
    return `Au moins ${erreurs['minlength'].requiredLength} caractères.`;
  }
  if (erreurs['maxlength']) {
    return `Au plus ${erreurs['maxlength'].requiredLength} caractères.`;
  }
  if (erreurs['email']) {
    return 'Adresse électronique invalide.';
  }
  if (erreurs['telephone']) {
    return 'Numéro congolais attendu : 0812 345 678 ou +243 812 345 678.';
  }
  if (erreurs['age']) {
    return "L'agent doit avoir au moins 16 ans.";
  }
  if (erreurs['futur']) {
    return 'La date ne peut pas être dans le futur.';
  }
  if (erreurs['min'] || erreurs['max']) {
    return 'Valeur hors des limites permises.';
  }
  return 'Valeur invalide.';
}
