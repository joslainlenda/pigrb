import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { statut } from '../api/probleme';
import { SessionService } from './session.service';

/** Ces appels gèrent eux-mêmes le 401 (identifiants incorrects, absence de session). */
const IGNOREES = ['/auth/connexion', '/auth/moi', '/auth/activation'];

/** Un 401 de l'API en cours d'utilisation signifie que la session a été fermée : retour à la connexion. */
export const sessionExpireeInterceptor: HttpInterceptorFn = (requete, suivant) => {
  const session = inject(SessionService);
  const router = inject(Router);

  return suivant(requete).pipe(
    catchError((erreur: unknown) => {
      if (
        statut(erreur) === 401 &&
        requete.url.startsWith('/api/') &&
        !IGNOREES.some((u) => requete.url.endsWith(u))
      ) {
        session.oublier();
        void router.navigate(['/connexion'], { queryParams: { retour: router.url } });
      }
      return throwError(() => erreur);
    }),
  );
};
