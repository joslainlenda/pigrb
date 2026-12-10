import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type { Page, Structure } from '../../api/types';
import type {
  ActionFiche,
  CommentaireFiche,
  EtapeFiche,
  FicheRisque,
  FicheRisqueModification,
  FicheRisqueResume,
  FicheRisqueSaisie,
  Nomenclature,
  SourceFiche,
  SourceSaisie,
  StatutCircuit,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export interface FiltresFiches {
  q: string;
  famille: string;
  categorie: string;
  statut_circuit: StatutCircuit | '';
  horizon: '' | '1' | '3' | '5';
  mes_fiches: boolean;
  tri: 'reference' | '-reference' | 'intitule' | '-intitule' | 'cree_le' | '-cree_le';
  page: number;
}

/** Fiche lue avec sa version (ETag), à renvoyer en If-Match pour toute modification. */
export interface FicheVersionnee {
  fiche: FicheRisque;
  version: string;
}

/** Registre des risques budgétaires (contrat pigrb.openapi.yaml). */
@Injectable({ providedIn: 'root' })
export class RegistreService {
  private readonly http = inject(HttpClient);

  nomenclature(): Observable<Nomenclature> {
    return this.http.get<Nomenclature>(`${API}/nomenclature`);
  }

  /** Arbre des structures actives (route du noyau ouverte à tout compte connecté). */
  structures(): Observable<Structure> {
    return this.http.get<Structure>('/api/v1/noyau/structures');
  }

  /** GET /fiches : fiches de toute la DEAMB (les brouillons des autres ne sont jamais renvoyés). */
  lister(filtres: FiltresFiches, parPage = 25): Observable<Page<FicheRisqueResume>> {
    let params = new HttpParams()
      .set('page', filtres.page)
      .set('par_page', parPage)
      .set('tri', filtres.tri);
    for (const cle of ['q', 'famille', 'categorie', 'statut_circuit', 'horizon'] as const) {
      if (filtres[cle]) {
        params = params.set(cle, filtres[cle]);
      }
    }
    if (filtres.mes_fiches) {
      params = params.set('mes_fiches', 'true');
    }
    return this.http.get<Page<FicheRisqueResume>>(`${API}/fiches`, { params });
  }

  lire(uuid: string): Observable<FicheVersionnee> {
    return this.http
      .get<FicheRisque>(`${API}/fiches/${uuid}`, { observe: 'response' })
      .pipe(map(versionnee));
  }

  creer(saisie: FicheRisqueSaisie): Observable<FicheVersionnee> {
    return this.http
      .post<FicheRisque>(`${API}/fiches`, saisie, { observe: 'response' })
      .pipe(map(versionnee));
  }

  modifier(
    uuid: string,
    version: string,
    modification: FicheRisqueModification,
  ): Observable<FicheVersionnee> {
    return this.http
      .patch<FicheRisque>(`${API}/fiches/${uuid}`, modification, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  transition(
    uuid: string,
    version: string,
    action: ActionFiche,
    motif?: string,
  ): Observable<FicheVersionnee> {
    return this.http
      .post<FicheRisque>(
        `${API}/fiches/${uuid}/transitions`,
        motif ? { action, motif } : { action },
        { observe: 'response', headers: { 'If-Match': version } },
      )
      .pipe(map(versionnee));
  }

  historique(uuid: string): Observable<EtapeFiche[]> {
    return this.http.get<EtapeFiche[]>(`${API}/fiches/${uuid}/historique`);
  }

  commentaires(uuid: string): Observable<CommentaireFiche[]> {
    return this.http.get<CommentaireFiche[]>(`${API}/fiches/${uuid}/commentaires`);
  }

  commenter(uuid: string, texte: string): Observable<CommentaireFiche> {
    return this.http.post<CommentaireFiche>(`${API}/fiches/${uuid}/commentaires`, { texte });
  }

  sources(uuid: string): Observable<SourceFiche[]> {
    return this.http.get<SourceFiche[]>(`${API}/fiches/${uuid}/sources`);
  }

  /** POST /fiches/{uuid}/sources, en multipart dès qu'il y a un fichier. */
  ajouterSource(
    uuid: string,
    saisie: SourceSaisie,
    fichier?: File | null,
  ): Observable<SourceFiche> {
    if (!fichier) {
      return this.http.post<SourceFiche>(`${API}/fiches/${uuid}/sources`, saisie);
    }
    const corps = new FormData();
    for (const [cle, valeur] of Object.entries(saisie)) {
      if (valeur !== null && valeur !== undefined && valeur !== '') {
        corps.append(cle, String(valeur));
      }
    }
    corps.append('fichier', fichier);
    return this.http.post<SourceFiche>(`${API}/fiches/${uuid}/sources`, corps);
  }

  retirerSource(uuid: string, source: string): Observable<void> {
    return this.http.delete<void>(`${API}/fiches/${uuid}/sources/${source}`);
  }

  /** Lien signé (5 minutes) ; 409 tant que l'antivirus n'a pas déclaré le fichier sain. */
  lienSource(uuid: string, source: string): Observable<string> {
    return this.http
      .get<{ url: string }>(`${API}/fiches/${uuid}/sources/${source}/lien`)
      .pipe(map((r) => r.url));
  }
}

function versionnee(reponse: HttpResponse<FicheRisque>): FicheVersionnee {
  return { fiche: reponse.body as FicheRisque, version: reponse.headers.get('ETag') ?? '' };
}
