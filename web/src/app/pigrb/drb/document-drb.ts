import { Component, ElementRef, computed, input, viewChild } from '@angular/core';
import type { DocumentDrb } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Exporter } from '../../ui/exporter';
import { rangClasse } from '../evaluation/libelles';
import { LIBELLES_STATUT_MESURE_RISQUE } from '../mesures/libelles';
import { LIBELLES_TENDANCE, nombre } from './libelles';

/**
 * Document figé d'une DRB, tel qu'il a été produit : rien n'est recalculé ici. Sert à l'onglet
 * « Document » et à la page imprimable. Les classes viennent du document (méthode appliquée).
 */
@Component({
  selector: 'pg-document-drb',
  imports: [Exporter],
  templateUrl: './document-drb.html',
  styleUrl: './document-drb.scss',
})
export class DocumentDrbVue {
  readonly contenu = input.required<DocumentDrb>();

  protected readonly nombre = nombre;
  protected readonly tendances = LIBELLES_TENDANCE;
  protected readonly statutsMesure: Record<string, string> = LIBELLES_STATUT_MESURE_RISQUE;
  protected readonly refTRisques = viewChild<ElementRef<HTMLTableElement>>('tRisques');

  protected readonly libelleCritere = computed(() => {
    const m = new Map<string, string>();
    for (const c of this.contenu().criteres) {
      m.set(c.code, c.libelle);
    }
    return m;
  });

  protected rang(code: string | null | undefined): number {
    return rangClasse(code, this.contenu().par_classe);
  }

  protected libelleClasse(code: string | null | undefined): string {
    return this.contenu().par_classe.find((c) => c.code === code)?.libelle ?? code ?? 'Non évalué';
  }

  protected criteres(codes: string[]): string {
    return codes.map((c) => this.libelleCritere().get(c) ?? c).join(', ');
  }

  protected heure(iso: string): string {
    return HEURE_KINSHASA.format(new Date(iso));
  }
}
