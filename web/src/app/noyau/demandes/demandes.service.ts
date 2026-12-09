import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type {
  CandidatDoublon,
  Demande,
  DemandeResume,
  DemandeSaisie,
  EvenementHistorique,
  Page,
  StatutDemande,
} from '../../api/types';

const API = '/api/v1/noyau';

export type ActionDemande = 'prendre_en_charge' | 'demander_complement' | 'accepter' | 'rejeter';

export interface FiltresDemandes {
  q: string;
  statut: StatutDemande | '';
  tri: 'soumise_le' | '-soumise_le' | 'nom' | '-nom';
  page: number;
}

/** Demande lue avec sa version (ETag), à renvoyer en If-Match pour toute modification. */
export interface DemandeVersionnee {
  demande: Demande;
  version: string;
}

export interface CorpsTransition {
  action: ActionDemande;
  motif?: string;
  decision?: 'CREATION' | 'FUSION';
  agent_uuid?: string;
}

/** Statuts de départ de chaque action (miroir de CycleDemande::DEPARTS côté API). */
export const DEPARTS: Record<ActionDemande, StatutDemande[]> = {
  prendre_en_charge: ['EN_ATTENTE'],
  demander_complement: ['EN_VERIFICATION'],
  accepter: ['EN_VERIFICATION'],
  rejeter: ['EN_ATTENTE', 'EN_VERIFICATION', 'A_COMPLETER'],
};

@Injectable({ providedIn: 'root' })
export class DemandesService {
  private readonly http = inject(HttpClient);

  /** GET /demandes (limité au périmètre). */
  lister(filtres: FiltresDemandes, parPage = 25): Observable<Page<DemandeResume>> {
    let params = new HttpParams()
      .set('page', filtres.page)
      .set('par_page', parPage)
      .set('tri', filtres.tri);
    if (filtres.q) {
      params = params.set('q', filtres.q);
    }
    if (filtres.statut) {
      params = params.set('statut', filtres.statut);
    }
    return this.http.get<Page<DemandeResume>>(`${API}/demandes`, { params });
  }

  /** GET /demandes/{uuid}, avec l'ETag. */
  lire(uuid: string): Observable<DemandeVersionnee> {
    return this.http
      .get<Demande>(`${API}/demandes/${uuid}`, { observe: 'response' })
      .pipe(map(versionnee));
  }

  /** POST /demandes/{uuid}/transitions. */
  transition(uuid: string, version: string, corps: CorpsTransition): Observable<DemandeVersionnee> {
    return this.http
      .post<Demande>(`${API}/demandes/${uuid}/transitions`, corps, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  /** PATCH /demandes/{uuid} : corrections d'une demande en vérification. */
  corriger(
    uuid: string,
    version: string,
    corrections: DemandeSaisie,
    commentaire: string,
  ): Observable<DemandeVersionnee> {
    return this.http
      .patch<Demande>(
        `${API}/demandes/${uuid}`,
        { corrections, commentaire },
        { observe: 'response', headers: { 'If-Match': version } },
      )
      .pipe(map(versionnee));
  }

  doublons(uuid: string): Observable<CandidatDoublon[]> {
    return this.http.get<CandidatDoublon[]>(`${API}/demandes/${uuid}/doublons`);
  }

  historique(uuid: string): Observable<EvenementHistorique[]> {
    return this.http.get<EvenementHistorique[]>(`${API}/demandes/${uuid}/historique`);
  }

  /** Lien signé (5 minutes) vers la photo ; 409 tant que l'antivirus ne l'a pas déclarée saine. */
  lienDocument(uuid: string): Observable<string> {
    return this.http.get<{ url: string }>(`${API}/documents/${uuid}/lien`).pipe(map((r) => r.url));
  }
}

function versionnee(reponse: HttpResponse<Demande>): DemandeVersionnee {
  return { demande: reponse.body as Demande, version: reponse.headers.get('ETag') ?? '' };
}
