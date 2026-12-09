import { signal } from '@angular/core';
import { Observable } from 'rxjs';
import { probleme, statut } from '../../api/probleme';

/**
 * État d'une action d'écriture : envoi en cours, message d'erreur (et erreurs par champ),
 * version dépassée (412) et annonce de succès pour les lecteurs d'écran.
 */
export class EtatAction {
  readonly envoi = signal(false);
  readonly erreur = signal<string | null>(null);
  readonly champs = signal<string[]>([]);
  readonly versionDepassee = signal(false);
  readonly annonce = signal<string | null>(null);

  executer<T>(requete: Observable<T>, succes: string, suite?: (valeur: T) => void): void {
    this.envoi.set(true);
    this.effacer();
    requete.subscribe({
      next: (valeur) => {
        this.envoi.set(false);
        this.annonce.set(succes);
        suite?.(valeur);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        this.versionDepassee.set(statut(e) === 412);
        this.erreur.set(
          p?.detail && statut(e) !== 422
            ? p.detail
            : statut(e) === 422
              ? 'Certaines valeurs sont invalides.'
              : 'L’action n’a pas pu aboutir. Réessayez dans un instant.',
        );
        this.champs.set(Object.values(p?.erreurs ?? {}).flat());
      },
    });
  }

  effacer(): void {
    this.erreur.set(null);
    this.champs.set([]);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }
}
