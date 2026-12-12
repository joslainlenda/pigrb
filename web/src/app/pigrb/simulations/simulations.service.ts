import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type {
  ActionSimulation,
  CatalogueSimulations,
  ListeModeles,
  ListeSimulations,
  ModeleSimulation,
  ModeleSimulationModification,
  ModeleSimulationSaisie,
  Simulation,
  SimulationModification,
  SimulationSaisie,
  StatutSimulation,
  TypeSimulation,
  VersionSimulation,
} from '../../api/types-pigrb';

const API = '/api/v1/pigrb';

export interface FiltresSimulations {
  statut: StatutSimulation | '';
  type: TypeSimulation | '';
}

function siVersion(version: number): { 'If-Match': string } {
  return { 'If-Match': `"${version}"` };
}

/** Modèles de transmission et simulations (contrat pigrb.openapi.yaml, étape 5f). */
@Injectable({ providedIn: 'root' })
export class SimulationsService {
  private readonly http = inject(HttpClient);

  catalogue(): Observable<CatalogueSimulations> {
    return this.http.get<CatalogueSimulations>(`${API}/simulations/catalogue`);
  }

  // --- Modèles ---
  modeles(): Observable<ListeModeles> {
    return this.http.get<ListeModeles>(`${API}/modeles-simulation`);
  }

  lireModele(uuid: string): Observable<ModeleSimulation> {
    return this.http.get<ModeleSimulation>(`${API}/modeles-simulation/${uuid}`);
  }

  creerModele(saisie: ModeleSimulationSaisie): Observable<ModeleSimulation> {
    return this.http.post<ModeleSimulation>(`${API}/modeles-simulation`, saisie);
  }

  modifierModele(
    modele: ModeleSimulation,
    modification: ModeleSimulationModification,
  ): Observable<ModeleSimulation> {
    return this.http.patch<ModeleSimulation>(
      `${API}/modeles-simulation/${modele.uuid}`,
      modification,
      { headers: siVersion(modele.version) },
    );
  }

  // --- Simulations ---
  lister(filtres: FiltresSimulations, page: number, parPage = 25): Observable<ListeSimulations> {
    let params = new HttpParams().set('page', page).set('par_page', parPage);
    if (filtres.statut) {
      params = params.set('statut', filtres.statut);
    }
    if (filtres.type) {
      params = params.set('type', filtres.type);
    }
    return this.http.get<ListeSimulations>(`${API}/simulations`, { params });
  }

  lire(uuid: string): Observable<Simulation> {
    return this.http.get<Simulation>(`${API}/simulations/${uuid}`);
  }

  creer(saisie: SimulationSaisie): Observable<Simulation> {
    return this.http.post<Simulation>(`${API}/simulations`, saisie);
  }

  modifier(simulation: Simulation, modification: SimulationModification): Observable<Simulation> {
    return this.http.patch<Simulation>(`${API}/simulations/${simulation.uuid}`, modification, {
      headers: siVersion(simulation.version),
    });
  }

  supprimer(simulation: Simulation): Observable<void> {
    return this.http.delete<void>(`${API}/simulations/${simulation.uuid}`);
  }

  executer(simulation: Simulation): Observable<Simulation> {
    return this.http.post<Simulation>(
      `${API}/simulations/${simulation.uuid}/executions`,
      {},
      { headers: siVersion(simulation.version) },
    );
  }

  transition(simulation: Simulation, action: ActionSimulation, motif = ''): Observable<Simulation> {
    return this.http.post<Simulation>(
      `${API}/simulations/${simulation.uuid}/transitions`,
      motif ? { action, motif } : { action },
      { headers: siVersion(simulation.version) },
    );
  }

  version(uuid: string, numero: number): Observable<VersionSimulation> {
    return this.http.get<VersionSimulation>(`${API}/simulations/${uuid}/versions/${numero}`);
  }
}
