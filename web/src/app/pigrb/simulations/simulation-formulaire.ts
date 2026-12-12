import { Component, computed, effect, inject, input, signal } from '@angular/core';
import {
  FormsModule,
  NonNullableFormBuilder,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  ChocSaisie,
  HypotheseSaisie,
  ModeChoc,
  ProfilChoc,
  Simulation,
  SimulationSaisie,
  TypeSimulation,
} from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { RegistreService } from '../registre/registre.service';
import { LIBELLES_TYPE_SIMULATION } from './libelles';
import { SimulationsService } from './simulations.service';

/** Ligne de choc en édition (valeur en texte : virgule décimale admise par l'API). */
interface LigneChoc {
  variable: string;
  mode: ModeChoc;
  valeur: string;
  profil: ProfilChoc;
  annee_debut: string;
  annee_fin: string;
  commentaire: string;
}

interface LigneHypothese {
  variable: string;
  annee: string;
  valeur: string;
  justification: string;
}

const ANNEE = new Date().getFullYear();

/**
 * Création ou modification d'une simulation en brouillon : identification, période, modèle,
 * chocs, hypothèses (valeurs de référence au-delà des données) et risques liés. L'API valide
 * tout et renvoie ses messages ; une modification oblige à réexécuter la simulation.
 */
