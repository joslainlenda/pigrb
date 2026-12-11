import { Component, ElementRef, computed, inject, signal, viewChild } from '@angular/core';
import { Observable, of } from 'rxjs';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import type { Cartographie, ClasseCriticite, LigneCartographie } from '../../api/types-pigrb';
import type { TableauExport } from '../../ui/export/classeur';
import { Exporter } from '../../ui/exporter';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone, NomIcone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { EvaluationService, FiltresCartographie } from '../evaluation/evaluation.service';
import {
  LIBELLES_NIVEAU_IMPACT,
  LIBELLES_NIVEAU_PROBABILITE,
  montant,
  rangClasse,
} from '../evaluation/libelles';
import { LIBELLES_HORIZON, LIBELLES_TENDANCE } from '../registre/libelles';
import { RegistreService } from '../registre/registre.service';

const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

const FILTRES_VIDES: FiltresCartographie = {
  famille: '',
  structure: '',
  horizon: '',
  periode: '',
  classe: '',
};

interface Indicateur {
  cle: string;
  titre: string;
  valeur: string;
  libelle: string;
  icone: NomIcone;
  part: number;
  description: string;
  alerte?: boolean;
}

interface Cellule {
  probabilite: number;
  impact: number;
  score: number;
  classe: string | null;
  rang: number;
  nombre: number;
  libelle: string;
}

/**
 * Cartographie des risques (PIGRB 5b) : risques actifs à fiche validée, chacun avec sa dernière
 * évaluation validée. Matrice 5 × 5 brute ou résiduelle (une cellule filtre le classement),
 * répartitions par classe et par famille, pertes attendues par période, classement multicritère.
 * Chaque graphique est repris en texte (légendes chiffrées, tableaux).
 */
@Component({
  selector: 'pg-cartographie-page',
  imports: [FormsModule, RouterLink, Exporter, Graphique, Icone],
  templateUrl: './cartographie-page.html',
  styleUrls: ['../../ui/tableau-de-bord.scss', './cartographie-page.scss'],
})
export class CartographiePage {
  private readonly service = inject(EvaluationService);
  private readonly registre = inject(RegistreService);

  protected readonly libellesHorizon = LIBELLES_HORIZON;
  protected readonly libellesTendance = LIBELLES_TENDANCE;
  protected readonly montant = montant;

  protected readonly filtres = signal<FiltresCartographie>({ ...FILTRES_VIDES });
  protected readonly vue = signal<'brute' | 'residuelle'>('brute');
  protected readonly cellule = signal<{ probabilite: number; impact: number } | null>(null);
  private readonly rafraichissement = signal(0);

  protected readonly carte = rxResource({
    params: () => ({ filtres: this.filtres(), n: this.rafraichissement() }),
    stream: ({ params }) => this.service.cartographie(params.filtres),
  });
  private readonly nomenclature = rxResource({ stream: () => this.registre.nomenclature() });
  private readonly arbre = rxResource({ stream: () => this.registre.structures() });

  protected readonly familles = computed(() => this.nomenclature.value()?.familles ?? []);
  protected readonly optionsStructures = computed(() => {
    const options: { uuid: string; libelle: string }[] = [];
    for (const division of this.arbre.value()?.enfants ?? []) {
      if (division.uuid) {
        options.push({ uuid: division.uuid, libelle: `${division.code} · ${division.libelle}` });
      }
      for (const bureau of division.enfants ?? []) {
        if (bureau.uuid) {
          options.push({ uuid: bureau.uuid, libelle: `    ${bureau.code} · ${bureau.libelle}` });
        }
      }
    }
    return options;
  });

  protected readonly classes = computed<ClasseCriticite[]>(() => this.carte.value()?.classes ?? []);
  protected readonly filtre = computed(() => Object.values(this.filtres()).some((v) => v !== ''));

  protected readonly indicateurs = computed(() => indicateurs(this.carte.value()));

  // Graphiques et tableaux exportables (repérés dans le gabarit, parfois dans un bloc @if).
  protected readonly refGrClasses = viewChild<Graphique>('grClasses');
  protected readonly refGrFamilles = viewChild<Graphique>('grFamilles');
  protected readonly refGrPertes = viewChild<Graphique>('grPertes');
  protected readonly refTRepartition = viewChild<ElementRef<HTMLTableElement>>('tRepartition');
  protected readonly refTFamilles = viewChild<ElementRef<HTMLTableElement>>('tFamilles');
  protected readonly refTPertes = viewChild<ElementRef<HTMLTableElement>>('tPertes');
  protected readonly refTClassement = viewChild<ElementRef<HTMLTableElement>>('tClassement');

