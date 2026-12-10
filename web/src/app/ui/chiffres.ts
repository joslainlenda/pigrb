import { Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';

/** Un compteur : libellé, valeur, précision facultative, lien facultatif, ton d'alerte facultatif. */
export interface Chiffre {
  libelle: string;
  valeur: number | null | undefined;
  detail?: string;
  lien?: string;
  parametres?: Record<string, string>;
  ton?: 'alerte';
}

/** Bandeau de compteurs, en tête d'une liste ou dans le tableau de bord. */
@Component({
  selector: 'pg-chiffres',
  imports: [RouterLink],
  template: `
    <ul class="chiffres" [attr.aria-label]="titre()">
      @for (c of chiffres(); track c.libelle) {
        <li class="chiffre" [class.chiffre--alerte]="c.ton === 'alerte' && !!c.valeur">
          @if (c.lien) {
            <a class="chiffre__lien" [routerLink]="c.lien" [queryParams]="c.parametres ?? null">
              <span class="chiffre__libelle">{{ c.libelle }}</span>
              <span class="chiffre__valeur">{{ format(c.valeur) }}</span>
              @if (c.detail) {
                <span class="chiffre__detail">{{ c.detail }}</span>
              }
            </a>
          } @else {
            <span class="chiffre__libelle">{{ c.libelle }}</span>
            <span class="chiffre__valeur">{{ format(c.valeur) }}</span>
            @if (c.detail) {
              <span class="chiffre__detail">{{ c.detail }}</span>
            }
          }
        </li>
      }
    </ul>
  `,
  styles: `
    :host {
      display: block;
    }
    .chiffres {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
      gap: 10px;
      margin: 0;
      padding: 0;
      list-style: none;
    }
    .chiffre,
    .chiffre__lien {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    .chiffre {
      padding: 10px 12px;
      border: 1px solid var(--pg-ligne);
      border-radius: 10px;
      background: var(--pg-surface);
    }
    .chiffre__lien {
      color: inherit;
      text-decoration: none;
    }
    .chiffre:has(.chiffre__lien:hover) {
      background: var(--pg-survol);
    }
    .chiffre__libelle {
      font-size: 13.5px;
      color: var(--pg-texte-doux);
    }
    .chiffre__valeur {
      font-size: 23px;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      color: var(--pg-texte-fort);
    }
    .chiffre__detail {
      font-size: 13px;
      color: var(--pg-texte-doux);
    }
    .chiffre--alerte {
      border-color: var(--pg-alerte);
      background: var(--pg-alerte-fond);

      .chiffre__valeur {
        color: var(--pg-alerte);
      }
    }
  `,
})
export class Chiffres {
  readonly chiffres = input.required<Chiffre[]>();
  readonly titre = input('Chiffres clés');

  private static readonly NOMBRE = new Intl.NumberFormat('fr-FR');

  protected format(valeur: number | null | undefined): string {
    return valeur === null || valeur === undefined ? '—' : Chiffres.NOMBRE.format(valeur);
  }
}
