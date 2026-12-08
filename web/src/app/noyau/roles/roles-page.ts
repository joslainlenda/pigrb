import { Component, computed, inject } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { forkJoin } from 'rxjs';
import type { Permission, Role } from '../../api/types';
import { Icone } from '../../ui/icone';
import { RolesService } from './roles.service';

/** Rôles du noyau et leurs permissions, en lecture : la définition des rôles viendra plus tard. */
@Component({
  selector: 'pg-roles-page',
  imports: [Icone],
  templateUrl: './roles-page.html',
  styles: `
    .liste {
      margin-top: 8px;
    }
    .matrice th[scope='col'] {
      text-align: center;
      white-space: normal;
      min-width: 92px;
      line-height: 1.3;
    }
    .matrice td.case {
      text-align: center;
    }
    .accorde {
      display: inline-grid;
      place-items: center;
      width: 22px;
      height: 22px;
      border-radius: 6px;
      background: var(--pg-succes-fond);
      color: var(--pg-succes);
    }
    .module td {
      height: 40px;
      font-size: 13px;
      font-weight: 600;
      color: var(--pg-texte-doux);
      background: var(--pg-surface-douce);
    }
    .matrice th.titre {
      text-align: left;
    }
    .permission {
      padding: 8px 16px;
      color: var(--pg-texte);
      font-size: 14px;
      font-weight: 500;
      white-space: normal;
      padding-left: 20px;
    }
    .permission small {
      display: block;
      color: var(--pg-texte-pale);
      font-size: 12px;
    }
    .badge {
      margin-left: 6px;
      background: var(--pg-alerte-fond);
      color: var(--pg-alerte);
    }
    .legende {
      margin: 12px 20px 24px;
      font-size: 13px;
      color: var(--pg-texte-doux);
    }
  `,
})
export class RolesPage {
  private readonly service = inject(RolesService);

  protected readonly donnees = rxResource({
    stream: () =>
      forkJoin({ roles: this.service.roles(), permissions: this.service.permissions() }),
  });

  protected readonly roles = computed<Role[]>(() => this.donnees.value()?.roles ?? []);

  /** Permissions regroupées par module, dans l'ordre du catalogue. */
  protected readonly modules = computed(() => {
    const groupes = new Map<string, Permission[]>();
    for (const p of this.donnees.value()?.permissions ?? []) {
      const module = p.module ?? '';
      groupes.set(module, [...(groupes.get(module) ?? []), p]);
    }
    return [...groupes].map(([code, permissions]) => ({ code, permissions }));
  });

  private readonly accordees = computed(
    () => new Map(this.roles().map((r) => [r.code ?? '', new Set(r.permissions ?? [])] as const)),
  );

  protected accorde(role: Role, permission: Permission): boolean {
    return (
      this.accordees()
        .get(role.code ?? '')
        ?.has(permission.code ?? '') ?? false
    );
  }
}
