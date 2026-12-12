import { Component, ElementRef, computed, inject, input, signal, viewChild } from '@angular/core';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  ActionSimulation,
  ResultatAnnuelSimulation,
  Simulation,
  VersionSimulation,
} from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Exporter } from '../../ui/exporter';
import { Couleurs, Graphique, OptionsGraphique } from '../../ui/graphique';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import {
  LIBELLES_ACTION_SIMULATION,
  LIBELLES_HISTORIQUE_SIMULATION,
  LIBELLES_ORIGINE_REFERENCE,
  LIBELLES_STATUT_SIMULATION,
  LIBELLES_TYPE_COEFFICIENT,
  LIBELLES_TYPE_SIMULATION,
  ecart,
  nombre,
} from './libelles';
import { SimulationsService } from './simulations.service';

const CIRCUIT: ActionSimulation[] = ['soumettre', 'valider', 'rejeter', 'reprendre'];

/**
 * Simulation : résultats d'une version figée (graphique et tableaux par variable, ratios au
 * PIB), paramètres utilisés, circuit et historique. Les actions possibles viennent de l'API,
 * seule juge des droits ; exécutions et transitions partent sous If-Match.
 */
@Component({
  selector: 'pg-simulation-page',
  imports: [FormsModule, ReactiveFormsModule, RouterLink, Exporter, Graphique, Icone],
  templateUrl: './simulation-page.html',
  styleUrls: ['../registre/risque-page.scss', '../donnees/donnees.scss', './simulations.scss'],
})
export class SimulationPage {
  private readonly service = inject(SimulationsService);
  private readonly router = inject(Router);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_SIMULATION;
  protected readonly libellesType = LIBELLES_TYPE_SIMULATION;
  protected readonly libellesAction = LIBELLES_ACTION_SIMULATION;
  protected readonly libellesCoefficient = LIBELLES_TYPE_COEFFICIENT;
  protected readonly libellesOrigine = LIBELLES_ORIGINE_REFERENCE;
  protected readonly nombre = nombre;
  protected readonly ecart = ecart;

