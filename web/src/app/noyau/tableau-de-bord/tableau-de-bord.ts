import { Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { Statistiques } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone, NomIcone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_STATUT_AGENT } from '../agents/agents.service';
import { JOURS_ALERTE, LIBELLES_STATUT_DEMANDE_INTERNE } from '../demandes/libelles';
import { StatistiquesService } from '../statistiques/statistiques.service';

const JOUR_COURT = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', timeZone: 'UTC' });
const NUMERO_JOUR = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', timeZone: 'UTC' });
const JOUR_LONG = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });
const DATE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'full',
  timeZone: 'Africa/Kinshasa',
});
const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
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

interface Carte {
  cle: string;
  titre: string;
  icone: NomIcone;
  valeur: number;
  /** Ligne sous le chiffre : variation du jour et précision. */
  variation: string;
  precision: string;
  lien: string;
  libelleLien: string;
}

interface Repartition {
  cle: string;
  titre: string;
  icone: NomIcone;
  total: number;
  /** Une ligne par statut, couleur dans l'ordre fixe des séries ; part en % du total. */
  lignes: { libelle: string; nombre: number; part: number; serie: number }[];
  /** Anneau : options ECharts selon les couleurs du thème. */
  options: (c: Couleurs) => OptionsGraphique;
  lien: string;
  /** Mentions sous la répartition (par exemple les connexions du jour). */
  notes: { libelle: string; nombre: number; alerte?: boolean }[];
}

interface Attention {
  texte: string;
  lien: string;
  libelleLien: string;
}

/**
 * Tableau de bord : nombre de données enregistrées par rubrique (demandes, agents, comptes,
 * journal), selon les permissions du compte et dans son périmètre.
 */
@Component({
  selector: 'pg-tableau-de-bord',
  imports: [RouterLink, Graphique, Icone],
  templateUrl: './tableau-de-bord.html',
  styleUrl: './tableau-de-bord.scss',
})
export class TableauDeBord {
  private readonly service = inject(StatistiquesService);
  private readonly session = inject(SessionService);

  protected readonly stats = rxResource({ stream: () => this.service.lire() });
  protected readonly nom = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly date = DATE_KINSHASA.format(new Date());
  protected readonly miseAJour = computed(() => {
    const genere = this.stats.value()?.genere_le;
    return genere ? HEURE_KINSHASA.format(new Date(genere)) : null;
  });

  protected readonly cartes = computed<Carte[]>(() => cartes(this.stats.value()));
  protected readonly repartitions = computed<Repartition[]>(() => repartitions(this.stats.value()));
  protected readonly attention = computed<Attention[]>(() => attention(this.stats.value()));

