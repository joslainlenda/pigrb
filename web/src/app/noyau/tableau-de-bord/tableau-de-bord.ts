import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import type { EvenementAudit, Statistiques } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import type { TableauExport } from '../../ui/export/classeur';
import { Exporter } from '../../ui/exporter';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone, NomIcone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_STATUT_AGENT } from '../agents/agents.service';
import { AuditService, LIBELLES_ACTION_AUDIT } from '../audit/audit.service';
import { DemandesService } from '../demandes/demandes.service';
import { JOURS_ALERTE, LIBELLES_STATUT_DEMANDE_INTERNE } from '../demandes/libelles';
import { StatistiquesService } from '../statistiques/statistiques.service';
import { StructuresService } from '../structures/structures.service';

const JOUR_COURT = new Intl.DateTimeFormat('fr-FR', {
  day: 'numeric',
  month: 'short',
  timeZone: 'UTC',
});
const JOUR_SEMAINE = new Intl.DateTimeFormat('fr-FR', {
  weekday: 'short',
  day: 'numeric',
  timeZone: 'UTC',
});
const JOUR_LONG = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });
const DATE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'full',
  timeZone: 'Africa/Kinshasa',
});
const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});
const HORODATAGE = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});
const NOMBRE = new Intl.NumberFormat('fr-FR');

const LIBELLES_STATUT_COMPTE: Record<string, string> = {
  ACTIF: 'Actifs',
  EN_ATTENTE_ACTIVATION: "En attente d'activation",
  DESACTIVE: 'Désactivés',
  REVOQUE: 'Révoqués',
};

type Periode = 7 | 30;

/** Carte d'indicateur : chiffre, puis une barre de progression avec sa part. */
interface Indicateur {
  cle: string;
  titre: string;
  icone: NomIcone;
  valeur: number;
  libelle: string;
  part: number;
  description: string;
  lien: string;
}

/** Encadré avec un cercle de progression. */
interface Taux {
  cle: string;
  titre: string;
  icone: NomIcone;
  valeur: number;
  part: number;
  detail: string;
  alerte?: boolean;
  options: (c: Couleurs) => OptionsGraphique;
}

interface LigneStatut {
  libelle: string;
  nombre: number;
  part: number;
  serie: number;
}

interface Repartition {
  cle: string;
  titre: string;
  icone: NomIcone;
  forme: 'anneau' | 'barres';
  total: number;
  lignes: LigneStatut[];
  lien: string;
  options: (c: Couleurs) => OptionsGraphique;
  /** Données de la répartition, pour le bouton « Exporter ». */
  exporter: () => Observable<TableauExport>;
}

interface Attention {
  texte: string;
  lien: string;
  libelleLien: string;
}

interface OptionStructure {
  uuid: string;
  libelle: string;
}

/**
 * Tableau de bord du noyau, sur le modèle de la cartographie de l'ancienne application : filtres,
 * indicateurs, taux, répartitions, évolutions, agents par division et dernières opérations. Les
 * rubriques suivent les permissions du compte et son périmètre ; le filtre restreint à une division
 * ou à un bureau.
 */
@Component({
  selector: 'pg-tableau-de-bord',
  imports: [FormsModule, RouterLink, Exporter, Graphique, Icone],
  templateUrl: './tableau-de-bord.html',
  styleUrl: '../../ui/tableau-de-bord.scss',
})
export class TableauDeBord {
  private readonly service = inject(StatistiquesService);
  private readonly session = inject(SessionService);
  private readonly structures = inject(StructuresService);
  private readonly demandesService = inject(DemandesService);
  private readonly audit = inject(AuditService);

  protected readonly structure = signal('');
  protected readonly periode = signal<Periode>(7);
  /** Incrémenté par « Actualiser » pour relire aussi les tableaux. */
  private readonly rafraichissement = signal(0);

  protected readonly stats = rxResource({
    params: () => ({ structure: this.structure(), n: this.rafraichissement() }),
    stream: ({ params }) => this.service.lire(params.structure || null),
  });
  private readonly arbre = rxResource({ stream: () => this.structures.arbre(false) });
  protected readonly dernieresDemandes = rxResource({
    params: () => ({ n: this.rafraichissement() }),
    stream: () =>
      this.session.possede('noyau.demande.consulter')
        ? this.demandesService.lister({ q: '', statut: '', tri: '-soumise_le', page: 1 }, 6)
        : of(null),
  });
  protected readonly dernieresActions = rxResource({
    params: () => ({ n: this.rafraichissement() }),
    stream: () =>
      this.session.possede('noyau.audit.consulter')
        ? this.audit.evenements({ action: '', du: '', au: '', page: 1 }, 6)
        : of(null),
  });

