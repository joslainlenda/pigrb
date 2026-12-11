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
import {
  GridComponent,
  LegendComponent,
  MarkLineComponent,
  TooltipComponent,
} from 'echarts/components';
import { type ComposeOption, type ECharts, init, use } from 'echarts/core';
import type {
  BarSeriesOption,
  GaugeSeriesOption,
  LineSeriesOption,
  PieSeriesOption,
} from 'echarts/charts';
import type {
  GridComponentOption,
  LegendComponentOption,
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
  LegendComponent,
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
  | LegendComponentOption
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

  /**
   * Image du graphique, titre en tête, sur le fond du thème courant. Le PNG est rendu au double
   * de la taille affichée. Null tant que le graphique n'est pas dessiné.
   */
  async image(format: 'svg' | 'png', titre = ''): Promise<Blob | null> {
    if (!this.instance) {
      return null;
    }
    const c = lireCouleurs();
    const largeur = this.instance.getWidth();
    const hauteurAffichee = this.instance.getHeight();
    // À l'écran, la légende est en HTML à côté du graphique : l'image porte la sienne, dessinée
    // sous le tracé le temps du rendu (plusieurs séries ou anneau), puis le graphique est rétabli.
    const base = this.options()(c);
    const series = (Array.isArray(base.series) ? base.series : [base.series]).filter(Boolean);
    const legende = series.length > 1 || series.some((x) => x?.type === 'pie');
    const ajout = legende ? 36 : 0;
    let interieur: string;
    try {
      if (legende) {
        const grille = base.grid && !Array.isArray(base.grid) ? base.grid : null;
        const bas = typeof grille?.bottom === 'number' ? grille.bottom : 28;
        this.instance.resize({ height: hauteurAffichee + ajout, silent: true });
        // Un anneau garde sa taille et sa place : centre et rayons passent en pixels.
        const enPixels = (r: unknown) =>
          typeof r === 'string' && r.endsWith('%')
            ? ((parseFloat(r) / 100) * Math.min(largeur, hauteurAffichee)) / 2
            : r;
        const seriesImage = series.map((x) =>
          x?.type === 'pie'
            ? {
                ...x,
                center: ['50%', hauteurAffichee / 2],
                radius: Array.isArray(x.radius) ? x.radius.map(enPixels) : enPixels(x.radius),
              }
            : x,
        );
        this.instance.setOption(
          {
            ...base,
            animation: false,
            series: seriesImage,
            ...(grille ? { grid: { ...grille, bottom: bas + ajout } } : {}),
            legend: {
              show: true,
              bottom: 6,
              icon: 'roundRect',
              itemWidth: 12,
              itemHeight: 8,
              textStyle: { color: c.texteDoux, fontFamily: c.police, fontSize: 12 },
            },
          },
          { notMerge: true },
        );
      }
      interieur = this.instance.renderToSVGString();
    } finally {
      if (legende) {
        this.instance.resize({ height: hauteurAffichee, silent: true });
        this.dessiner();
      }
    }
    const hauteur = hauteurAffichee + ajout;
    const marge = 16;
    const tete = titre ? 32 : 0;
    const L = largeur + 2 * marge;
    const H = hauteur + tete + 2 * marge;
    const echapper = (t: string) =>
      t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const svg =
      `<svg xmlns="http://www.w3.org/2000/svg" width="${L}" height="${H}" viewBox="0 0 ${L} ${H}">` +
      `<rect width="100%" height="100%" fill="${c.surface}"/>` +
      (titre
        ? `<text x="${marge}" y="${marge + 18}" font-family="${echapper(c.police)}" font-size="15" font-weight="600" fill="${c.texteFort}">${echapper(titre)}</text>`
        : '') +
      `<g transform="translate(${marge} ${marge + tete})">${interieur}</g></svg>`;
    const vectoriel = new Blob([svg], { type: 'image/svg+xml;charset=utf-8' });
    if (format === 'svg') {
      return vectoriel;
    }
    const url = URL.createObjectURL(vectoriel);
    try {
      const img = new Image();
      img.src = url;
      await img.decode();
      const toile = document.createElement('canvas');
      toile.width = L * 2;
      toile.height = H * 2;
      const ctx = toile.getContext('2d');
      if (!ctx) {
        return null;
      }
      ctx.scale(2, 2);
      ctx.drawImage(img, 0, 0, L, H);
      return await new Promise<Blob | null>((ok) => toile.toBlob(ok, 'image/png'));
    } finally {
      URL.revokeObjectURL(url);
    }
  }

  private dessiner(): void {
    this.instance?.setOption(this.options()(lireCouleurs()), { notMerge: true });
  }
}