  /** Histogramme des 7 derniers jours, aujourd'hui accentué. */
  protected readonly journal = computed(() => {
    const j = this.stats.value()?.journal;
    if (!j) {
      return null;
    }
    const jours = j.par_jour.map((p, i) => {
      const date = new Date(p.date + 'T12:00:00Z');
      const aujourdhui = i === j.par_jour.length - 1;
      return {
        date: p.date,
        court: aujourdhui
          ? "Aujourd'hui"
          : `${JOUR_COURT.format(date).replace('.', '')} ${NUMERO_JOUR.format(date)}`,
        long: JOUR_LONG.format(date),
        nombre: p.nombre,
        aujourdhui,
      };
    });
    const total = jours.reduce((n, p) => n + p.nombre, 0);
    const moyenne = Math.round(total / Math.max(1, jours.length));
    const options = (c: Couleurs): OptionsGraphique => ({
      animationDuration: 600,
      textStyle: { fontFamily: c.police },
      grid: { left: 8, right: 8, top: 28, bottom: 4, containLabel: true },
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } },
        backgroundColor: c.surface,
        borderColor: c.bordure,
        textStyle: { color: c.texte, fontFamily: c.police, fontSize: 12 },
        formatter: (p: unknown) => {
          const point = (p as { dataIndex: number }[])[0];
          const jour = jours[point?.dataIndex ?? 0];
          return jour ? `${jour.long}<br/><b>${NOMBRE.format(jour.nombre)}</b> action(s)` : '';
        },
      },
      xAxis: {
        type: 'category',
        data: jours.map((p) => p.court),
        axisTick: { show: false },
        axisLine: { lineStyle: { color: c.bordure } },
        axisLabel: { color: c.texteDoux, fontSize: 11.5, fontFamily: c.police },
      },
      yAxis: {
        type: 'value',
        splitNumber: 4,
        axisLabel: { color: c.textePale, fontSize: 11, fontFamily: c.police },
        splitLine: { lineStyle: { color: c.ligne } },
      },
      series: [
        {
          type: 'bar',
          barMaxWidth: 34,
          data: jours.map((p) => ({
            value: p.nombre,
            itemStyle: {
              color: c.series[0],
              opacity: p.aujourdhui ? 1 : 0.55,
              borderRadius: [4, 4, 0, 0],
            },
          })),
          label: {
            show: true,
            position: 'top',
            color: c.texteDoux,
            fontSize: 11,
            fontFamily: c.police,
          },
          emphasis: { itemStyle: { opacity: 1 } },
          markLine: {
            silent: true,
            symbol: 'none',
            lineStyle: { color: c.textePale, type: 'dashed', width: 1 },
            label: {
              formatter: `moyenne ${NOMBRE.format(moyenne)}`,
              color: c.textePale,
              fontSize: 11,
              position: 'insideEndTop',
            },
            data: [{ yAxis: moyenne }],
          },
        },
      ],
    });
    return { total, moyenne, jours, options };
  });

  /** Jauge : part des agents actifs qui disposent d'un compte utilisateur. */
  protected readonly couverture = computed(() => {
    const a = this.stats.value()?.agents;
    if (!a) {
      return null;
    }
    const actifs = a.par_statut['ACTIF'] ?? 0;
    const avecCompte = Math.max(0, actifs - a.sans_compte);
    const taux = actifs ? Math.round((avecCompte / actifs) * 100) : 0;
    const options = (c: Couleurs): OptionsGraphique => ({
      animationDuration: 800,
      series: [
        {
          type: 'gauge',
          startAngle: 210,
          endAngle: -30,
          min: 0,
          max: 100,
          radius: '95%',
          center: ['50%', '58%'],
          progress: { show: true, roundCap: true, width: 14, itemStyle: { color: c.series[0] } },
          axisLine: { roundCap: true, lineStyle: { width: 14, color: [[1, c.bordure]] } },
          pointer: { show: false },
          axisTick: { show: false },
          splitLine: { show: false },
          axisLabel: { show: false },
          anchor: { show: false },
          title: { show: false },
          detail: {
            offsetCenter: [0, '0%'],
            valueAnimation: true,
            formatter: '{value} %',
            color: c.texte,
            fontSize: 28,
            fontWeight: 650,
            fontFamily: c.police,
          },
          data: [{ value: taux }],
        },
      ],
    });
    return { actifs, avecCompte, taux, options };
  });

  protected readonly vide = computed(
    () => this.stats.hasValue() && !this.cartes().length && !this.journal(),
  );

  protected nombre(n: number): string {
    return NOMBRE.format(n);
  }
}

function cartes(s: Statistiques | undefined): Carte[] {
  const resultat: Carte[] = [];
  if (s?.demandes) {
    const d = s.demandes;
    const aTraiter = (d.par_statut['EN_ATTENTE'] ?? 0) + (d.par_statut['EN_VERIFICATION'] ?? 0);
    resultat.push({
      cle: 'demandes',
      titre: "Demandes d'enregistrement",
      icone: 'demandes',
      valeur: d.total,
      variation: `+${d.recues.aujourdhui} aujourd'hui`,
      precision: `${aTraiter} à traiter`,
      lien: '/demandes',
      libelleLien: 'Voir les demandes',
    });
  }
  if (s?.agents) {
    const a = s.agents;
    resultat.push({
      cle: 'agents',
      titre: 'Agents',
      icone: 'agents',
      valeur: a.total,
      variation: `+${a.acceptes.aujourdhui} accepté${a.acceptes.aujourdhui > 1 ? 's' : ''} aujourd'hui`,
      precision: `${a.par_statut['ACTIF'] ?? 0} actifs`,
      lien: '/agents',
      libelleLien: 'Voir les agents',
    });
  }
  if (s?.comptes) {
    const c = s.comptes;
    resultat.push({
      cle: 'comptes',
      titre: 'Utilisateurs',
      icone: 'comptes',
      valeur: c.total,
      variation: `${c.connectes_aujourdhui} connecté${c.connectes_aujourdhui > 1 ? 's' : ''} aujourd'hui`,
      precision: `${c.par_statut['ACTIF'] ?? 0} actifs`,
      lien: '/comptes',
      libelleLien: 'Voir les comptes',
    });
  }
  if (s?.journal) {
    const j = s.journal;
    resultat.push({
      cle: 'journal',
      titre: "Actions aujourd'hui",
      icone: 'audit',
      valeur: j.aujourdhui,
      variation: `${j.hier} hier`,
      precision: `${j.sept_jours} sur 7 jours`,
      lien: '/audit',
      libelleLien: 'Ouvrir le journal',
    });
  }
  return resultat;
}

