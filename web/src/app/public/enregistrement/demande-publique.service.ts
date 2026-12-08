import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, from, switchMap } from 'rxjs';
import type { DemandeSaisie, ReferentielsPublics, StatutDemande } from '../../api/types';
import { resoudreDefi } from './defi';

const API = '/api/v1/noyau/public';

export interface Accuse {
  numero_suivi: string;
  statut: StatutDemande;
}

export interface Suivi {
  statut: StatutDemande;
  motif: string | null;
  mis_a_jour_le: string;
}

interface Defi {
  defi: string;
  difficulte: number;
  expire_le: string;
}

/** Formulaire public : aucune authentification, mais le cookie XSRF reste nécessaire aux envois. */
@Injectable({ providedIn: 'root' })
export class DemandePubliqueService {
  private readonly http = inject(HttpClient);

  referentiels(): Observable<ReferentielsPublics> {
    return this.http.get<ReferentielsPublics>(`${API}/referentiels`);
  }

  /** POST /public/demandes. La même clé d'idempotence est renvoyée tant que l'envoi n'a pas abouti. */
  soumettre(
    saisie: DemandeSaisie,
    photo: File | null,
    cle: string,
    piege: string,
  ): Observable<Accuse> {
    return this.preparer(saisie, photo, piege).pipe(
      switchMap((corps) =>
        this.http.post<Accuse>(`${API}/demandes`, corps, { headers: { 'Idempotency-Key': cle } }),
      ),
    );
  }

  /** PUT /public/demandes/complement, avec le jeton reçu par courriel. */
  completer(
    jeton: string,
    saisie: DemandeSaisie,
    photo: File | null,
    piege: string,
  ): Observable<Accuse> {
    return this.preparer(saisie, photo, piege).pipe(
      switchMap((corps) => {
        corps.append('jeton', jeton);
        return this.http.put<Accuse>(`${API}/demandes/complement`, corps);
      }),
    );
  }

  suivre(numeroSuivi: string, dateNaissance: string): Observable<Suivi> {
    return this.cookieXsrf().pipe(
      switchMap(() =>
        this.http.post<Suivi>(`${API}/demandes/suivi`, {
          numero_suivi: numeroSuivi,
          date_naissance: dateNaissance,
        }),
      ),
    );
  }

  /** Cookie XSRF, défi résolu dans le navigateur, puis corps multipart. */
  private preparer(saisie: DemandeSaisie, photo: File | null, piege: string): Observable<FormData> {
    return this.cookieXsrf().pipe(
      switchMap(() => this.http.get<Defi>(`${API}/defi`)),
      switchMap((defi) =>
        from(
          resoudreDefi(defi.defi, defi.difficulte).then((solution) => {
            const corps = new FormData();
            corps.append('demande', JSON.stringify(saisie));
            corps.append('defi', defi.defi);
            corps.append('solution_defi', solution);
            corps.append('champ_piege', piege);
            if (photo) {
              corps.append('photo', photo);
            }
            return corps;
          }),
        ),
      ),
    );
  }

  private cookieXsrf(): Observable<unknown> {
    return this.http.get('/sanctum/csrf-cookie');
  }
}
