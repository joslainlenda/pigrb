import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type {
  ActionPassif,
  CataloguePassifs,
  ListePassifs,
  NaturePassif,
  Passif,
  PassifModification,
  PassifSaisie,
  StatutPassif,
  SynthesePassifs,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export interface FiltresPassifs {
  nature: NaturePassif | '';
  statut: StatutPassif | '';
  q: string;
}

/** Passifs éventuels (contrat pigrb.openapi.yaml, étape 5g). */
@Injectable({ providedIn: 'root' })
export class PassifsService {
  private readonly http = inject(HttpClient);

  catalogue(): Observable<CataloguePassifs> {
    return this.http.get<CataloguePassifs>(`${API}/passifs/catalogue`);
  }

  synthese(q = ''): Observable<SynthesePassifs> {
    const params = q.trim() ? new HttpParams().set('q', q.trim()) : new HttpParams();
    return this.http.get<SynthesePassifs>(`${API}/passifs/synthese`, { params });
  }

  lister(filtres: FiltresPassifs, page: number, parPage = 25): Observable<ListePassifs> {
    let params = new HttpParams().set('page', page).set('par_page', parPage);
    if (filtres.nature) {
      params = params.set('nature', filtres.nature);
    }
    if (filtres.statut) {
      params = params.set('statut', filtres.statut);
    }
    if (filtres.q.trim()) {
      params = params.set('q', filtres.q.trim());
    }
    return this.http.get<ListePassifs>(`${API}/passifs`, { params });
  }

  lire(uuid: string): Observable<Passif> {
    return this.http.get<Passif>(`${API}/passifs/${uuid}`);
  }

  creer(saisie: PassifSaisie): Observable<Passif> {
    return this.http.post<Passif>(`${API}/passifs`, saisie);
  }

  modifier(passif: Passif, modification: PassifModification): Observable<Passif> {
    return this.http.patch<Passif>(`${API}/passifs/${passif.uuid}`, modification, {
      headers: { 'If-Match': `"${passif.version}"` },
    });
  }

  /** appeler (montant cumulé), eteindre ou reactiver ; commentaire obligatoire. */
  transition(
    passif: Passif,
    action: Exclude<ActionPassif, 'modifier'>,
    commentaire: string,
    montantAppele?: string,
  ): Observable<Passif> {
    const corps =
      action === 'appeler'
        ? { action, commentaire, montant_appele: montantAppele ?? '' }
        : { action, commentaire };
    return this.http.post<Passif>(`${API}/passifs/${passif.uuid}/transitions`, corps, {
      headers: { 'If-Match': `"${passif.version}"` },
    });
  }
}
