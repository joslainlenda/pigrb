import { Component, ElementRef, computed, inject, input, signal } from '@angular/core';
import { Observable, firstValueFrom } from 'rxjs';
import {
  TableauExport,
  enregistrer,
  lireTableau,
  nomFichier,
  versCsv,
  versXlsx,
} from './export/classeur';
import type { Graphique } from './graphique';
import { Icone } from './icone';

type Format = 'xlsx' | 'csv' | 'png' | 'svg';

const LIBELLES: Record<Format, string> = {
  xlsx: 'Classeur Excel (.xlsx)',
  csv: 'Texte CSV (.csv)',
  png: 'Image PNG',
  svg: 'Image vectorielle SVG',
};

/**
 * Bouton « Exporter » d'un tableau ou d'un graphique. Les données viennent, au choix, du
 * tableau HTML affiché (`tableau`) ou d'une fonction qui charge toute la liste filtrée
 * (`charger`, pour les listes paginées) ; un graphique ajoute les formats image. Tout est
 * produit dans le navigateur, à partir de ce que l'API a déjà renvoyé à l'utilisateur.
 */
@Component({
  selector: 'pg-exporter',
  imports: [Icone],
  host: {
    class: 'exporter',
    '(document:click)': 'fermerSiDehors($event)',
    '(keydown.escape)': 'ouvert.set(false)',
  },
  template: `
    <button
      type="button"
      class="exporter__bouton"
      [class.exporter__bouton--compact]="compact()"
      (click)="ouvert.set(!ouvert())"
      [attr.aria-expanded]="ouvert()"
      [attr.aria-label]="compact() ? 'Exporter : ' + titre() : null"
      [title]="compact() ? 'Exporter' : ''"
      [disabled]="enCours()"
    >
      <pg-icone nom="telecharger" [taille]="compact() ? 15 : 16" />
      @if (!compact()) {
        {{ enCours() ? 'Export…' : 'Exporter' }}
      }
    </button>
    @if (ouvert()) {
      <div class="exporter__menu" role="group" [attr.aria-label]="'Exporter : ' + titre()">
        @for (f of formats(); track f) {
          <button type="button" (click)="exporter(f)">{{ libelles[f] }}</button>
        }
        @if (note(); as n) {
          <p>{{ n }}</p>
        }
      </div>
    }
    @if (erreur(); as e) {
      <span class="exporter__erreur" role="alert">{{ e }}</span>
    }
  `,
})
export class Exporter {
  private readonly hote = inject<ElementRef<HTMLElement>>(ElementRef);

  /** Titre du contenu exporté : nom du fichier, de la feuille Excel et en-tête de l'image. */
  readonly titre = input.required<string>();
  readonly tableau = input<HTMLTableElement>();
  readonly charger = input<() => Observable<TableauExport>>();
  readonly graphique = input<Graphique>();
  /** Bouton réduit à l'icône (têtes de panneaux). */
  readonly compact = input(false);
  /** Précision affichée sous les formats. */
  readonly note = input<string>();

  protected readonly libelles = LIBELLES;
  protected readonly ouvert = signal(false);
  protected readonly enCours = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected readonly formats = computed<Format[]>(() => [
    ...(this.tableau() || this.charger() ? (['xlsx', 'csv'] as const) : []),
    ...(this.graphique() ? (['png', 'svg'] as const) : []),
  ]);

  protected fermerSiDehors(evenement: Event): void {
    if (this.ouvert() && !this.hote.nativeElement.contains(evenement.target as Node)) {
      this.ouvert.set(false);
    }
  }

  protected async exporter(format: Format): Promise<void> {
    this.ouvert.set(false);
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      const fichier = await this.produire(format);
      if (!fichier) {
        throw new Error('vide');
      }
      enregistrer(fichier, nomFichier(this.titre(), format));
    } catch {
      this.erreur.set('L’export n’a pas pu être produit. Réessayez dans un instant.');
    } finally {
      this.enCours.set(false);
    }
  }

  private async produire(format: Format): Promise<Blob | null> {
    if (format === 'png' || format === 'svg') {
      return (await this.graphique()?.image(format, this.titre())) ?? null;
    }
    const donnees = await this.donnees();
    return format === 'xlsx' ? versXlsx(donnees) : versCsv(donnees);
  }

  private async donnees(): Promise<TableauExport> {
    const charger = this.charger();
    if (charger) {
      return firstValueFrom(charger());
    }
    const tableau = this.tableau();
    if (!tableau) {
      throw new Error('aucune donnée');
    }
    return lireTableau(tableau, this.titre());
  }
}