  /** Matrice à plat : une ligne par case, avec le nombre de risques de la vue affichée. */
  protected readonly exportMatrice = (): Observable<TableauExport> =>
    of({
      titre: `Matrice de criticité ${this.vue() === 'brute' ? 'brute' : 'résiduelle'}`,
      colonnes: [
        'Probabilité',
        'Niveau de probabilité',
        'Impact',
        "Niveau d'impact",
        'Score',
        'Classe',
        'Risques',
      ],
      lignes: this.matrice()
        .flat()
        .map((m) => [
          m.probabilite,
          this.niveauProbabilite(m.probabilite),
          m.impact,
          this.niveauImpact(m.impact),
          m.score,
          m.libelle,
          m.nombre,
        ]),
    });

  /** Lignes de la matrice, probabilité 5 en haut, impact 1 à gauche. */
  protected readonly matrice = computed<Cellule[][]>(() => {
    const c = this.carte.value();
    if (!c) {
      return [];
    }
    const residuelle = this.vue() === 'residuelle';
    const lignes: Cellule[][] = [];
    for (let p = 5; p >= 1; p--) {
      lignes.push(
        c.matrice
          .filter((m) => m.probabilite === p)
          .sort((a, b) => a.impact - b.impact)
          .map((m) => ({
            probabilite: m.probabilite,
            impact: m.impact,
            score: m.score,
            classe: m.classe,
            rang: rangClasse(m.classe, c.classes),
            nombre: residuelle ? m.nombre_residuel : m.nombre,
            libelle: c.classes.find((k) => k.code === m.classe)?.libelle ?? '—',
          })),
      );
    }
    return lignes;
  });

  protected readonly risques = computed<LigneCartographie[]>(() => {
    const tous = this.carte.value()?.risques ?? [];
    const choix = this.cellule();
    return choix
      ? tous.filter(
          (r) => r.niveau_probabilite === choix.probabilite && r.niveau_impact === choix.impact,
        )
      : tous;
  });

  protected readonly parClasse = computed(() => {
    const c = this.carte.value();
    if (!c) {
      return [];
    }
    const total = c.indicateurs.evalues;
    return c.par_classe.map((k) => ({
      ...k,
      rang: rangClasse(k.code, c.classes),
      part: total ? Math.round((k.nombre / total) * 1000) / 10 : 0,
    }));
  });
  protected readonly anneauClasses = computed(() => anneau(this.parClasse()));
  protected readonly barresFamilles = computed(() => {
    const c = this.carte.value();
    return c ? barresFamilles(c) : null;
  });
  protected readonly barresPertes = computed(() => {
    const c = this.carte.value();
    return c && c.pertes_par_periode.length ? barresPertes(c) : null;
  });

  protected changer(cle: keyof FiltresCartographie, valeur: string): void {
    this.filtres.update((f) => ({ ...f, [cle]: valeur }));
    this.cellule.set(null);
  }

  protected reinitialiser(): void {
    this.filtres.set({ ...FILTRES_VIDES });
    this.cellule.set(null);
  }

  protected actualiser(): void {
    this.rafraichissement.update((n) => n + 1);
  }

  protected choisir(c: Cellule): void {
    const actuelle = this.cellule();
    this.cellule.set(
      actuelle?.probabilite === c.probabilite && actuelle.impact === c.impact
        ? null
        : { probabilite: c.probabilite, impact: c.impact },
    );
  }

  protected choisie(c: Cellule): boolean {
    const actuelle = this.cellule();
    return actuelle?.probabilite === c.probabilite && actuelle.impact === c.impact;
  }

  protected descriptionCellule(c: Cellule): string {
    const n = c.nombre;
    return (
      `Probabilité ${c.probabilite} (${LIBELLES_NIVEAU_PROBABILITE[c.probabilite]}), ` +
      `impact ${c.impact} (${LIBELLES_NIVEAU_IMPACT[c.impact]}) : score ${c.score}, ` +
      `classe ${c.libelle}, ${n} risque${n > 1 ? 's' : ''}`
    );
  }

