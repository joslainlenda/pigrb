import { Component, computed, inject, input } from '@angular/core';
import { Chiffres } from '../../ui/chiffres';
import { rxResource } from '../../ui/ressource';
import { Rubrique, chiffresRubrique } from './rubriques';
import { StatistiquesService } from './statistiques.service';

/** Compteurs d'une rubrique en tête de sa liste ; rien ne s'affiche si les chiffres manquent. */
@Component({
  selector: 'pg-bandeau-statistiques',
  imports: [Chiffres],
  template: `
    @if (chiffres(); as c) {
      <pg-chiffres [chiffres]="sansLien(c)" [titre]="titre()" />
    }
  `,
  styles: `
    :host {
      display: block;
      padding: 4px 20px 10px;
    }
    :host:empty {
      display: none;
    }
  `,
})
export class BandeauStatistiques {
  private readonly service = inject(StatistiquesService);

  readonly rubrique = input.required<Rubrique>();
  readonly titre = input('Chiffres clés');

  private readonly stats = rxResource({ stream: () => this.service.lire() });
  protected readonly chiffres = computed(() =>
    chiffresRubrique(this.stats.value(), this.rubrique()),
  );

  /** Sur sa propre liste, un compteur ne renvoie pas vers elle-même. */
  protected sansLien(chiffres: ReturnType<typeof chiffresRubrique> & object) {
    return chiffres.map(({ lien: _lien, ...c }) => c);
  }
}
