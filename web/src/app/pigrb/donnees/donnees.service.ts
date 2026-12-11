import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type {
  ActionJeu,
  CatalogueDonnees,
  CelluleDonnees,
  IndicateursDonnees,
  JeuDonnees,
  JeuDonneesModification,
  JeuDonneesSaisie,
  ListeJeux,
  StatutJeu,
  TableauDonnees,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export interface Annees {
  debut: number;
  fin: number;
}

function siVersion(version: number): { 'If-Match': string } {
  return { 'If-Match': `"${version}"` };
}

/** Données économiques (contrat pigrb.openapi.yaml, étape 5e). */
@Injectable({ providedIn: 'root' })
export class DonneesService {
  private readonly http = inject(HttpClient);

  catalogue(): Observable<CatalogueDonnees> {
    return this.http.get<CatalogueDonnees>(`${API}/donnees/catalogue`);
  }

  tableau(annees: Annees, domaine = ''): Observable<TableauDonnees> {
    let params = new HttpParams().set('debut', annees.debut).set('fin', annees.fin);
    if (domaine) {
      params = params.set('domaine', domaine);
    }
    return this.http.get<TableauDonnees>(`${API}/donnees`, { params });
  }

  cellule(variable: string, periode: string): Observable<CelluleDonnees> {
    return this.http.get<CelluleDonnees>(`${API}/donnees/${variable}/${periode}`);
  }

  arbitrer(
    variable: string,
    periode: string,
    observation_uuid: string,
    justification: string,
  ): Observable<CelluleDonnees> {
    return this.http.put<CelluleDonnees>(`${API}/donnees/${variable}/${periode}/arbitrage`, {
      observation_uuid,
      justification,
    });
  }

  indicateurs(annees: Annees): Observable<IndicateursDonnees> {
    const params = new HttpParams().set('debut', annees.debut).set('fin', annees.fin);
    return this.http.get<IndicateursDonnees>(`${API}/indicateurs`, { params });
  }

  jeux(statut: StatutJeu | '', page: number, parPage = 25): Observable<ListeJeux> {
    let params = new HttpParams().set('page', page).set('par_page', parPage);
    if (statut) {
      params = params.set('statut', statut);
    }
    return this.http.get<ListeJeux>(`${API}/jeux-donnees`, { params });
  }

  lireJeu(uuid: string): Observable<JeuDonnees> {
    return this.http.get<JeuDonnees>(`${API}/jeux-donnees/${uuid}`);
  }

  creerJeu(saisie: JeuDonneesSaisie): Observable<JeuDonnees> {
    return this.http.post<JeuDonnees>(`${API}/jeux-donnees`, saisie);
  }

  modifierJeu(jeu: JeuDonnees, modification: JeuDonneesModification): Observable<JeuDonnees> {
    return this.http.patch<JeuDonnees>(`${API}/jeux-donnees/${jeu.uuid}`, modification, {
      headers: siVersion(jeu.version),
    });
  }

  supprimerJeu(jeu: JeuDonnees): Observable<void> {
    return this.http.delete<void>(`${API}/jeux-donnees/${jeu.uuid}`);
  }

  importer(jeu: JeuDonnees, fichier: File, remplacer: boolean): Observable<JeuDonnees> {
    const corps = new FormData();
    corps.append('fichier', fichier);
    corps.append('remplacer', remplacer ? '1' : '0');
    return this.http.post<JeuDonnees>(`${API}/jeux-donnees/${jeu.uuid}/import`, corps, {
      headers: siVersion(jeu.version),
    });
  }

  transition(jeu: JeuDonnees, action: ActionJeu, motif = ''): Observable<JeuDonnees> {
    return this.http.post<JeuDonnees>(
      `${API}/jeux-donnees/${jeu.uuid}/transitions`,
      motif ? { action, motif } : { action },
      { headers: siVersion(jeu.version) },
    );
  }
}
