import { HttpErrorResponse } from '@angular/common/http';
import type { Probleme } from './types';

/** Corps RFC 9457 d'une erreur de l'API, s'il y en a un. */
export function probleme(erreur: unknown): Probleme | null {
  if (
    erreur instanceof HttpErrorResponse &&
    erreur.error &&
    typeof erreur.error === 'object' &&
    'status' in erreur.error
  ) {
    return erreur.error as Probleme;
  }
  return null;
}

export function statut(erreur: unknown): number {
  return erreur instanceof HttpErrorResponse ? erreur.status : 0;
}

/** Messages par champ (« erreurs » du Probleme), aplatis pour l'affichage. */
export function erreursDeChamp(erreur: unknown, champ: string): string[] {
  return probleme(erreur)?.erreurs?.[champ] ?? [];
}
