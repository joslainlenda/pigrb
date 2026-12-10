import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { Statistiques } from '../../api/types';

/** GET /statistiques : rubriques limitées aux permissions et au périmètre du compte. */
@Injectable({ providedIn: 'root' })
export class StatistiquesService {
  private readonly http = inject(HttpClient);

  /** @param structure division ou bureau (uuid) pour restreindre les rubriques ; le journal reste global */
  lire(structure?: string | null): Observable<Statistiques> {
    const params: Record<string, string> = structure ? { structure } : {};
    return this.http.get<Statistiques>('/api/v1/noyau/statistiques', { params });
  }
}