  protected readonly nom = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly date = DATE_KINSHASA.format(new Date());
  protected readonly miseAJour = computed(() => {
    const genere = this.stats.value()?.genere_le;
    return genere ? HEURE_KINSHASA.format(new Date(genere)) : null;
  });

  /** Divisions et bureaux proposés dans le filtre. */
  protected readonly optionsStructures = computed<OptionStructure[]>(() => {
    const options: OptionStructure[] = [];
    for (const division of this.arbre.value()?.enfants ?? []) {
      if (division.uuid) {
        options.push({ uuid: division.uuid, libelle: `${division.code} · ${division.libelle}` });
      }
      for (const bureau of division.enfants ?? []) {
        if (bureau.uuid) {
          options.push({
            uuid: bureau.uuid,
            libelle: `    ${bureau.code} · ${bureau.libelle}`,
          });
        }
      }
    }
    return options;
  });

  protected readonly indicateurs = computed(() => indicateurs(this.stats.value()));
  protected readonly taux = computed(() => taux(this.stats.value()));
  protected readonly repartitions = computed(() => repartitions(this.stats.value()));
  protected readonly attention = computed(() => attention(this.stats.value()));

  /** Actions du journal par jour (courbe). */
  protected readonly evolutionJournal = computed(() => {
    const serie = this.stats.value()?.journal?.par_jour;
    return serie ? evolution(serie, this.periode(), 'ligne', 'action(s)') : null;
  });
  /** Demandes reçues par jour (barres). */
  protected readonly evolutionDemandes = computed(() => {
    const serie = this.stats.value()?.demandes?.par_jour;
    return serie ? evolution(serie, this.periode(), 'barres', 'demande(s)') : null;
  });

  /** Agents actifs par division : avec et sans compte, en barres empilées. */
  protected readonly divisions = computed(() => {
    const lignes = this.stats.value()?.agents?.par_division;
    return lignes?.length ? { lignes, options: barresDivisions(lignes) } : null;
  });

  protected readonly vide = computed(() => this.stats.hasValue() && !this.indicateurs().length);

  protected readonly libellesDemande: Record<string, string> = LIBELLES_STATUT_DEMANDE_INTERNE;

  protected actualiser(): void {
    this.rafraichissement.update((n) => n + 1);
  }

  protected nombre(n: number): string {
    return NOMBRE.format(n);
  }

  protected horodatage(iso: string | undefined): string {
    return iso ? HORODATAGE.format(new Date(iso)) : '';
  }

  protected libelleAction(e: EvenementAudit): string {
    return (e.action && LIBELLES_ACTION_AUDIT[e.action]) || e.action || '';
  }
}

function pourcentage(n: number, total: number): number {
  return total > 0 ? Math.round((n / total) * 1000) / 10 : 0;
}

function infobulle(c: Couleurs) {
  return {
    backgroundColor: c.surface,
    borderColor: c.bordure,
    textStyle: { color: c.texte, fontFamily: c.police, fontSize: 13 },
  };
}

function indicateurs(s: Statistiques | undefined): Indicateur[] {
  const resultat: Indicateur[] = [];
  if (s?.demandes) {
    const d = s.demandes;
    const traitees = (d.par_statut['ACCEPTEE'] ?? 0) + (d.par_statut['REJETEE'] ?? 0);
    resultat.push({
      cle: 'demandes',
      titre: "Demandes d'enregistrement",
      icone: 'demandes',
      valeur: d.total,
      libelle: `+${d.recues.aujourdhui} aujourd'hui · ${d.recues.sept_jours} sur 7 jours`,
      part: pourcentage(traitees, d.total),
      description: 'Part des demandes traitées',
      lien: '/demandes',
    });
  }
  if (s?.agents) {
    const a = s.agents;
    resultat.push({
      cle: 'agents',
      titre: 'Agents',
      icone: 'agents',
      valeur: a.total,
      libelle: `+${a.acceptes.aujourdhui} accepté(s) aujourd'hui · ${a.acceptes.total} par formulaire`,
      part: pourcentage(a.par_statut['ACTIF'] ?? 0, a.total),
      description: 'Part des agents actifs',
      lien: '/agents',
    });
  }
  if (s?.comptes) {
    const c = s.comptes;
    resultat.push({
      cle: 'comptes',
      titre: 'Comptes utilisateurs',
      icone: 'comptes',
      valeur: c.total,
      libelle: `${c.par_statut['EN_ATTENTE_ACTIVATION'] ?? 0} en attente d'activation`,
      part: pourcentage(c.par_statut['ACTIF'] ?? 0, c.total),
      description: 'Part des comptes actifs',
      lien: '/comptes',
    });
  }
  if (s?.journal) {
    const j = s.journal;
    const record = Math.max(0, ...j.par_jour.map((p) => p.nombre));
    resultat.push({
      cle: 'journal',
      titre: "Actions aujourd'hui",
      icone: 'audit',
      valeur: j.aujourdhui,
      libelle: `${j.hier} hier · ${j.sept_jours} sur 7 jours`,
      part: pourcentage(j.aujourdhui, record),
      description: 'Par rapport au jour le plus actif (30 j)',
      lien: '/audit',
    });
  }
  return resultat;
}

