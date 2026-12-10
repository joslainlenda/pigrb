import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { Statistiques } from '../../api/types';

/** GET /statistiques : rubriques limitées aux permissions et au périmètre du compte. */
@Injectable({ providedIn: 'root' })
export class StatistiquesService {
  private readonly http = inject(HttpClient);

  lire(): Observable<Statistiques> {
    return this.http.get<Statistiques>('/api/v1/noyau/statistiques');
  }
}
