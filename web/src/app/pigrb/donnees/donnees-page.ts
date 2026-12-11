import { Component, ElementRef, computed, inject, signal, viewChild } from '@angular/core';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme } from '../../api/probleme';
import type {
  CelluleDonnees,
  IndicateursDonnees,
  ResultatCalcul,
  StatutDonneeRetenue,
  TableauDonnees,
} from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Exporter } from '../../ui/exporter';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { Annees, DonneesService } from './donnees.service';
import { LIBELLES_NATURE, LIBELLES_RETENUE, REPERES_NATURE, nombre } from './libelles';

type Vue = 'retenues' | 'indicateurs';
type Cellule = TableauDonnees['lignes'][number]['cellules'][number];

const ANNEE = new Date().getFullYear();

/** Valeur d'un indicateur calculé, null s'il n'est pas calculable (jamais zéro). */
export function valeurNumerique(r: ResultatCalcul | undefined): number | null {
  if (!r || r.statut !== 'CALCULE' || r.valeur === null) {
    return null;
  }
  const n = Number(r.valeur);
  return Number.isFinite(n) ? n : null;
}

/**
 * Données économiques : tableau annuel des données retenues (avec l'arbitrage des sources
 * divergentes) et indicateurs dérivés. Les valeurs et leurs statuts viennent de l'API.
 */
@Component({
  selector: 'pg-donnees-page',
  imports: [FormsModule, ReactiveFormsModule, RouterLink, Exporter, Icone, Graphique],
  templateUrl: './donnees-page.html',
  styleUrl: './donnees.scss',
})
export class DonneesPage {
  private readonly service = inject(DonneesService);

  protected readonly nombre = nombre;
  protected readonly valeurNumerique = valeurNumerique;
  protected readonly libellesRetenue = LIBELLES_RETENUE;
  protected readonly libellesNature = LIBELLES_NATURE;
  protected readonly reperes = REPERES_NATURE;
  protected readonly anneesPossibles = Array.from({ length: 31 }, (_, i) => ANNEE + 5 - i);

  protected readonly vue = signal<Vue>('retenues');

  protected readonly refTRetenues = viewChild<ElementRef<HTMLTableElement>>('tRetenues');
  protected readonly refTIndicateurs = viewChild<ElementRef<HTMLTableElement>>('tIndicateurs');
  protected readonly refGrIndicateurs = viewChild<Graphique>('grIndicateurs');
  protected readonly debut = signal(ANNEE - 7);
  protected readonly fin = signal(ANNEE);
  private readonly annees = computed<Annees>(() => ({
    debut: Math.min(this.debut(), this.fin()),
    fin: Math.max(this.debut(), this.fin()),
  }));

  protected readonly tableau = rxResource({
    params: () => this.annees(),
    stream: ({ params }) => this.service.tableau(params),
  });
  protected readonly indicateurs = rxResource({
    params: () => (this.vue() === 'indicateurs' ? this.annees() : undefined),
    stream: ({ params }) => this.service.indicateurs(params),
  });

  // --- Cellule ouverte et arbitrage ---
  protected readonly ouverte = signal<{ variable: string; periode: string } | null>(null);
  protected readonly cellule = rxResource({
    params: () => this.ouverte() ?? undefined,
    stream: ({ params }) => this.service.cellule(params.variable, params.periode),
  });
  protected readonly choix = signal('');
  protected readonly justification = new FormControl('', { nonNullable: true });
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly annonce = signal<string | null>(null);

  protected ouvrir(variable: string, c: Cellule): void {
    const deja = this.ouverte();
    if (deja?.variable === variable && deja.periode === c.periode) {
      this.ouverte.set(null);
      return;
    }
    this.ouverte.set({ variable, periode: c.periode });
    this.choix.set('');
    this.justification.reset('');
    this.erreur.set(null);
    this.annonce.set(null);
  }