/** Cercle de progression : la part en couleur, le reste en gris. */
function cercle(part: number, alerte = false): (c: Couleurs) => OptionsGraphique {
  return (c) => ({
    animationDuration: 700,
    series: [
      {
        type: 'pie',
        radius: ['74%', '100%'],
        silent: true,
        startAngle: 90,
        label: { show: false },
        labelLine: { show: false },
        data: [
          { value: part, itemStyle: { color: alerte ? c.alerte : c.series[0], borderRadius: 4 } },
          { value: Math.max(0, 100 - part), itemStyle: { color: c.surfaceDouce } },
        ],
      },
    ],
  });
}

function taux(s: Statistiques | undefined): Taux[] {
  const resultat: Taux[] = [];
  if (s?.demandes) {
    const d = s.demandes;
    const aTraiter = (d.par_statut['EN_ATTENTE'] ?? 0) + (d.par_statut['EN_VERIFICATION'] ?? 0);
    const part = pourcentage(d.en_retard, aTraiter);
    resultat.push({
      cle: 'retard',
      titre: 'Demandes en retard',
      icone: 'horloge',
      valeur: d.en_retard,
      part,
      detail: `plus de ${JOURS_ALERTE} jours · sur ${aTraiter} à traiter`,
      alerte: d.en_retard > 0,
      options: cercle(part, d.en_retard > 0),
    });
  }
  if (s?.agents) {
    const a = s.agents;
    const actifs = a.par_statut['ACTIF'] ?? 0;
    const avecCompte = Math.max(0, actifs - a.sans_compte);
    const part = pourcentage(avecCompte, actifs);
    resultat.push({
      cle: 'couverture',
      titre: 'Agents actifs avec un compte',
      icone: 'cle',
      valeur: avecCompte,
      part,
      detail: `sur ${NOMBRE.format(actifs)} agents actifs`,
      options: cercle(part),
    });
  }
  if (s?.comptes) {
    const c = s.comptes;
    const actifs = c.par_statut['ACTIF'] ?? 0;
    const part = pourcentage(c.connectes_aujourdhui, actifs);
    resultat.push({
      cle: 'connexions',
      titre: "Connectés aujourd'hui",
      icone: 'utilisateur',
      valeur: c.connectes_aujourdhui,
      part,
      detail: `sur ${actifs} comptes actifs · ${c.echecs_aujourdhui} échec(s)`,
      options: cercle(part),
    });
  }
  return resultat;
}

function lignes(
  libelles: Record<string, string>,
  parStatut: Record<string, number>,
): LigneStatut[] {
  const brutes = Object.entries(libelles).map(([code, libelle], serie) => ({
    libelle,
    nombre: parStatut[code] ?? 0,
    serie,
  }));
  const total = brutes.reduce((n, l) => n + l.nombre, 0);
  return brutes.map((l) => ({ ...l, part: pourcentage(l.nombre, total) }));
}

/** Anneau : un segment par statut, 2 px de surface entre les segments. */
function anneau(l: LigneStatut[]): (c: Couleurs) => OptionsGraphique {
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
        data: l
          .filter((x) => x.nombre > 0)
          .map((x) => ({
            name: x.libelle,
            value: x.nombre,
            itemStyle: { color: c.series[x.serie % c.series.length] },
          })),
      },
    ],
  });
}

