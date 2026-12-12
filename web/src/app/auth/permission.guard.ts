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

/**
 * Accueil (tableau de bord général) réservé aux rôles du noyau ; les comptes qui n'ont qu'un rôle
 * PIGRB arrivent sur leur premier écran permis (12/12/2026) : tableau de bord des risques, sinon
 * le registre, sinon le changement de mot de passe.
 */
export const accueilGuard: CanActivateFn = () => {
  const session = inject(SessionService);
  if (session.possedeModule('noyau.')) {
    return true;
  }
  const page = session.possede('pigrb.analyse.consulter')
    ? '/pilotage'
    : session.possede('pigrb.risque.consulter')
      ? '/risques'
      : '/mot-de-passe';
  return inject(Router).createUrlTree([page]);
};
