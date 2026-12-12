import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { SessionService } from './session.service';

/** Écran réservé aux titulaires d'une permission (x-permission du contrat) ; sinon retour à l'accueil. */
export function exigePermission(permission: string): CanActivateFn {
  return () => inject(SessionService).possede(permission) || inject(Router).createUrlTree(['/']);
}

/** Écran réservé aux titulaires d'un rôle du module (une permission au moins de ce préfixe). */
export function exigeModule(prefixe: string): CanActivateFn {
  return () => inject(SessionService).possedeModule(prefixe) || inject(Router).createUrlTree(['/']);
}
