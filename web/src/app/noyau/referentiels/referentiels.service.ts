import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { ValeurReferentiel } from '../../api/types';

export const TABLES_REFERENTIELS = [
  { table: 'grade', libelle: 'Grades' },
  { table: 'niveau_etudes', libelle: "Niveaux d'études" },
  { table: 'position_administrative', libelle: 'Positions administratives' },
  { table: 'etat_civil', libelle: 'États civils' },
  { table: 'banque', libelle: 'Banques' },
  { table: 'type_element_remuneration', libelle: 'Éléments de rémunération' },
] as const;

export type TableReferentiel = (typeof TABLES_REFERENTIELS)[number]['table'];

@Injectable({ providedIn: 'root' })
export class ReferentielsService {
  private readonly http = inject(HttpClient);

  /** GET /api/v1/noyau/referentiels/{table} */
  valeurs(table: TableReferentiel): Observable<ValeurReferentiel[]> {
    return this.http.get<ValeurReferentiel[]>(`/api/v1/noyau/referentiels/${table}`);
  }
}
