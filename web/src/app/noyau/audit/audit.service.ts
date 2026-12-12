import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { EvenementAudit, Page } from '../../api/types';

const API = '/api/v1/noyau';

export interface FiltresAudit {
  action: string;
  du: string;
  au: string;
  page: number;
}

export interface Integrite {
  intacte: boolean;
  premier_evenement_rompu: number | null;
}

/** Actions inscrites au journal par le noyau, avec leur libellé. */
export const LIBELLES_ACTION_AUDIT: Record<string, string> = {
  'noyau.compte.initial': 'Compte initial créé',
  'noyau.compte.creer': 'Compte créé',
  'noyau.compte.activation': 'Compte activé par son titulaire',
  'noyau.compte.activer': 'Compte réactivé',
  'noyau.compte.desactiver': 'Compte désactivé',
  'noyau.compte.reinitialiser': 'Nouveau lien envoyé',
  'noyau.compte.lien_qr': 'Lien remis en code QR',
  'noyau.compte.reinitialisation_mot_de_passe': 'Mot de passe redéfini par lien',
  'noyau.compte.changement_mot_de_passe': 'Mot de passe changé',
  'noyau.compte.revoquer': 'Compte révoqué',
  'noyau.attribution.creer': 'Rôle attribué',
  'noyau.attribution.fin': 'Fin de rôle',
  'noyau.demande.soumettre': "Demande d'enregistrement reçue",
  'noyau.demande.completer': 'Demande complétée par le demandeur',
};

@Injectable({ providedIn: 'root' })
export class AuditService {
  private readonly http = inject(HttpClient);

  /** GET /audit/evenements : du plus récent au plus ancien. */
  evenements(filtres: FiltresAudit, parPage = 25): Observable<Page<EvenementAudit>> {
    let params = new HttpParams().set('page', filtres.page).set('par_page', parPage);
    for (const cle of ['action', 'du', 'au'] as const) {
      if (filtres[cle]) {
        params = params.set(cle, filtres[cle]);
      }
    }
    return this.http.get<Page<EvenementAudit>>(`${API}/audit/evenements`, { params });
  }

  /** GET /audit/integrite : recalcule la chaîne d'empreintes sur la période. */
  integrite(du: string, au: string): Observable<Integrite> {
    return this.http.get<Integrite>(`${API}/audit/integrite`, { params: { du, au } });
  }
}
