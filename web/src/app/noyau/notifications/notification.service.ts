import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { Notification } from '../../api/types';

const API = '/api/v1/noyau/notifications';

/** Notifications du compte connecté (contrat noyau.openapi.yaml). */
@Injectable({ providedIn: 'root' })
export class NotificationService {
  private readonly http = inject(HttpClient);

  lister(nonLues = false): Observable<Notification[]> {
    const params = nonLues ? new HttpParams().set('non_lues', 1) : undefined;
    return this.http.get<Notification[]>(API, { params });
  }

  marquerLue(uuid: string): Observable<void> {
    return this.http.put<void>(`${API}/${uuid}/lue`, {});
  }

  toutMarquerLu(): Observable<void> {
    return this.http.put<void>(`${API}/lues`, {});
  }
}
