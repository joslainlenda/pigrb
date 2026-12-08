import { Component, computed, inject, input } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink, RouterLinkActive } from '@angular/router';
import type { ValeurReferentiel } from '../../api/types';
import { Icone } from '../../ui/icone';
import { ReferentielsService, TABLES_REFERENTIELS, TableReferentiel } from './referentiels.service';

const LIBELLES_ATTRIBUTS: Record<string, string> = {
  responsable_structure: 'Responsable de structure',
  exige_conjoint: 'Conjoint demandé',
  code_swift: 'Code SWIFT',
  question: 'Question posée',
  exige_compte: 'Versé sur un compte bancaire',
};

/** Consultation des six référentiels (exemple complet de l'itération 0 : route, test, écran). */
@Component({
  selector: 'pg-referentiels-page',
  imports: [RouterLink, RouterLinkActive, Icone],
  templateUrl: './referentiels-page.html',
  styleUrl: './referentiels-page.scss',
})
export class ReferentielsPage {
  private readonly service = inject(ReferentielsService);

  /** Paramètre de route « :table », lié par withComponentInputBinding. */
  readonly table = input<TableReferentiel>('grade');

  protected readonly tables = TABLES_REFERENTIELS;

  protected readonly titre = computed(
    () => TABLES_REFERENTIELS.find((t) => t.table === this.table())?.libelle ?? 'Référentiel',
  );

  protected readonly valeurs = rxResource({
    params: () => this.table(),
    stream: ({ params }) => this.service.valeurs(params),
  });

  protected attributs(valeur: ValeurReferentiel): string {
    return Object.entries(valeur.attributs ?? {})
      .filter(([, v]) => v !== null && v !== false && v !== '')
      .map(([cle, v]) =>
        v === true ? (LIBELLES_ATTRIBUTS[cle] ?? cle) : `${LIBELLES_ATTRIBUTS[cle] ?? cle} : ${v}`,
      )
      .join(' · ');
  }
}
