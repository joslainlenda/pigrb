import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type {
  ActionAlerte,
  Alerte,
  BilanControle,
  ListeAlertes,
  NiveauAlerte,
  RegleAlerte,
  RegleAlerteModification,
  StatutAlerte,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export interface FiltresAlertes {
  statut: StatutAlerte | 'OUVERTES' | '';
  niveau: NiveauAlerte | '';
  regle: string;
  fiche: string;
  page: number;
}

/** If-Match tiré de la version renvoyée dans le corps (même valeur que l'ETag). */
function siVersion(version: number): { 'If-Match': string } {
  return { 'If-Match': `"${version}"` };
}

/** Alertes sur les risques et règles d'alerte (contrat pigrb.openapi.yaml, étape 5d). */
@Injectable({ providedIn: 'root' })
export class AlerteService {
  private readonly http = inject(HttpClient);

  lister(filtres: FiltresAlertes, parPage = 25): Observable<ListeAlertes> {
    let params = new HttpParams().set('page', filtres.page).set('par_page', parPage);
    for (const cle of ['statut', 'niveau', 'regle', 'fiche'] as const) {
      if (filtres[cle]) {
        params = params.set(cle, filtres[cle]);
      }
    }
    return this.http.get<ListeAlertes>(`${API}/alertes`, { params });
  }

  lire(uuid: string): Observable<Alerte> {
    return this.http.get<Alerte>(`${API}/alertes/${uuid}`);
  }

  transition(alerte: Alerte, action: ActionAlerte, commentaire: string): Observable<Alerte> {
    const corps = commentaire ? { action, commentaire } : { action };
    return this.http.post<Alerte>(`${API}/alertes/${alerte.uuid}/transitions`, corps, {
      headers: siVersion(alerte.version),
    });
  }

  controler(): Observable<BilanControle> {
    return this.http.post<BilanControle>(`${API}/alertes/controle`, {});
  }

  regles(): Observable<RegleAlerte[]> {
    return this.http.get<RegleAlerte[]>(`${API}/regles-alerte`);
  }

  modifierRegle(
    regle: RegleAlerte,
    modification: RegleAlerteModification,
  ): Observable<RegleAlerte> {
    return this.http.patch<RegleAlerte>(`${API}/regles-alerte/${regle.uuid}`, modification, {
      headers: siVersion(regle.version),
    });
  }
}
