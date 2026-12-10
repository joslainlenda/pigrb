import { Component, computed, input } from '@angular/core';
import { AVATAR_DEFAUT } from './avatar';

export interface PersonneApercu {
  uuid: string;
  nom_complet: string;
  photo_url: string | null;
}

/**
 * Photos empilées des premières personnes d'un groupe (10 au plus), suivies du nombre restant
 * (« +56 »). Le nom de chaque personne apparaît au survol ; le total est annoncé aux lecteurs
 * d'écran.
 */
@Component({
  selector: 'pg-pile-avatars',
  template: `
    <span class="pile" role="img" [attr.aria-label]="description()">
      @for (p of visibles(); track p.uuid) {
        <img
          class="pile__photo"
          [src]="p.photo_url ?? defaut"
          [title]="p.nom_complet"
          alt=""
          width="26"
          height="26"
          loading="lazy"
        />
      }
      @if (reste() > 0) {
        <span class="pile__reste" [title]="reste() + ' autres agents'">+{{ reste() }}</span>
      }
      @if (total() === 0) {
        <span class="pile__vide">Aucun agent</span>
      }
    </span>
  `,
  styles: `
    .pile {
      display: inline-flex;
      align-items: center;
      vertical-align: middle;
    }
    .pile__photo,
    .pile__reste {
      width: 26px;
      height: 26px;
      border-radius: 50%;
      box-shadow: 0 0 0 2px var(--pg-surface);
      flex: none;
    }
    .pile__photo {
      object-fit: cover;
      background: var(--pg-surface-douce);
    }
    .pile__photo + .pile__photo,
    .pile__photo + .pile__reste {
      margin-left: -8px;
    }
    .pile__photo:hover {
      position: relative;
      z-index: 1;
      transform: translateY(-2px);
      transition: transform 0.12s ease;
    }
    .pile__reste {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 26px;
      width: auto;
      padding: 0 6px;
      border-radius: 13px;
      background: var(--pg-surface-douce);
      color: var(--pg-texte-doux);
      font-size: 11px;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }
    .pile__vide {
      color: var(--pg-texte-doux);
    }
  `,
})
export class PileAvatars {
  /** Personnes présentées, dans l'ordre (le responsable d'abord). */
  readonly personnes = input<readonly PersonneApercu[]>([]);
  /** Effectif total du groupe : la différence s'affiche en « +N ». */
  readonly total = input(0);
  readonly maximum = input(10);

  protected readonly defaut = AVATAR_DEFAUT;
  protected readonly visibles = computed(() => this.personnes().slice(0, this.maximum()));
  protected readonly reste = computed(() => Math.max(0, this.total() - this.visibles().length));
  protected readonly description = computed(() => {
    const total = this.total();
    const noms = this.visibles()
      .slice(0, 3)
      .map((p) => p.nom_complet)
      .join(', ');
    return `${total} agent${total > 1 ? 's' : ''}${noms ? `, dont ${noms}` : ''}`;
  });
}