  protected readonly simulation = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });

  /** Version choisie dans la liste ; null = celle renvoyée avec la simulation. */
  protected readonly numero = signal<number | null>(null);
  private readonly autreVersion = rxResource({
    params: () => ({ uuid: this.uuid(), numero: this.numero() }),
    stream: ({ params }): Observable<VersionSimulation | null> =>
      params.numero === null ? of(null) : this.service.version(params.uuid, params.numero),
  });
  protected readonly version = computed<VersionSimulation | null>(
    () => this.autreVersion.value() ?? this.simulation.value()?.resultats ?? null,
  );

  protected readonly refTResultats = viewChild<ElementRef<HTMLTableElement>>('tResultats');
  protected readonly refTRatios = viewChild<ElementRef<HTMLTableElement>>('tRatios');
  protected readonly refGrResultats = viewChild<Graphique>('grResultats');

  protected readonly libelleVariable = computed(() => {
    const m = new Map<string, string>();
    for (const v of this.catalogue.value()?.variables ?? []) {
      m.set(v.code, v.libelle);
    }
    return m;
  });

  protected readonly circuit = computed(() =>
    CIRCUIT.filter((a) => this.simulation.value()?.actions.includes(a)),
  );
  protected peut(action: Simulation['actions'][number]): boolean {
    return this.simulation.value()?.actions.includes(action) ?? false;
  }

  protected readonly annees = computed(() => {
    const v = this.version();
    return v ? (v.variables[0]?.annees.map((a) => a.annee) ?? []) : [];
  });

  // --- Graphique : référence et valeur simulée d'une variable (même unité) ---
  protected readonly variableChoisie = signal<string | null>(null);
  protected readonly serie = computed(() => {
    const v = this.version();
    if (!v?.variables.length) {
      return null;
    }
    const code = this.variableChoisie();
    return v.variables.find((x) => x.variable.code === code) ?? v.variables[0];
  });

  protected readonly graphique = computed<((c: Couleurs) => OptionsGraphique) | null>(() => {
    const s = this.serie();
    if (!s) {
      return null;
    }
    const unite = s.variable.unite_libelle;
    return (c: Couleurs): OptionsGraphique => ({
      textStyle: { fontFamily: c.police },
      grid: { left: 64, right: 16, top: 24, bottom: 28 },
      tooltip: {
        trigger: 'axis',
        backgroundColor: c.surface,
        borderColor: c.bordure,
        textStyle: { color: c.texte, fontFamily: c.police, fontSize: 13 },
        valueFormatter: (x) => (typeof x === 'number' ? `${nombre(x)} ${unite}` : 'non calculable'),
      },
      xAxis: {
        type: 'category',
        data: s.annees.map((a) => String(a.annee)),
        axisLine: { lineStyle: { color: c.bordure } },
        axisTick: { show: false },
        axisLabel: { color: c.texteDoux },
      },
      yAxis: {
        type: 'value',
        scale: true,
        axisLabel: { color: c.texteDoux, formatter: (x: number) => nombre(x) },
        splitLine: { lineStyle: { color: c.ligne } },
      },
      series: [
        {
          name: 'Référence',
          type: 'line' as const,
          data: s.annees.map((a) => a.reference),
          symbolSize: 8,
          lineStyle: { width: 2, type: 'dashed' as const },
          itemStyle: { color: c.series[0] },
        },
        {
          name: 'Simulée',
          type: 'line' as const,
          data: s.annees.map((a) => a.simulee),
          connectNulls: false,
          symbolSize: 8,
          lineStyle: { width: 2 },
          itemStyle: { color: c.series[1] },
        },
      ],
    });
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  // --- Actions ---
  protected readonly action = signal<ActionSimulation | 'supprimer' | null>(null);
  protected readonly motif = new FormControl('', { nonNullable: true });

  protected choisir(action: ActionSimulation | 'supprimer'): void {
    this.action.set(action);
    this.motif.reset('');
    this.effacer();
  }

  protected executer(s: Simulation): void {
    this.action.set(null);
    this.envoyer(this.service.executer(s), (nouvelle) => {
      this.simulation.set(nouvelle);
      this.numero.set(null);
      const v = nouvelle.resultats;
      this.annonce.set(
        v
          ? `Version ${v.numero} calculée${v.non_calculables ? ` : ${v.non_calculables} valeur(s) non calculable(s)` : ''}.`
          : 'Simulation exécutée.',
      );
    });
  }

  protected confirmer(s: Simulation): void {
    const action = this.action();
    if (!action) {
      return;
    }
    if (action === 'supprimer') {
      this.envoyer(this.service.supprimer(s), () => void this.router.navigate(['/simulations']));
      return;
    }
    const motif = this.motif.value.trim();
    if (action === 'rejeter' && motif.length < 5) {
      this.erreur.set('Le motif du rejet est obligatoire (5 caractères au moins).');
      return;
    }
    this.envoyer(this.service.transition(s, action, motif), (nouvelle) => {
      this.simulation.set(nouvelle);
      this.numero.set(null);
      this.action.set(null);
      this.annonce.set(`Simulation ${LIBELLES_STATUT_SIMULATION[nouvelle.statut].toLowerCase()}.`);
    });
  }

  private envoyer<T>(requete: Observable<T>, succes: (reponse: T) => void): void {
    this.envoi.set(true);
    this.effacer();
    requete.subscribe({
      next: (reponse) => {
        this.envoi.set(false);
        succes(reponse);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'L’opération n’a pas pu aboutir. Réessayez dans un instant.'),
        );
      },
    });
  }

  private effacer(): void {
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }

  protected recharger(): void {
    this.action.set(null);
    this.effacer();
    this.simulation.reload();
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected evenement(action: string): string {
    return LIBELLES_HISTORIQUE_SIMULATION[action] ?? action;
  }

  protected contributions(r: ResultatAnnuelSimulation): string {
    return r.contributions
      .map((c) => `${this.libelleVariable().get(c.source) ?? c.source} : ${ecart(c.effet)}`)
      .join(' ; ');
  }

  protected nonCalculables(v: VersionSimulation): ResultatAnnuelSimulation[] {
    return v.variables.flatMap((x) => x.annees.filter((a) => a.statut === 'NON_CALCULABLE'));
  }
}
