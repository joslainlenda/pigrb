import { HttpClient, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type {
  ListeMesures,
  Mesure,
  MesureModification,
  MesureSaisie,
  SuiviSaisie,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

/** Mesure lue avec sa version (ETag), à renvoyer en If-Match pour toute modification. */
export interface MesureVersionnee {
  mesure: Mesure;
  version: string;
}

/** Mesures d'atténuation d'un risque et leur suivi (contrat pigrb.openapi.yaml, étape 5c). */
@Injectable({ providedIn: 'root' })
export class MesureService {
  private readonly http = inject(HttpClient);

  lister(fiche: string): Observable<ListeMesures> {
    return this.http.get<ListeMesures>(`${API}/fiches/${fiche}/mesures`);
  }

  lire(uuid: string): Observable<MesureVersionnee> {
    return this.http
      .get<Mesure>(`${API}/mesures/${uuid}`, { observe: 'response' })
      .pipe(map(versionnee));
  }

  creer(fiche: string, saisie: MesureSaisie): Observable<MesureVersionnee> {
    return this.http
      .post<Mesure>(`${API}/fiches/${fiche}/mesures`, saisie, { observe: 'response' })
      .pipe(map(versionnee));
  }

  modifier(
    uuid: string,
    version: string,
    modification: MesureModification,
  ): Observable<MesureVersionnee> {
    return this.http
      .patch<Mesure>(`${API}/mesures/${uuid}`, modification, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  /** Point de suivi : seul moyen de changer le statut, l'avancement et le coût exécuté. */
  suivre(uuid: string, version: string, suivi: SuiviSaisie): Observable<MesureVersionnee> {
    return this.http
      .post<Mesure>(`${API}/mesures/${uuid}/suivis`, suivi, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  ajouterJustificatif(uuid: string, libelle: string, fichier: File): Observable<Mesure> {
    const corps = new FormData();
    corps.append('libelle', libelle);
    corps.append('fichier', fichier);
    return this.http.post<Mesure>(`${API}/mesures/${uuid}/justificatifs`, corps);
  }

  retirerJustificatif(uuid: string, justificatif: string): Observable<void> {
    return this.http.delete<void>(`${API}/mesures/${uuid}/justificatifs/${justificatif}`);
  }

  lienJustificatif(uuid: string, justificatif: string): Observable<string> {
    return this.http
      .get<{ url: string }>(`${API}/mesures/${uuid}/justificatifs/${justificatif}/lien`)
      .pipe(map((r) => r.url));
  }
}

function versionnee(reponse: HttpResponse<Mesure>): MesureVersionnee {
  return { mesure: reponse.body as Mesure, version: reponse.headers.get('ETag') ?? '' };
}
