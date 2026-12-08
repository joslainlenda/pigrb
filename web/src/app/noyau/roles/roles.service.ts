import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import type { Permission, Role } from '../../api/types';

const API = '/api/v1/noyau';

@Injectable({ providedIn: 'root' })
export class RolesService {
  private readonly http = inject(HttpClient);

  /** GET /roles : chaque rôle avec les codes de ses permissions. */
  roles(): Observable<Role[]> {
    return this.http.get<Role[]>(`${API}/roles`);
  }

  /** GET /permissions : catalogue par module. */
  permissions(): Observable<Permission[]> {
    return this.http.get<Permission[]>(`${API}/permissions`);
  }
}