/** Barres horizontales d'une seule couleur, valeur au bout de chaque barre. */
function barresHorizontales(l: LigneStatut[]): (c: Couleurs) => OptionsGraphique {
  return (c) => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 40, top: 4, bottom: 4, containLabel: true },
    tooltip: {
      ...infobulle(c),
      trigger: 'item',
      formatter: (p: unknown) => {
        const point = p as { name: string; value: number };
        return `${point.name}<br/><b>${NOMBRE.format(point.value)}</b>`;
      },
    },
    xAxis: { type: 'value', show: false },
    yAxis: {
      type: 'category',
      inverse: true,
      data: l.map((x) => x.libelle),
      axisTick: { show: false },
      axisLine: { show: false },
      axisLabel: { color: c.texte, fontSize: 13.5, fontFamily: c.police },
    },
    series: [
      {
        type: 'bar',
        barWidth: 14,
        showBackground: true,
        backgroundStyle: { color: c.surfaceDouce, borderRadius: 4 },
        itemStyle: { color: c.series[0], borderRadius: [0, 4, 4, 0] },
        label: {
          show: true,
          position: 'right',
          color: c.texteFort,
          fontWeight: 600,
          fontFamily: c.police,
          formatter: (p: unknown) => NOMBRE.format((p as { value: number }).value),
        },
        data: l.map((x) => x.nombre),
      },
    ],
  });
}

function exportRepartition(titre: string, l: LigneStatut[]): () => Observable<TableauExport> {
  return () =>
    of({
      titre,
      colonnes: ['Statut', 'Nombre', 'Part (%)'],
      lignes: l.map((x) => [x.libelle, x.nombre, x.part]),
    });
}

function repartitions(s: Statistiques | undefined): Repartition[] {
  const resultat: Repartition[] = [];
  if (s?.demandes) {
    const l = lignes(LIBELLES_STATUT_DEMANDE_INTERNE, s.demandes.par_statut);
    resultat.push({
      cle: 'demandes',
      titre: 'Demandes par statut',
      icone: 'demandes',
      forme: 'anneau',
      total: s.demandes.total,
      lignes: l,
      lien: '/demandes',
      options: anneau(l),
      exporter: exportRepartition('Demandes par statut', l),
    });
  }
  if (s?.comptes) {
    const l = lignes(LIBELLES_STATUT_COMPTE, s.comptes.par_statut);
    resultat.push({
      cle: 'comptes',
      titre: 'Comptes par statut',
      icone: 'comptes',
      forme: 'anneau',
      total: s.comptes.total,
      lignes: l,
      lien: '/comptes',
      options: anneau(l),
      exporter: exportRepartition('Comptes par statut', l),
    });
  }
  if (s?.agents) {
    const l = lignes(LIBELLES_STATUT_AGENT, s.agents.par_statut);
    resultat.push({
      cle: 'agents',
      titre: 'Agents par statut',
      icone: 'agents',
      forme: 'barres',
      total: s.agents.total,
      lignes: l,
      lien: '/agents',
      options: barresHorizontales(l),
      exporter: exportRepartition('Agents par statut', l),
    });
  }
  return resultat;
}

type Division = NonNullable<NonNullable<Statistiques['agents']>['par_division']>[number];

/** Agents actifs par division : « avec compte » en couleur, « sans compte » en gris, empilés. */
function barresDivisions(lignes: Division[]): (c: Couleurs) => OptionsGraphique {
  return (c) => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 12, top: 20, bottom: 4, containLabel: true },
    tooltip: {
      ...infobulle(c),
      trigger: 'axis',
      axisPointer: { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } },
      formatter: (p: unknown) => {
        const l = lignes[(p as { dataIndex: number }[])[0]?.dataIndex ?? 0];
        return l
          ? `<b>${l.code}</b> · ${l.libelle}<br/>${NOMBRE.format(l.actifs)} actifs, dont ${NOMBRE.format(l.avec_compte)} avec compte`
          : '';
      },
    },
    xAxis: {
      type: 'category',
      data: lignes.map((l) => l.code.replace(/^DIV-/, '')),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.bordure } },
      axisLabel: { color: c.texteDoux, fontSize: 12.5, fontFamily: c.police },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      splitNumber: 4,
      axisLabel: { color: c.textePale, fontSize: 12, fontFamily: c.police },
      splitLine: { lineStyle: { color: c.ligne } },
    },
    series: [
      {
        name: 'Avec compte',
        type: 'bar',
        stack: 'agents',
        barMaxWidth: 38,
        data: lignes.map((l) => l.avec_compte),
        itemStyle: { color: c.series[0], borderColor: c.surface, borderWidth: 1 },
      },
      {
        name: 'Sans compte',
        type: 'bar',
        stack: 'agents',
        barMaxWidth: 38,
        data: lignes.map((l) => l.actifs - l.avec_compte),
        itemStyle: {
          color: c.bordureForte,
          borderRadius: [4, 4, 0, 0],
          borderColor: c.surface,
          borderWidth: 1,
        },
        label: {
          show: true,
          position: 'top',
          color: c.texteDoux,
          fontSize: 12,
          fontFamily: c.police,
          formatter: (p: unknown) =>
            NOMBRE.format(lignes[(p as { dataIndex: number }).dataIndex]?.actifs ?? 0),
        },
      },
    ],
  });
}

