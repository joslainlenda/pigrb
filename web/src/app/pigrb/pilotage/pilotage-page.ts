import { Component, ElementRef, computed, inject, viewChild } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { TableauDeBordPigrb } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Exporter } from '../../ui/exporter';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone, NomIcone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DrbService } from '../drb/drb.service';
import { nombre } from '../drb/libelles';
import { rangClasse } from '../evaluation/libelles';

interface Carte {
  titre: string;
  valeur: string;
  detail: string;
  icone: NomIcone;
  alerte?: boolean;
}

interface ATraiter {
  libelle: string;
  nombre: number;
  lien: string;
  parametres?: Record<string, string>;
}

const LIBELLES_STATUT_MESURE: Record<string, string> = {
  PLANIFIEE: 'Planifiées',
  EN_COURS: 'En cours',
  REALISEE: 'Réalisées',
  SUSPENDUE: 'Suspendues',
  ABANDONNEE: 'Abandonnées',
};

/**
 * Tableau de bord du module PIGRB : chiffres clés, ce qui attend une décision, criticité brute et
 * résiduelle, premiers risques, mesures et pertes par période. Chaque graphique est repris dans un
 * tableau ; « n.c. » remplace une valeur non calculable, jamais zéro.
 */
@Component({
  selector: 'pg-pilotage-page',
  imports: [RouterLink, Exporter, Graphique, Icone],
  templateUrl: './pilotage-page.html',
  styleUrl: './pilotage-page.scss',
})
export class PilotagePage {
  private readonly service = inject(DrbService);

  protected readonly tableau = rxResource({ stream: () => this.service.tableauDeBord() });
  protected readonly nombre = nombre;
  protected readonly libellesMesure = LIBELLES_STATUT_MESURE;

  protected readonly refGrClasses = viewChild<Graphique>('grClasses');
  protected readonly refTClasses = viewChild<ElementRef<HTMLTableElement>>('tClasses');
  protected readonly refTPremiers = viewChild<ElementRef<HTMLTableElement>>('tPremiers');
  protected readonly refTMesures = viewChild<ElementRef<HTMLTableElement>>('tMesures');
  protected readonly refTPertes = viewChild<ElementRef<HTMLTableElement>>('tPertes');

  protected readonly cartes = computed<Carte[]>(() => {
    const t = this.tableau.value();
    if (!t) {
      return [];
    }
    const i = t.risques.indicateurs;
    const critiques = t.alertes.par_niveau.find((n) => n.niveau === 'CRITIQUE')?.nombre ?? 0;
    const derniere = t.financier.pertes_par_periode.at(-1);
    const haute = t.risques.par_classe.at(-1);
    return [
      {
        titre: 'Risques suivis',
        valeur: nombre(i.risques),
        detail: `${nombre(i.evalues)} évalué(s) · ${nombre(i.non_evalues)} sans évaluation validée`,
        icone: 'risques',
      },
      {
        titre: haute ? `Classe « ${haute.libelle} »` : 'Classe la plus haute',
        valeur: nombre(i.classe_haute),
        detail: `${nombre(i.alertes_exceptionnelles)} alerte(s) exceptionnelle(s)`,
        icone: 'matrice',
        alerte: i.classe_haute > 0,
      },
      {
        titre: 'Alertes ouvertes',
        valeur: nombre(t.alertes.ouvertes),
        detail: `dont ${nombre(critiques)} critique(s)`,
        icone: 'notifications',
        alerte: critiques > 0,
      },
      {
        titre: 'Mesures en retard',
        valeur: nombre(t.mesures.en_retard),
        detail: `sur ${nombre(t.mesures.total)} mesure(s) d'atténuation`,
        icone: 'horloge',
        alerte: t.mesures.en_retard > 0,
      },
      {
        titre: derniere ? `Perte attendue ${derniere.periode}` : 'Perte attendue',
        valeur: derniere?.perte_attendue == null ? 'n.c.' : nombre(derniere.perte_attendue),
        detail: derniere
          ? `résiduelle ${derniere.perte_attendue_residuelle == null ? 'n.c.' : nombre(derniere.perte_attendue_residuelle)} · Mds CDF`
          : 'aucune évaluation validée',
        icone: 'jauge',
      },
      {
        titre: 'Exposition des passifs',
        valeur: nombre(t.financier.passifs.total.exposition),
        detail: t.financier.passifs.total.non_calculables
          ? `hors ${t.financier.passifs.total.non_calculables} passif(s) sans probabilité · Mds CDF`
          : `${nombre(t.financier.passifs.total.nombre)} passif(s) non éteint(s) · Mds CDF`,
        icone: 'bouclier',
      },
    ];
  });

