import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, finalize, map, of, switchMap, tap, throwError } from 'rxjs';
import { statut } from '../api/probleme';
import type { Session } from '../api/types';

const API = '/api/v1/noyau';

/**
 * Session Laravel Sanctum (mode SPA) : cookie de session + jeton XSRF.
 * Avant toute requête modifiante sans session, on récupère le cookie XSRF-TOKEN.
 */
@Injectable({ providedIn: 'root' })
export class SessionService {
  private readonly http = inject(HttpClient);

  /** undefined : pas encore vérifiée ; null : personne n'est connecté. */
  private readonly etat = signal<Session | null | undefined>(undefined);

  readonly session = this.etat.asReadonly();
  readonly connecte = computed(() => !!this.etat());
  readonly compte = computed(() => this.etat()?.compte ?? null);
  /** Sa propre photo une fois déclarée saine ; null : silhouette par défaut. */
  readonly photo = computed(() => this.etat()?.photo_url ?? null);
  private readonly codes = computed(
    () => new Set((this.etat()?.permissions ?? []).map((p) => p.code)),
  );

  possede(permission: string): boolean {
    return this.codes().has(permission);
  }

  /** Au moins une permission du module (préfixe « noyau. », « pigrb. »…) : un rôle de ce module. */
  possedeModule(prefixe: string): boolean {
    for (const code of this.codes()) {
      if (code?.startsWith(prefixe)) {
        return true;
      }
    }
    return false;
  }

  /** Structures (uuid) sur lesquelles le compte exerce la permission, sous-structures comprises. */
  perimetres(permission: string): string[] {
    return this.etat()?.permissions?.find((p) => p.code === permission)?.perimetres ?? [];
  }

  /** GET /auth/moi, une seule fois : la session est ensuite tenue à jour localement. */
  verifier(): Observable<Session | null> {
    const connue = this.etat();
    if (connue !== undefined) {
      return of(connue);
    }
    return this.http.get<Session>(`${API}/auth/moi`).pipe(
      catchError((e: unknown) => (statut(e) === 401 ? of(null) : throwError(() => e))),
      tap((session) => this.etat.set(session)),
    );
  }

  /** Relit la session (après un changement de sa propre photo, par exemple). */
  actualiser(): void {
    this.http
      .get<Session>(`${API}/auth/moi`)
      .pipe(catchError(() => of(null)))
      .subscribe((session) => {
        if (session) {
          this.etat.set(session);
        }
      });
  }

  connecter(identifiant: string, motDePasse: string): Observable<Session> {
    return this.cookieXsrf().pipe(
      switchMap(() =>
        this.http.post<Session>(`${API}/auth/connexion`, { identifiant, mot_de_passe: motDePasse }),
      ),
      tap((session) => this.etat.set(session)),
    );
  }

  /** POST /auth/activation : le lien reçu par courriel (24 heures, usage unique). */
  activer(jeton: string, motDePasse: string): Observable<void> {
    return this.cookieXsrf().pipe(
      switchMap(() =>
        this.http.post<void>(`${API}/auth/activation`, { jeton, mot_de_passe: motDePasse }),
      ),
    );
  }

  /** PUT /auth/mot-de-passe : les autres sessions du compte sont fermées. */
  changerMotDePasse(actuel: string, nouveau: string): Observable<void> {
    return this.http.put<void>(`${API}/auth/mot-de-passe`, {
      mot_de_passe_actuel: actuel,
      nouveau_mot_de_passe: nouveau,
    });
  }

  deconnecter(): Observable<void> {
    return this.http.post<void>(`${API}/auth/deconnexion`, {}).pipe(
      catchError(() => of(undefined)),
      map(() => undefined),
      finalize(() => this.oublier()),
    );
  }

  /** Session expirée ou fermée côté serveur. */
  oublier(): void {
    this.etat.set(null);
  }

  private cookieXsrf(): Observable<unknown> {
    return this.http.get('/sanctum/csrf-cookie');
  }
}