@Component({
  selector: 'pg-simulation-formulaire',
  imports: [FormsModule, ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './simulation-formulaire.html',
  styleUrls: [
    '../registre/risque-formulaire.scss',
    '../donnees/donnees.scss',
    './simulations.scss',
  ],
})
export class SimulationFormulaire {
  private readonly service = inject(SimulationsService);
  private readonly registre = inject(RegistreService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route, absent en création. */
  readonly uuid = input<string>();

  protected readonly libellesType = LIBELLES_TYPE_SIMULATION;
  protected readonly types = Object.keys(LIBELLES_TYPE_SIMULATION) as TypeSimulation[];

  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });
  protected readonly existante = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<Simulation | null> =>
      params ? this.service.lire(params) : of(null),
  });
  protected readonly fiches = rxResource({
    stream: () =>
      this.registre.lister(
        {
          q: '',
          famille: '',
          categorie: '',
          statut_circuit: 'VALIDE',
          horizon: '',
          mes_fiches: false,
          tri: 'reference',
          page: 1,
        },
        100,
      ),
  });

  protected readonly formulaire = this.fb.group({
    intitule: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    type: ['TEST_RESISTANCE' as TypeSimulation, Validators.required],
    modele_code: ['', Validators.required],
    annee_debut: [ANNEE, [Validators.required, Validators.min(1990), Validators.max(2100)]],
    annee_fin: [ANNEE + 2, [Validators.required, Validators.min(1990), Validators.max(2100)]],
    description: ['', Validators.maxLength(10000)],
  });

  protected readonly chocs = signal<LigneChoc[]>([]);
  protected readonly hypotheses = signal<LigneHypothese[]>([]);
  protected readonly risques = signal<ReadonlySet<string>>(new Set());

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);

  protected readonly titre = computed(() =>
    this.uuid()
      ? `Modifier ${this.existante.value()?.reference ?? 'la simulation'}`
      : 'Nouvelle simulation',
  );

  /** Modèles actifs ; en modification, le modèle archivé de la simulation reste affiché. */
  protected readonly modeles = computed(() => this.catalogue.value()?.modeles ?? []);

  constructor() {
    // Préremplissage en modification, une seule fois à l'arrivée de la simulation.
    let rempli = false;
    effect(() => {
      const s = this.existante.value();
      if (!s || rempli) {
        return;
      }
      rempli = true;
      this.formulaire.setValue({
        intitule: s.intitule,
        type: s.type,
        modele_code: s.modele.code,
        annee_debut: s.annee_debut,
        annee_fin: s.annee_fin,
        description: s.description ?? '',
      });
      this.chocs.set(
        s.chocs.map((c) => ({
          variable: c.variable,
          mode: c.mode,
          valeur: String(c.valeur).replace('.', ','),
          profil: c.profil,
          annee_debut: String(c.annee_debut),
          annee_fin: c.annee_fin === null ? '' : String(c.annee_fin),
          commentaire: c.commentaire ?? '',
        })),
      );
      this.hypotheses.set(
        s.hypotheses.map((h) => ({
          variable: h.variable,
          annee: String(h.annee),
          valeur: String(h.valeur).replace('.', ','),
          justification: h.justification ?? '',
        })),
      );
      this.risques.set(new Set(s.risques.map((r) => r.uuid)));
    });
    // Un modèle unique est proposé d'office en création.
    effect(() => {
      const modeles = this.modeles();
      if (!this.uuid() && modeles.length === 1 && !this.formulaire.controls.modele_code.value) {
        this.formulaire.controls.modele_code.setValue(modeles[0].code);
      }
    });
  }

  protected invalide(champ: 'intitule' | 'modele_code' | 'annee_debut' | 'annee_fin'): boolean {
    const c = this.formulaire.controls[champ];
    return c.invalid && (c.touched || c.dirty);
  }

  // --- Chocs ---
  protected ajouterChoc(): void {
    const debut = String(this.formulaire.controls.annee_debut.value);
    this.chocs.update((l) => [
      ...l,
      {
        variable: '',
        mode: 'RELATIF',
        valeur: '',
        profil: 'PERMANENT',
        annee_debut: debut,
        annee_fin: '',
        commentaire: '',
      },
    ]);
  }

  protected changerChoc<K extends keyof LigneChoc>(
    i: number,
    champ: K,
    valeur: LigneChoc[K],
  ): void {
    this.chocs.update((l) => l.map((x, n) => (n === i ? { ...x, [champ]: valeur } : x)));
  }

  protected retirerChoc(i: number): void {
    this.chocs.update((l) => l.filter((_, n) => n !== i));
  }

  // --- Hypothèses ---
  protected ajouterHypothese(): void {
    const derniere = this.hypotheses().at(-1);
    this.hypotheses.update((l) => [
      ...l,
      {
        variable: derniere?.variable ?? '',
        annee: derniere
          ? String(Number(derniere.annee) + 1)
          : String(this.formulaire.controls.annee_debut.value),
        valeur: '',
        justification: '',
      },
    ]);
  }

  protected changerHypothese<K extends keyof LigneHypothese>(
    i: number,
    champ: K,
    valeur: LigneHypothese[K],
  ): void {
    this.hypotheses.update((l) => l.map((x, n) => (n === i ? { ...x, [champ]: valeur } : x)));
  }

  protected retirerHypothese(i: number): void {
    this.hypotheses.update((l) => l.filter((_, n) => n !== i));
  }

  // --- Risques ---
  protected basculerRisque(uuid: string, coche: boolean): void {
    this.risques.update((s) => {
      const copie = new Set(s);
      if (coche) {
        copie.add(uuid);
      } else {
        copie.delete(uuid);
      }
      return copie;
    });
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    if (this.chocs().some((c) => !c.variable || !c.valeur.trim() || !c.annee_debut.trim())) {
      this.erreur.set('Chaque choc doit indiquer la variable, la valeur et l’année de début.');
      return;
    }
    if (this.hypotheses().some((h) => !h.variable || !h.annee.trim() || !h.valeur.trim())) {
      this.erreur.set('Chaque hypothèse doit indiquer la variable, l’année et la valeur.');
      return;
    }
    const v = this.formulaire.getRawValue();
    const chocs: ChocSaisie[] = this.chocs().map((c) => ({
      variable: c.variable,
      mode: c.mode,
      valeur: c.valeur.trim(),
      profil: c.profil,
      annee_debut: Number(c.annee_debut),
      annee_fin: c.annee_fin.trim() ? Number(c.annee_fin) : null,
      commentaire: c.commentaire.trim() || null,
    }));
    const hypotheses: HypotheseSaisie[] = this.hypotheses().map((h) => ({
      variable: h.variable,
      annee: Number(h.annee),
      valeur: h.valeur.trim(),
      justification: h.justification.trim() || null,
    }));
    const saisie: SimulationSaisie = {
      intitule: v.intitule.trim(),
      type: v.type,
      modele_code: v.modele_code,
      annee_debut: Number(v.annee_debut),
      annee_fin: Number(v.annee_fin),
      description: v.description.trim() || null,
      chocs,
      hypotheses,
      risques: [...this.risques()],
    };
    const existante = this.existante.value();
    const requete = existante
      ? this.service.modifier(existante, saisie)
      : this.service.creer(saisie);
    this.envoi.set(true);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    requete.subscribe({
      next: (s) => void this.router.navigate(['/simulations', s.uuid]),
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.entries(p?.erreurs ?? {}).map(
          ([cle, messages]) => `${this.champ(cle)}${messages.join(' ')}`,
        );
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'La simulation n’a pas pu être enregistrée.'),
        );
      },
    });
  }

  /** Préfixe lisible d'une erreur de liste (« chocs.1.valeur » → « Choc 2 : »). */
  private champ(cle: string): string {
    const m = /^(chocs|hypotheses)\.(\d+)\./.exec(cle);
    if (!m) {
      return '';
    }
    return `${m[1] === 'chocs' ? 'Choc' : 'Hypothèse'} ${Number(m[2]) + 1} : `;
  }
}
