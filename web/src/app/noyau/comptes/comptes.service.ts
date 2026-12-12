import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type {
  AgentResume,
  Attribution,
  AttributionSaisie,
  Compte,
  CompteAvecLien,
  Page,
  Role,
  StatutCompte,
  Structure,
} from '../../api/types';

const API = '/api/v1/noyau';

export type ActionCompte = 'activer' | 'desactiver' | 'reinitialiser' | 'revoquer';

export interface FiltresComptes {
  q: string;
  statut: StatutCompte | '';
  role: string;
  page: number;
  /** Utilisateurs connectés seulement (activité récente), les plus récents d'abord. */
  enLigne?: boolean;
}

/** Actions permises par l'API depuis chaque statut (POST /comptes/{uuid}/actions). */
export const ACTIONS_PAR_STATUT: Record<StatutCompte, ActionCompte[]> = {
  ACTIF: ['desactiver', 'reinitialiser', 'revoquer'],
  EN_ATTENTE_ACTIVATION: ['desactiver', 'reinitialiser', 'revoquer'],
  DESACTIVE: ['activer', 'revoquer'],
  REVOQUE: [],
};

@Injectable({ providedIn: 'root' })
export class ComptesService {
  private readonly http = inject(HttpClient);

  /** GET /comptes (limité au périmètre du demandeur). */
  lister(filtres: FiltresComptes, parPage = 25): Observable<Page<Compte>> {
    let params = new HttpParams().set('page', filtres.page).set('par_page', parPage);
    for (const cle of ['q', 'statut', 'role'] as const) {
      if (filtres[cle]) {
        params = params.set(cle, filtres[cle]);
      }
    }
    if (filtres.enLigne) {
      params = params.set('en_ligne', 1);
    }
    return this.http.get<Page<Compte>>(`${API}/comptes`, { params });
  }

  /** POST /comptes/{uuid}/actions : motif obligatoire, jamais sur son propre compte. */
  agir(uuid: string, action: ActionCompte, motif: string): Observable<CompteAvecLien> {
    return this.http.post<CompteAvecLien>(`${API}/comptes/${uuid}/actions`, { action, motif });
  }

  /** POST /comptes : crée le compte ; le lien (24 heures) revient aussi en code QR. */
  creer(agentUuid: string): Observable<CompteAvecLien> {
    return this.http.post<CompteAvecLien>(`${API}/comptes`, { agent_uuid: agentUuid });
  }

  /** Agents actifs encore sans compte, pour la création (GET /agents). */
  agentsSansCompte(q: string): Observable<Page<AgentResume>> {
    const params = new HttpParams()
      .set('q', q)
      .set('statut', 'ACTIF')
      .set('avec_compte', 'false')
      .set('par_page', 8);
    return this.http.get<Page<AgentResume>>(`${API}/agents`, { params });
  }

  roles(): Observable<Role[]> {
    return this.http.get<Role[]>(`${API}/roles`);
  }

  /** POST /comptes/{uuid}/attributions (séparation des fonctions contrôlée par l'API). */
  attribuer(compteUuid: string, saisie: AttributionSaisie): Observable<Attribution> {
    return this.http.post<Attribution>(`${API}/comptes/${compteUuid}/attributions`, saisie);
  }

  /** PUT /attributions/{uuid}/fin : la date de fin est incluse. */
  terminer(attributionUuid: string, dateFin: string, motif: string): Observable<Attribution> {
    return this.http.put<Attribution>(`${API}/attributions/${attributionUuid}/fin`, {
      date_fin: dateFin,
      motif,
    });
  }

  /** Arbre DEAMB → divisions → bureaux, mis à plat dans l'ordre d'affichage. */
  structures(): Observable<Structure[]> {
    return this.http.get<Structure>(`${API}/structures`).pipe(map((racine) => aplatir(racine)));
  }
}

export function aplatir(structure: Structure): Structure[] {
  return [structure, ...(structure.enfants ?? []).flatMap((enfant) => aplatir(enfant))];
}
