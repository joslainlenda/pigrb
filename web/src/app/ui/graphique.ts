import {
  Component,
  DestroyRef,
  ElementRef,
  afterNextRender,
  effect,
  inject,
  input,
  signal,
} from '@angular/core';
import { BarChart, GaugeChart, LineChart, PieChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { type ComposeOption, type ECharts, init, use } from 'echarts/core';
import type {
  BarSeriesOption,
  GaugeSeriesOption,
  LineSeriesOption,
  PieSeriesOption,
} from 'echarts/charts';
import type {
  GridComponentOption,
  MarkLineComponentOption,
  TooltipComponentOption,
} from 'echarts/components';
import { SVGRenderer } from 'echarts/renderers';

// Seuls les modules utilisés sont embarqués (Apache ECharts, licence Apache 2.0).
use([
  BarChart,
  LineChart,
  PieChart,
  GaugeChart,
  GridComponent,
  MarkLineComponent,
  TooltipComponent,
  SVGRenderer,
]);

export type OptionsGraphique = ComposeOption<
  | BarSeriesOption
  | LineSeriesOption
  | PieSeriesOption
  | GaugeSeriesOption
  | GridComponentOption
  | MarkLineComponentOption
  | TooltipComponentOption
>;

/** Couleurs du thème courant, lues dans les jetons de styles.scss. */
export interface Couleurs {
  series: string[];
  /** Rampe des classes de criticité, de la plus faible à la plus haute (4 marches). */
  criticite: string[];
  texte: string;
  texteFort: string;
  texteDoux: string;
  textePale: string;
  ligne: string;
  bordure: string;
  bordureForte: string;
  alerte: string;
  surface: string;
  surfaceDouce: string;
  police: string;
}

export const POLICE = "'Inter Variable', Inter, system-ui, sans-serif";

function lireCouleurs(): Couleurs {
  const style = getComputedStyle(document.documentElement);
  const jeton = (nom: string, defaut: string) => style.getPropertyValue(nom).trim() || defaut;
  return {
    series: [1, 2, 3, 4, 5].map((i) => jeton(`--pg-serie-${i}`, '#006e9e')),
    criticite: [1, 2, 3, 4].map((i) => jeton(`--pg-criticite-${i}`, '#e2702f')),
    texte: jeton('--pg-texte', '#18181b'),
    texteFort: jeton('--pg-texte-fort', '#09090b'),
    texteDoux: jeton('--pg-texte-doux', '#52525b'),
    textePale: jeton('--pg-texte-pale', '#71717a'),
    ligne: jeton('--pg-ligne', '#ecedef'),
    bordure: jeton('--pg-bordure', '#e4e4e7'),
    bordureForte: jeton('--pg-bordure-forte', '#a1a1aa'),
    alerte: jeton('--pg-alerte', '#b45309'),
    surface: jeton('--pg-surface', '#ffffff'),
    surfaceDouce: jeton('--pg-surface-douce', '#f4f4f5'),
    police: POLICE,
  };
}

/**
 * Graphique Apache ECharts (rendu SVG, sans service externe). Les options sont calculées à partir
 * des couleurs du thème, et recalculées au passage clair ↔ sombre. Le graphique est décoratif pour
 * les lecteurs d'écran : la page fournit toujours les mêmes données en texte ou en tableau.
 */
@Component({
  selector: 'pg-graphique',
  template: '',
  host: { 'aria-hidden': 'true', '[style.height.px]': 'hauteur()', style: 'display: block' },
})
export class Graphique {
  readonly options = input.required<(c: Couleurs) => OptionsGraphique>();
  readonly hauteur = input(220);

  private readonly hote = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly theme = signal(0);
  private instance: ECharts | null = null;

  constructor() {
    const detruire = inject(DestroyRef);
    afterNextRender(() => {
      this.instance = init(this.hote.nativeElement, undefined, { renderer: 'svg' });
      this.dessiner();
      const redimension =
        typeof ResizeObserver === 'undefined'
          ? null
          : new ResizeObserver(() => this.instance?.resize());
      redimension?.observe(this.hote.nativeElement);
      // La coque bascule le thème par l'attribut data-theme de <html>.
      const theme = new MutationObserver(() => this.theme.update((n) => n + 1));
      theme.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme'],
      });
      detruire.onDestroy(() => {
        redimension?.disconnect();
        theme.disconnect();
        this.instance?.dispose();
      });
    });
    effect(() => {
      this.theme();
      this.options();
      this.dessiner();
    });
  }

  private dessiner(): void {
    this.instance?.setOption(this.options()(lireCouleurs()), { notMerge: true });
  }
}
