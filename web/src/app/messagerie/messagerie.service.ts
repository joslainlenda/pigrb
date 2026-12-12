import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, tap } from 'rxjs';
import type { Page } from '../api/types';
import type {
  Boite,
  Conversation,
  ConversationResume,
  Correspondant,
} from '../api/types-messagerie';

const API = '/api/v1/messagerie';

/** Messagerie interne (contrat messagerie.openapi.yaml). */
@Injectable({ providedIn: 'root' })
export class MessagerieService {
  private readonly http = inject(HttpClient);

  /** Conversations non lues, pour la pastille du menu ; relu par la coque et après chaque lecture. */
  readonly nonLues = signal(0);

  lister(boite: Boite, q: string, page: number): Observable<Page<ConversationResume>> {
    let params = new HttpParams().set('boite', boite).set('page', page).set('par_page', 30);
    if (q.trim()) {
      params = params.set('q', q.trim());
    }
    return this.http.get<Page<ConversationResume>>(`${API}/conversations`, { params });
  }

  /** Lit la conversation ; l'API la marque comme lue. */
  lire(uuid: string): Observable<Conversation> {
    return this.http
      .get<Conversation>(`${API}/conversations/${uuid}`)
      .pipe(tap(() => this.actualiserNonLues()));
  }

  ecrire(
    destinataires: string[],
    sujet: string,
    corps: string,
    fichiers: File[],
  ): Observable<Conversation> {
    const corpsRequete = fichiers.length
      ? formulaire({ sujet, corps }, fichiers, destinataires)
      : { destinataires, sujet, corps };
    return this.http.post<Conversation>(`${API}/conversations`, corpsRequete);
  }

  repondre(uuid: string, corps: string, fichiers: File[]): Observable<Conversation> {
    const corpsRequete = fichiers.length ? formulaire({ corps }, fichiers) : { corps };
    return this.http.post<Conversation>(`${API}/conversations/${uuid}/messages`, corpsRequete);
  }

  archiver(uuid: string, archivee: boolean): Observable<Conversation> {
    return this.http.put<Conversation>(`${API}/conversations/${uuid}/archive`, { archivee });
  }

  destinataires(q: string): Observable<Correspondant[]> {
    return this.http.get<Correspondant[]>(`${API}/destinataires`, { params: { q } });
  }

  lienPieceJointe(uuid: string): Observable<{ url: string; expire_le: string }> {
    return this.http.get<{ url: string; expire_le: string }>(`${API}/pieces-jointes/${uuid}/lien`);
  }

  actualiserNonLues(): void {
    this.http
      .get<{ conversations: number }>(`${API}/non-lues`)
      .subscribe({ next: (r) => this.nonLues.set(r.conversations), error: () => undefined });
  }
}

function formulaire(
  champs: Record<string, string>,
  fichiers: File[],
  destinataires: string[] = [],
): FormData {
  const donnees = new FormData();
  for (const [cle, valeur] of Object.entries(champs)) {
    donnees.append(cle, valeur);
  }
  for (const uuid of destinataires) {
    donnees.append('destinataires[]', uuid);
  }
  for (const fichier of fichiers) {
    donnees.append('pieces_jointes[]', fichier, fichier.name);
  }
  return donnees;
}