  protected niveauProbabilite(n: number): string {
    return LIBELLES_NIVEAU_PROBABILITE[n] ?? '';
  }

  protected niveauImpact(n: number): string {
    return LIBELLES_NIVEAU_IMPACT[n] ?? '';
  }

  protected libelleClasse(code: string | null): string {
    return this.classes().find((c) => c.code === code)?.libelle ?? '—';
  }

  protected rang(code: string | null): number {
    return rangClasse(code, this.classes());
  }

  /** Variation de criticité : une baisse (réduction) s'affiche avec un signe moins. */
  protected variation(v: number | null): string {
    if (v === null) {
      return '—';
    }
    return v === 0 ? '0 %' : `${v > 0 ? '−' : '+'}${NOMBRE.format(Math.abs(v))} %`;
  }

  protected nombre(n: number | null | undefined): string {
    return n === null || n === undefined ? '—' : NOMBRE.format(n);
  }
}

function infobulle(c: Couleurs) {
  return {
    backgroundColor: c.surface,
    borderColor: c.bordure,
    textStyle: { color: c.texte, fontFamily: c.police, fontSize: 13 },
  };
}

function indicateurs(c: Cartographie | undefined): Indicateur[] {
  if (!c) {
    return [];
  }
  const i = c.indicateurs;
  const part = (n: number, total: number) => (total ? Math.round((n / total) * 1000) / 10 : 0);
  const haute = c.classes.at(-1);
  return [
    {
      cle: 'evalues',
      titre: 'Risques évalués',
      valeur: NOMBRE.format(i.evalues),
      libelle: `sur ${NOMBRE.format(i.risques)} risque${i.risques > 1 ? 's' : ''} validé${i.risques > 1 ? 's' : ''}`,
      icone: 'jauge',
      part: part(i.evalues, i.risques),
      description: `${NOMBRE.format(i.non_evalues)} sans évaluation validée`,
    },
    {
      cle: 'classe_haute',
      titre: haute ? `Classe « ${haute.libelle} »` : 'Classe la plus haute',
      valeur: NOMBRE.format(i.classe_haute),
      libelle: haute ? `score de ${haute.min} à ${haute.max}` : '',
      icone: 'risques',
      part: part(i.classe_haute, i.evalues),
      description: 'Part des risques évalués',
      alerte: i.classe_haute > 0,
    },
    {
      cle: 'score',
      titre: 'Score moyen',
      valeur: i.score_moyen === null ? '—' : NOMBRE.format(i.score_moyen),
      libelle: 'sur 25 (probabilité × impact)',
      icone: 'matrice',
      part: i.score_moyen === null ? 0 : part(i.score_moyen, 25),
      description: 'Criticité brute moyenne',
    },
    {
      cle: 'alertes',
      titre: 'Alertes exceptionnelles',
      valeur: NOMBRE.format(i.alertes_exceptionnelles),
      libelle: 'probabilité très faible, impact extrême',
      icone: 'notifications',
      part: part(i.alertes_exceptionnelles, i.evalues),
      description: 'Part des risques évalués',
      alerte: i.alertes_exceptionnelles > 0,
    },
  ];
}

function anneau(
  lignes: { code: string; libelle: string; nombre: number; rang: number }[],
): (c: Couleurs) => OptionsGraphique {
  return (c) => ({
    animationDuration: 700,
    tooltip: {
      ...infobulle(c),
      trigger: 'item',
      formatter: (p: unknown) => {
        const point = p as { name: string; value: number; percent: number };
        return `${point.name}<br/><b>${NOMBRE.format(point.value)}</b> · ${point.percent} %`;
      },
    },
    series: [
      {
        type: 'pie',
        radius: ['60%', '86%'],
        padAngle: 1.5,
        itemStyle: { borderRadius: 4, borderColor: c.surface, borderWidth: 2 },
        label: { show: false },
        labelLine: { show: false },
        emphasis: { scale: true, scaleSize: 4 },
        data: lignes
          .filter((l) => l.nombre > 0)
          .map((l) => ({
            name: l.libelle,
            value: l.nombre,
            itemStyle: { color: c.criticite[Math.max(0, l.rang - 1)] },
          })),
      },
    ],
  });
}

