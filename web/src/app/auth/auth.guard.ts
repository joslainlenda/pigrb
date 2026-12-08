import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { SessionService } from './session.service';

/** Écrans authentifiés : sans session, renvoi vers la connexion en gardant l'adresse demandée. */
export const authGuard: CanActivateFn = (_route, etat) => {
  const router = inject(Router);
  const versConnexion = router.createUrlTree(['/connexion'], { queryParams: { retour: etat.url } });

  return inject(SessionService)
    .verifier()
    .pipe(
      map((session) => (session ? true : versConnexion)),
      catchError(() => of(versConnexion)),
    );
};

/** Adresse de retour acceptée seulement si elle reste dans l'application (pas de redirection ouverte). */
export function retourSur(retour: string | null | undefined): string {
  return retour &&
    retour.startsWith('/') &&
    !retour.startsWith('//') &&
    !retour.startsWith('/connexion')
    ? retour
    : '/';
}
