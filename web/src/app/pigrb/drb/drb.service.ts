import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type {
  CritereDrb,
  CritereDrbModification,
  CriteresDrb,
  Drb,
  DrbModification,
  DrbSaisie,
  ListeDrb,
  StatutDrb,
  TableauDeBordPigrb,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export type TransitionDrb = 'soumettre' | 'valider' | 'rejeter' | 'reprendre' | 'diffuser';

export interface FiltresDrb {
  statut: StatutDrb | '';
  exercice: string;
}

function siVersion(version: number): { 'If-Match': string } {
  return { 'If-Match': `"${version}"` };
}

/** Tableau de bord PIGRB et déclaration sur les risques budgétaires (contrat pigrb, étape 5h). */
@Injectable({ providedIn: 'root' })
export class DrbService {
  private readonly http = inject(HttpClient);

  tableauDeBord(): Observable<TableauDeBordPigrb> {
    return this.http.get<TableauDeBordPigrb>(`${API}/tableau-de-bord`);
  }

  criteres(): Observable<CriteresDrb> {
    return this.http.get<CriteresDrb>(`${API}/drb/criteres`);
  }

  reglerCritere(critere: CritereDrb, modification: CritereDrbModification): Observable<CritereDrb> {
    return this.http.patch<CritereDrb>(`${API}/drb/criteres/${critere.code}`, modification, {
      headers: siVersion(critere.version),
    });
  }

  lister(filtres: FiltresDrb, page: number, parPage = 25): Observable<ListeDrb> {
    let params = new HttpParams().set('page', page).set('par_page', parPage);
    if (filtres.statut) {
      params = params.set('statut', filtres.statut);
    }
    if (/^\d{4}$/.test(filtres.exercice)) {
      params = params.set('exercice', filtres.exercice);
    }
    return this.http.get<ListeDrb>(`${API}/drb`, { params });
  }

  lire(uuid: string): Observable<Drb> {
    return this.http.get<Drb>(`${API}/drb/${uuid}`);
  }

  creer(saisie: DrbSaisie): Observable<Drb> {
    return this.http.post<Drb>(`${API}/drb`, saisie);
  }

  modifier(drb: Drb, modification: DrbModification): Observable<Drb> {
    return this.http.patch<Drb>(`${API}/drb/${drb.uuid}`, modification, {
      headers: siVersion(drb.version),
    });
  }

  supprimer(drb: Drb): Observable<void> {
    return this.http.delete<void>(`${API}/drb/${drb.uuid}`);
  }

  /** Retenir ou écarter un risque candidat ; motif exigé pour s'écarter des critères. */
  decider(drb: Drb, fiche: string, retenu: boolean, motif: string | null): Observable<Drb> {
    return this.http.post<Drb>(
      `${API}/drb/${drb.uuid}/selection`,
      { fiche, retenu, motif },
      { headers: siVersion(drb.version) },
    );
  }

  produire(drb: Drb): Observable<Drb> {
    return this.http.post<Drb>(
      `${API}/drb/${drb.uuid}/productions`,
      {},
      { headers: siVersion(drb.version) },
    );
  }

  transition(drb: Drb, action: TransitionDrb, motif = ''): Observable<Drb> {
    return this.http.post<Drb>(
      `${API}/drb/${drb.uuid}/transitions`,
      motif ? { action, motif } : { action },
      { headers: siVersion(drb.version) },
    );
  }
}