  protected estOuverte(variable: string, periode: string): boolean {
    const o = this.ouverte();
    return o?.variable === variable && o.periode === periode;
  }

  protected arbitrer(c: CelluleDonnees): void {
    const justification = this.justification.value.trim();
    if (!this.choix()) {
      this.erreur.set('Choisissez la valeur à retenir.');
      return;
    }
    if (justification.length < 5) {
      this.erreur.set('La justification est obligatoire (5 caractères au moins).');
      return;
    }
    this.envoi.set(true);
    this.erreur.set(null);
    this.service.arbitrer(c.variable.code, c.periode, this.choix(), justification).subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.cellule.set(nouvelle);
        this.annonce.set(
          `Valeur retenue pour « ${nouvelle.variable.libelle} » ${nouvelle.periode}.`,
        );
        this.tableau.reload();
        this.indicateurs.reload();
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'L’arbitrage n’a pas pu être enregistré.'),
        );
      },
    });
  }

  protected titreCellule(c: Cellule): string {
    const parts = [this.libellesRetenue[c.statut]];
    if (c.nature) {
      parts.push(this.libellesNature[c.nature]);
    }
    if (c.source) {
      parts.push(`source ${c.source}`);
    }
    if (c.nombre_sources > 1) {
      parts.push(`${c.nombre_sources} valeurs validées`);
    }
    return parts.join(' · ');
  }

  protected statutCellule(s: StatutDonneeRetenue): string {
    return s.toLowerCase().replace('_', '-');
  }

  protected heure(iso: string): string {
    return HEURE_KINSHASA.format(new Date(iso));
  }

  // --- Indicateurs ---
  protected valeurIndicateur(i: IndicateursDonnees, code: string, periode: string) {
    return i.annees.find((a) => a.periode === periode)?.valeurs[code];
  }

  /** Croissance et inflation (même unité, %), avec la légende ; les données sont aussi en tableau. */
  protected readonly graphique = computed<((c: Couleurs) => OptionsGraphique) | null>(() => {
    const i = this.indicateurs.value();
    if (!i) {
      return null;
    }
    const series = ['croissance_reelle', 'inflation_moyenne']
      .map((code) => i.indicateurs.find((x) => x.code === code))
      .filter((x) => x !== undefined);
    if (!series.length) {
      return null;
    }
    const periodes = i.annees.map((a) => a.periode);
    return (c: Couleurs): OptionsGraphique => ({
      textStyle: { fontFamily: c.police },
      grid: { left: 44, right: 16, top: 36, bottom: 28 },
      tooltip: {
        trigger: 'axis',
        backgroundColor: c.surface,
        borderColor: c.bordure,
        textStyle: { color: c.texte, fontFamily: c.police, fontSize: 13 },
        valueFormatter: (v) => (typeof v === 'number' ? `${nombre(v)} %` : 'non calculable'),
      },
      xAxis: {
        type: 'category',
        data: periodes,
        axisLine: { lineStyle: { color: c.bordure } },
        axisTick: { show: false },
        axisLabel: { color: c.texteDoux },
      },
      yAxis: {
        type: 'value',
        axisLabel: { color: c.texteDoux, formatter: (v: number) => `${nombre(v)} %` },
        splitLine: { lineStyle: { color: c.ligne } },
      },
      series: series.map((ind, n) => ({
        name: ind.libelle,
        type: 'line' as const,
        data: i.annees.map((a) => valeurNumerique(a.valeurs[ind.code])),
        connectNulls: false,
        symbolSize: 8,
        lineStyle: { width: 2 },
        itemStyle: { color: c.series[n] },
      })),
    });
  });

  protected readonly legende = computed(() => {
    const i = this.indicateurs.value();
    return ['croissance_reelle', 'inflation_moyenne']
      .map((code, n) => ({ n, ind: i?.indicateurs.find((x) => x.code === code) }))
      .filter((x) => x.ind !== undefined);
  });
}
