import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type {
  ActionEvaluation,
  Cartographie,
  EtapeEvaluation,
  Evaluation,
  EvaluationModification,
  EvaluationResume,
  EvaluationSaisie,
  MethodeEvaluation,
  MethodeAppliquee,
  SensImpact,
  TraceCalcul,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

/** Évaluation lue avec sa version (ETag), à renvoyer en If-Match pour toute modification. */
export interface EvaluationVersionnee {
  evaluation: Evaluation;
  version: string;
}

export interface ListeEvaluations {
  donnees: EvaluationResume[];
  peut_evaluer: boolean;
  obstacle: string | null;
}

export interface EntreeApercu {
  probabilite: number | null;
  probabilite_residuelle: number | null;
  montant_residuel: number | null;
  impacts: { montant: number | null; pib: number | null; sens: SensImpact }[];
}

export type Apercu = TraceCalcul & { methode_detail: MethodeAppliquee };

export interface FiltresCartographie {
  famille: string;
  structure: string;
  horizon: string;
  periode: string;
  classe: string;
}

/** Évaluations, méthode et cartographie (contrat pigrb.openapi.yaml, étape 5b). */
@Injectable({ providedIn: 'root' })
export class EvaluationService {
  private readonly http = inject(HttpClient);

  lister(fiche: string): Observable<ListeEvaluations> {
    return this.http.get<ListeEvaluations>(`${API}/fiches/${fiche}/evaluations`);
  }

  lire(uuid: string): Observable<EvaluationVersionnee> {
    return this.http
      .get<Evaluation>(`${API}/evaluations/${uuid}`, { observe: 'response' })
      .pipe(map(versionnee));
  }

  creer(fiche: string, saisie: EvaluationSaisie): Observable<EvaluationVersionnee> {
    return this.http
      .post<Evaluation>(`${API}/fiches/${fiche}/evaluations`, saisie, { observe: 'response' })
      .pipe(map(versionnee));
  }

  modifier(
    uuid: string,
    version: string,
    modification: EvaluationModification,
  ): Observable<EvaluationVersionnee> {
    return this.http
      .patch<Evaluation>(`${API}/evaluations/${uuid}`, modification, {
        observe: 'response',
        headers: { 'If-Match': version },
      })
      .pipe(map(versionnee));
  }

  transition(
    uuid: string,
    version: string,
    action: ActionEvaluation,
    motif?: string,
  ): Observable<EvaluationVersionnee> {
    return this.http
      .post<Evaluation>(
        `${API}/evaluations/${uuid}/transitions`,
        motif ? { action, motif } : { action },
        { observe: 'response', headers: { 'If-Match': version } },
      )
      .pipe(map(versionnee));
  }

  historique(uuid: string): Observable<EtapeEvaluation[]> {
    return this.http.get<EtapeEvaluation[]>(`${API}/evaluations/${uuid}/historique`);
  }

  /** Calcul sans enregistrement, pour l'aperçu du formulaire : l'API refait le calcul à l'enregistrement. */
  apercu(entree: EntreeApercu): Observable<Apercu> {
    return this.http.post<Apercu>(`${API}/evaluations/apercu`, entree);
  }

  methodes(): Observable<MethodeEvaluation[]> {
    return this.http.get<MethodeEvaluation[]>(`${API}/methodes`);
  }

  cartographie(filtres: Partial<FiltresCartographie>): Observable<Cartographie> {
    let params = new HttpParams();
    for (const [cle, valeur] of Object.entries(filtres)) {
      if (valeur) {
        params = params.set(cle, valeur);
      }
    }
    return this.http.get<Cartographie>(`${API}/cartographie`, { params });
  }
}

function versionnee(reponse: HttpResponse<Evaluation>): EvaluationVersionnee {
  return { evaluation: reponse.body as Evaluation, version: reponse.headers.get('ETag') ?? '' };
}