/** Barres horizontales empilées : une barre par famille, un segment par classe, puis les non évalués. */
function barresFamilles(carte: Cartographie): (c: Couleurs) => OptionsGraphique {
  const familles = carte.par_famille;
  return (c) => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 16, top: 4, bottom: 4, containLabel: true },
    tooltip: {
      ...infobulle(c),
      trigger: 'axis',
      axisPointer: { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } },
      formatter: (p: unknown) => {
        const points = p as { dataIndex: number; seriesName: string; value: number }[];
        const f = familles[points[0]?.dataIndex ?? 0];
        if (!f) {
          return '';
        }
        const detail = points
          .filter((x) => x.value > 0)
          .map((x) => `${x.seriesName} : <b>${NOMBRE.format(x.value)}</b>`)
          .join('<br/>');
        return `<b>${f.code}</b> · ${f.libelle}<br/>${detail || 'Aucun risque'}`;
      },
    },
    xAxis: {
      type: 'value',
      minInterval: 1,
      splitNumber: 4,
      axisLabel: { color: c.textePale, fontSize: 12, fontFamily: c.police },
      splitLine: { lineStyle: { color: c.ligne } },
    },
    yAxis: {
      type: 'category',
      inverse: true,
      data: familles.map((f) => f.code),
      axisTick: { show: false },
      axisLine: { show: false },
      axisLabel: { color: c.texte, fontSize: 13.5, fontWeight: 500, fontFamily: c.police },
    },
    series: [
      ...carte.classes.map((k, i) => ({
        name: k.libelle,
        type: 'bar' as const,
        stack: 'familles',
        barWidth: 16,
        itemStyle: {
          color: c.criticite[Math.max(0, rangClasse(k.code, carte.classes) - 1)],
          borderColor: c.surface,
          borderWidth: 1,
        },
        data: familles.map((f) => f.par_classe[i]?.nombre ?? 0),
      })),
      {
        name: 'Non évalués',
        type: 'bar' as const,
        stack: 'familles',
        barWidth: 16,
        itemStyle: {
          color: c.bordureForte,
          borderRadius: [0, 4, 4, 0],
          borderColor: c.surface,
          borderWidth: 1,
        },
        data: familles.map((f) => f.non_evalues),
      },
    ],
  });
}

/** Pertes attendues brute et résiduelle par période (montants comparables seulement par période). */
function barresPertes(carte: Cartographie): (c: Couleurs) => OptionsGraphique {
  const lignes = carte.pertes_par_periode;
  return (c) => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 12, top: 24, bottom: 4, containLabel: true },
    tooltip: {
      ...infobulle(c),
      trigger: 'axis',
      axisPointer: { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } },
      formatter: (p: unknown) => {
        const l = lignes[(p as { dataIndex: number }[])[0]?.dataIndex ?? 0];
        return l
          ? `<b>${l.periode}</b> · ${l.risques} risque${l.risques > 1 ? 's' : ''}<br/>` +
              `Brute : <b>${montant(l.perte_attendue)}</b><br/>` +
              `Résiduelle : <b>${montant(l.perte_attendue_residuelle)}</b>`
          : '';
      },
    },
    xAxis: {
      type: 'category',
      data: lignes.map((l) => l.periode),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.bordure } },
      axisLabel: { color: c.texteDoux, fontSize: 12.5, fontFamily: c.police },
    },
    yAxis: {
      type: 'value',
      splitNumber: 4,
      axisLabel: { color: c.textePale, fontSize: 12, fontFamily: c.police },
      splitLine: { lineStyle: { color: c.ligne } },
    },
    series: [
      {
        name: 'Perte attendue brute',
        type: 'bar',
        barMaxWidth: 28,
        barGap: '12%',
        itemStyle: { color: c.series[0], borderRadius: [4, 4, 0, 0] },
        label: {
          show: true,
          position: 'top',
          color: c.texteDoux,
          fontSize: 12,
          fontFamily: c.police,
          formatter: (p: unknown) => NOMBRE.format((p as { value: number }).value),
        },
        data: lignes.map((l) => l.perte_attendue),
      },
      {
        name: 'Perte attendue résiduelle',
        type: 'bar',
        barMaxWidth: 28,
        itemStyle: { color: c.series[2], borderRadius: [4, 4, 0, 0] },
        data: lignes.map((l) => l.perte_attendue_residuelle),
      },
    ],
  });
}