  /** Ce qui attend une décision, avec un lien vers l'écran qui permet de la prendre. */
  protected readonly aTraiter = computed<ATraiter[]>(() => {
    const t = this.tableau.value();
    if (!t) {
      return [];
    }
    const fiches = (statut: string) =>
      t.circuit.fiches.find((f) => f.statut === statut)?.nombre ?? 0;
    return [
      {
        libelle: 'Fiches soumises à vérifier',
        nombre: fiches('SOUMIS'),
        lien: '/risques',
        parametres: { statut: 'SOUMIS' },
      },
      {
        libelle: 'Fiches à valider définitivement',
        nombre: fiches('VALIDE_TECHNIQUE'),
        lien: '/risques',
        parametres: { statut: 'VALIDE_TECHNIQUE' },
      },
      {
        libelle: 'Fiches à corriger',
        nombre: fiches('A_CORRIGER'),
        lien: '/risques',
        parametres: { statut: 'A_CORRIGER' },
      },
      {
        libelle: 'Évaluations soumises',
        nombre: t.circuit.evaluations_soumises,
        lien: '/cartographie',
      },
      { libelle: 'Jeux de données soumis', nombre: t.circuit.jeux_soumis, lien: '/donnees/jeux' },
      {
        libelle: 'Simulations soumises',
        nombre: t.circuit.simulations_soumises,
        lien: '/simulations',
      },
      { libelle: 'DRB soumises', nombre: t.circuit.drb_soumises, lien: '/drb' },
      {
        libelle: 'DRB validées à diffuser',
        nombre: t.circuit.drb_validees_non_diffusees,
        lien: '/drb',
      },
    ];
  });

  protected readonly graphiqueClasses = computed<((c: Couleurs) => OptionsGraphique) | null>(() => {
    const t = this.tableau.value();
    return t ? barresClasses(t) : null;
  });

  protected rang(code: string | null): number {
    return rangClasse(code, this.tableau.value()?.risques.par_classe ?? []);
  }

  protected libelleClasse(code: string | null): string {
    return (
      this.tableau.value()?.risques.par_classe.find((c) => c.code === code)?.libelle ?? code ?? '—'
    );
  }

  protected heure(iso: string | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }
}

/** Nombre de risques par classe, brute et résiduelle (couleur = classe, résiduelle en clair). */
function barresClasses(t: TableauDeBordPigrb): (c: Couleurs) => OptionsGraphique {
  const classes = t.risques.par_classe;
  return (c) => ({
    animationDuration: 600,
    textStyle: { fontFamily: c.police },
    grid: { left: 8, right: 12, top: 16, bottom: 4, containLabel: true },
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow', shadowStyle: { color: c.surfaceDouce, opacity: 0.6 } },
      backgroundColor: c.surface,
      borderColor: c.bordure,
      textStyle: { color: c.texte, fontFamily: c.police, fontSize: 13 },
    },
    xAxis: {
      type: 'category',
      data: classes.map((k) => k.libelle),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.bordure } },
      axisLabel: { color: c.texteDoux, fontSize: 12.5, fontFamily: c.police },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: c.textePale, fontSize: 12, fontFamily: c.police },
      splitLine: { lineStyle: { color: c.ligne } },
    },
    series: [
      {
        name: 'Brute',
        type: 'bar',
        barMaxWidth: 28,
        barGap: '12%',
        data: classes.map((k) => ({
          value: k.nombre,
          itemStyle: {
            color: c.criticite[Math.max(0, rangClasse(k.code, classes) - 1)],
            borderRadius: [4, 4, 0, 0],
          },
        })),
        label: {
          show: true,
          position: 'top',
          color: c.texteDoux,
          fontSize: 12,
          fontFamily: c.police,
        },
      },
      {
        name: 'Résiduelle',
        type: 'bar',
        barMaxWidth: 28,
        data: classes.map((k) => ({
          value: k.nombre_residuel,
          itemStyle: {
            color: c.surface,
            borderColor: c.criticite[Math.max(0, rangClasse(k.code, classes) - 1)],
            borderWidth: 2,
            borderRadius: [4, 4, 0, 0],
          },
        })),
        label: {
          show: true,
          position: 'top',
          color: c.texteDoux,
          fontSize: 12,
          fontFamily: c.police,
        },
      },
    ],
  });
}
