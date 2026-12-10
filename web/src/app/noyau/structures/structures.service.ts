import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { Structure } from '../../api/types';

@Injectable({ providedIn: 'root' })
export class StructuresService {
  private readonly http = inject(HttpClient);

  /** GET /structures : arbre DEAMB → divisions → bureaux, avec responsable et effectif. */
  arbre(inclureFermees = false): Observable<Structure> {
    const params = inclureFermees ? new HttpParams().set('inclure_inactives', 'true') : undefined;
    return this.http.get<Structure>('/api/v1/noyau/structures', { params });
  }
}
