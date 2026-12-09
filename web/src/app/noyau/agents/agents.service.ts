import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map, shareReplay } from 'rxjs';
import type {
  Affectation,
  Agent,
  AgentResume,
  AgentSaisie,
  CompteBancaire,
  CompteBancaireSaisie,
  ElementRemuneration,
  Famille,
  Page,
  ReferentielsPublics,
  StatutAgent,
  Transfert,
} from '../../api/types';
import { DemandePubliqueService } from '../../public/enregistrement/demande-publique.service';

const API = '/api/v1/noyau/agents';

export interface FiltresAgents {
  q: string;
  statut: StatutAgent | '';
  grade: string;
  structure: string;
  page: number;
}

/** Ressource lue avec sa version (ETag), à renvoyer en If-Match pour la modifier. */
export interface Versionnee<T> {
  valeur: T;
  version: string;
}

export interface ElementSaisi {
  type_code: string;
  percu: boolean;
  date_effet?: string;
}

@Injectable({ providedIn: 'root' })
export class AgentsService {
  private readonly http = inject(HttpClient);

  /** Référentiels et arbre des structures, lus une fois pour tous les onglets de la fiche. */
  readonly referentiels$: Observable<ReferentielsPublics> = inject(DemandePubliqueService)
    .referentiels()
    .pipe(shareReplay({ bufferSize: 1, refCount: false }));

  lister(filtres: FiltresAgents, parPage = 25): Observable<Page<AgentResume>> {
    return this.http.get<Page<AgentResume>>(API, {
      params: parametres(filtres).set('page', filtres.page).set('par_page', parPage),
    });
  }

  /** GET /agents/export : fichier CSV ou classeur, aux filtres de la liste. */
  exporter(filtres: FiltresAgents, format: 'xlsx' | 'csv'): Observable<Blob> {
    return this.http.get(`${API}/export`, {
      params: parametres(filtres).set('format', format),
      responseType: 'blob',
    });
  }

  lire(uuid: string): Observable<Versionnee<Agent>> {
    return this.http.get<Agent>(`${API}/${uuid}`, { observe: 'response' }).pipe(map(versionnee));
  }

  creer(saisie: AgentSaisie): Observable<Agent> {
    return this.http.post<Agent>(API, saisie);
  }

  /** PATCH /agents/{uuid} : chaque bloc envoyé remplace celui de la fiche. */
  modifier(uuid: string, version: string, blocs: AgentSaisie): Observable<Versionnee<Agent>> {
    return this.http
      .patch<Agent>(`${API}/${uuid}`, blocs, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  changerStatut(
    uuid: string,
    statut: StatutAgent,
    date_statut: string,
    motif: string,
  ): Observable<Versionnee<Agent>> {
    return this.http
      .put<Agent>(
        `${API}/${uuid}/statut`,
        { statut, date_statut, motif: motif || null },
        { observe: 'response' },
      )
      .pipe(map(versionnee));
  }

  /** POST plutôt que PUT : PHP ne lit pas un envoi multipart en PUT. */
  remplacerPhoto(uuid: string, photo: Blob, nom = 'photo.jpg'): Observable<void> {
    const corps = new FormData();
    corps.append('photo', photo, nom);
    return this.http.post<void>(`${API}/${uuid}/photo`, corps);
  }

  /** Lien signé (5 minutes) vers la photo ; 409 tant que l'antivirus ne l'a pas déclarée saine. */
  lienDocument(uuid: string): Observable<string> {
    return this.http
      .get<{ url: string }>(`/api/v1/noyau/documents/${uuid}/lien`)
      .pipe(map((r) => r.url));
  }

  affectations(uuid: string): Observable<Affectation[]> {
    return this.http.get<Affectation[]>(`${API}/${uuid}/affectations`);
  }

  affecter(
    uuid: string,
    saisie: {
      structure_uuid: string;
      date_debut: string;
      reference_commission?: string;
      date_commission?: string;
    },
  ): Observable<Affectation> {
    return this.http.post<Affectation>(`${API}/${uuid}/affectations`, saisie);
  }

  transferts(uuid: string): Observable<Transfert[]> {
    return this.http.get<Transfert[]>(`${API}/${uuid}/transferts`);
  }

  ajouterTransfert(uuid: string, saisie: Transfert): Observable<Transfert> {
    return this.http.post<Transfert>(`${API}/${uuid}/transferts`, saisie);
  }

  famille(uuid: string): Observable<Versionnee<Famille>> {
    return this.http
      .get<Famille>(`${API}/${uuid}/famille`, { observe: 'response' })
      .pipe(map(versionnee));
  }

  remplacerFamille(
    uuid: string,
    version: string,
    famille: Famille,
  ): Observable<Versionnee<Famille>> {
    return this.http
      .put<Famille>(`${API}/${uuid}/famille`, famille, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  remuneration(uuid: string): Observable<ElementRemuneration[]> {
    return this.http.get<ElementRemuneration[]>(`${API}/${uuid}/remuneration`);
  }

  majRemuneration(uuid: string, elements: ElementSaisi[]): Observable<ElementRemuneration[]> {
    return this.http.put<ElementRemuneration[]>(`${API}/${uuid}/remuneration`, elements);
  }

  comptes(uuid: string): Observable<CompteBancaire[]> {
    return this.http.get<CompteBancaire[]>(`${API}/${uuid}/comptes-bancaires`);
  }

  ajouterCompte(uuid: string, saisie: CompteBancaireSaisie): Observable<CompteBancaire> {
    return this.http.post<CompteBancaire>(`${API}/${uuid}/comptes-bancaires`, saisie);
  }

  /** Numéro en clair : l'affichage est journalisé côté API. */
  revelerCompte(uuid: string, compte: string): Observable<string> {
    return this.http
      .get<{ numero: string }>(`${API}/${uuid}/comptes-bancaires/${compte}`)
      .pipe(map((c) => c.numero));
  }

  modifierCompte(
    uuid: string,
    compte: string,
    changement: { principal?: true; date_fin?: string },
  ): Observable<CompteBancaire> {
    return this.http.patch<CompteBancaire>(
      `${API}/${uuid}/comptes-bancaires/${compte}`,
      changement,
    );
  }
}

function parametres(filtres: FiltresAgents): HttpParams {
  let params = new HttpParams();
  for (const cle of ['q', 'statut', 'grade', 'structure'] as const) {
    if (filtres[cle]) {
      params = params.set(cle, filtres[cle]);
    }
  }
  return params;
}

function versionnee<T>(reponse: HttpResponse<T>): Versionnee<T> {
  return { valeur: reponse.body as T, version: reponse.headers.get('ETag') ?? '' };
}

export const LIBELLES_STATUT_AGENT: Record<StatutAgent, string> = {
  ACTIF: 'Actif',
  INACTIF: 'Inactif',
  PARTI: 'Parti',
  RETRAITE: 'Retraité',
  DECEDE: 'Décédé',
};

/** Date du jour à Kinshasa, au format AAAA-MM-JJ. */
export function aujourdhui(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kinshasa' }).format(new Date());
}

/** Enregistre un fichier reçu de l'API sous le nom donné. */
export function telecharger(fichier: Blob, nom: string): void {
  const url = URL.createObjectURL(fichier);
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = nom;
  lien.click();
  URL.revokeObjectURL(url);
}