function repartition(
  libelles: Record<string, string>,
  parStatut: Record<string, number>,
): Repartition['lignes'] {
  const lignes = Object.entries(libelles).map(([code, libelle], serie) => ({
    libelle,
    nombre: parStatut[code] ?? 0,
    serie,
  }));
  const total = lignes.reduce((n, l) => n + l.nombre, 0);
  return lignes.map((l) => ({
    ...l,
    part: total ? Math.round((l.nombre / total) * 1000) / 10 : 0,
  }));
}

function statuts(
  libelles: Record<string, string>,
  parStatut: Record<string, number>,
): Pick<Repartition, 'lignes' | 'options'> {
  const lignes = repartition(libelles, parStatut);
  return { lignes, options: anneau(lignes) };
}

/** Anneau d'une répartition : un segment par statut, 2 px de surface entre les segments. */
function anneau(lignes: Repartition['lignes']): (c: Couleurs) => OptionsGraphique {
  return (c) => ({
    animationDuration: 700,
    tooltip: {
      trigger: 'item',
      backgroundColor: c.surface,
      borderColor: c.bordure,
      textStyle: { color: c.texte, fontFamily: c.police, fontSize: 12 },
      formatter: (p: unknown) => {
        const point = p as { name: string; value: number; percent: number };
        return `${point.name}<br/><b>${NOMBRE.format(point.value)}</b> · ${point.percent} %`;
      },
    },
    series: [
      {
        type: 'pie',
        radius: ['62%', '88%'],
        avoidLabelOverlap: false,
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
            itemStyle: { color: c.series[l.serie % c.series.length] },
          })),
      },
    ],
  });
}

function repartitions(s: Statistiques | undefined): Repartition[] {
  const resultat: Repartition[] = [];
  if (s?.demandes) {
    resultat.push({
      cle: 'demandes',
      titre: 'Demandes par statut',
      icone: 'demandes',
      total: s.demandes.total,
      ...statuts(LIBELLES_STATUT_DEMANDE_INTERNE, s.demandes.par_statut),
      lien: '/demandes',
      notes: [
        { libelle: "Reçues aujourd'hui", nombre: s.demandes.recues.aujourdhui },
        { libelle: 'Hier', nombre: s.demandes.recues.hier },
        { libelle: '7 jours', nombre: s.demandes.recues.sept_jours },
      ],
    });
  }
  if (s?.agents) {
    resultat.push({
      cle: 'agents',
      titre: 'Agents par statut',
      icone: 'agents',
      total: s.agents.total,
      ...statuts(LIBELLES_STATUT_AGENT, s.agents.par_statut),
      lien: '/agents',
      notes: [
        { libelle: 'Acceptés par formulaire', nombre: s.agents.acceptes.total },
        { libelle: 'Actifs sans compte', nombre: s.agents.sans_compte },
      ],
    });
  }
  if (s?.comptes) {
    resultat.push({
      cle: 'comptes',
      titre: 'Comptes par statut',
      icone: 'comptes',
      total: s.comptes.total,
      ...statuts(LIBELLES_STATUT_COMPTE, s.comptes.par_statut),
      lien: '/comptes',
      notes: [
        { libelle: "Connectés aujourd'hui", nombre: s.comptes.connectes_aujourdhui },
        {
          libelle: 'Échecs de connexion',
          nombre: s.comptes.echecs_aujourdhui,
          alerte: s.comptes.echecs_aujourdhui > 0,
        },
      ],
    });
  }
  return resultat;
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
  const attente = s?.comptes?.par_statut['EN_ATTENTE_ACTIVATION'] ?? 0;
  if (attente > 0) {
    resultat.push({
      texte: `${attente} compte${attente > 1 ? 's' : ''} en attente d'activation`,
      lien: '/comptes',
      libelleLien: 'Voir',
    });
  }
  return resultat;
}