/** Série quotidienne : courbe (aire) ou barres ; aujourd'hui accentué. */
function evolution(
  serieComplete: { date: string; nombre: number }[],
  periode: Periode,
  forme: 'ligne' | 'barres',
  unite: string,
) {
  const serie = serieComplete.slice(-periode);
  const jours = serie.map((p) => {
    const date = new Date(p.date + 'T12:00:00Z');
    return {
      date: p.date,
      court: periode === 7 ? JOUR_SEMAINE.format(date) : JOUR_COURT.format(date),
      long: JOUR_LONG.format(date),
      nombre: p.nombre,
    };
  });
  const total = jours.reduce((n, p) => n + p.nombre, 0);
  const moyenne = Math.round((total / Math.max(1, jours.length)) * 10) / 10;
  const options = (c: Couleurs): OptionsGraphique => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 12, top: 24, bottom: 4, containLabel: true },
    tooltip: {
      ...infobulle(c),
      trigger: 'axis',
      axisPointer:
        forme === 'barres'
          ? { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } }
          : { type: 'line', lineStyle: { color: c.bordureForte } },
      formatter: (p: unknown) => {
        const jour = jours[(p as { dataIndex: number }[])[0]?.dataIndex ?? 0];
        return jour ? `${jour.long}<br/><b>${NOMBRE.format(jour.nombre)}</b> ${unite}` : '';
      },
    },
    xAxis: {
      type: 'category',
      boundaryGap: forme === 'barres',
      data: jours.map((p) => p.court),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.bordure } },
      axisLabel: { color: c.texteDoux, fontSize: 12, fontFamily: c.police, hideOverlap: true },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      splitNumber: 4,
      axisLabel: { color: c.textePale, fontSize: 12, fontFamily: c.police },
      splitLine: { lineStyle: { color: c.ligne } },
    },
    series: [
      forme === 'barres'
        ? {
            type: 'bar',
            barMaxWidth: 26,
            data: jours.map((p, i) => ({
              value: p.nombre,
              itemStyle: {
                color: c.series[0],
                opacity: i === jours.length - 1 ? 1 : 0.6,
                borderRadius: [4, 4, 0, 0],
              },
            })),
            label: {
              show: periode === 7,
              position: 'top',
              color: c.texteDoux,
              fontSize: 12,
              fontFamily: c.police,
            },
          }
        : {
            type: 'line',
            smooth: 0.3,
            symbol: 'circle',
            symbolSize: periode === 7 ? 8 : 5,
            data: jours.map((p) => p.nombre),
            lineStyle: { color: c.series[0], width: 2 },
            itemStyle: { color: c.series[0], borderColor: c.surface, borderWidth: 2 },
            areaStyle: {
              color: {
                type: 'linear',
                x: 0,
                y: 0,
                x2: 0,
                y2: 1,
                colorStops: [
                  { offset: 0, color: transparence(c.series[0], 0.28) },
                  { offset: 1, color: transparence(c.series[0], 0.02) },
                ],
              },
            },
            markLine: {
              silent: true,
              symbol: 'none',
              lineStyle: { color: c.textePale, type: 'dashed', width: 1 },
              label: {
                formatter: `moyenne ${NOMBRE.format(moyenne)}`,
                color: c.textePale,
                fontSize: 12,
                position: 'insideEndTop',
              },
              data: [{ yAxis: moyenne }],
            },
          },
    ],
  });
  return { jours, total, moyenne, options };
}

/** Couleur #rrggbb avec une opacité (dégradé de l'aire). */
function transparence(hex: string, alpha: number): string {
  const m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex.trim());
  if (!m) {
    return hex;
  }
  return `rgba(${parseInt(m[1], 16)}, ${parseInt(m[2], 16)}, ${parseInt(m[3], 16)}, ${alpha})`;
}

function attention(s: Statistiques | undefined): Attention[] {
  const resultat: Attention[] = [];
  const retard = s?.demandes?.en_retard ?? 0;
  if (retard > 0) {
    resultat.push({
      texte: `${retard} demande${retard > 1 ? 's' : ''} sans traitement depuis plus de ${JOURS_ALERTE} jours`,
      lien: '/demandes',
      libelleLien: 'Traiter',
    });
  }
  const echecs = s?.comptes?.echecs_aujourdhui ?? 0;
  if (echecs > 0) {
    resultat.push({
      texte: `${echecs} échec${echecs > 1 ? 's' : ''} de connexion aujourd'hui`,
      lien: '/audit',
      libelleLien: 'Examiner',
    });
  }
  return resultat;
}
