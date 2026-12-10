import { Component, DestroyRef, computed, effect, inject, input, signal } from '@angular/core';
import { FormArray, NonNullableFormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, debounceTime } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  EvaluationSaisie,
  NatureImpact,
  ResultatCalcul,
  SensImpact,
  TypeEvaluation,
} from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_SOURCE } from '../registre/libelles';
import { RegistreService } from '../registre/registre.service';
import { EntreeApercu, EvaluationService, EvaluationVersionnee } from './evaluation.service';
import {
  LIBELLES_CONFIANCE,
  LIBELLES_NATURE_IMPACT,
  LIBELLES_SENS,
  LIBELLES_TYPE_EVALUATION,
  montant,
  pourcent,
  rangClasse,
} from './libelles';

type GroupeImpact = ReturnType<EvaluationFormulaire['nouvelImpact']>;

/**
 * Saisie d'une évaluation (nouvelle version ou modification d'un brouillon). L'aperçu du calcul
 * vient de l'API (POST /evaluations/apercu) ; à l'enregistrement, l'API refait le calcul.
 */
@Component({
  selector: 'pg-evaluation-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './evaluation-formulaire.html',
  styleUrls: ['../registre/risque-formulaire.scss', './evaluation-formulaire.scss'],
})
export class EvaluationFormulaire {
  private readonly service = inject(EvaluationService);
  private readonly registre = inject(RegistreService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètres de route : la fiche pour une nouvelle évaluation, l'évaluation pour une modification. */
  readonly fiche = input<string>();
  readonly uuid = input<string>();

  protected readonly libellesType = LIBELLES_TYPE_EVALUATION;
  protected readonly libellesNature = LIBELLES_NATURE_IMPACT;
  protected readonly libellesSens = LIBELLES_SENS;
  protected readonly libellesConfiance = LIBELLES_CONFIANCE;
  protected readonly libellesSource = LIBELLES_SOURCE;
  protected readonly types = Object.keys(LIBELLES_TYPE_EVALUATION) as TypeEvaluation[];
  protected readonly natures = Object.keys(LIBELLES_NATURE_IMPACT) as NatureImpact[];
  protected readonly sens = Object.keys(LIBELLES_SENS) as SensImpact[];
  protected readonly montant = montant;
  protected readonly pourcent = pourcent;
  protected readonly aujourdhui = new Date().toISOString().slice(0, 10);

  /** Évaluation à modifier (avec sa version pour If-Match). */
  protected readonly existante = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  /** Fiche concernée : uuid de la route, ou celui de l'évaluation modifiée. */
  protected readonly ficheUuid = computed(
    () => this.fiche() ?? this.existante.value()?.evaluation.fiche.uuid,
  );
  protected readonly ficheLue = rxResource({
    params: () => this.ficheUuid(),
    stream: ({ params }) => this.registre.lire(params),
  });
  protected readonly sources = rxResource({
    params: () => this.ficheUuid(),
    stream: ({ params }) => this.registre.sources(params),
  });
  protected readonly modification = computed(() => !!this.uuid());

  protected readonly formulaire = this.fb.group({
    type: this.fb.control<TypeEvaluation>('INITIALE'),
    periode: [new Date().getFullYear().toString()],
    date_evaluation: [this.aujourdhui],
    evenement_declencheur: [''],
    probabilite: this.fb.control<number | null>(null),
    methode_estimation: [''],
    source_probabilite: [''],
    niveau_confiance: [''],
    justification: [''],
    probabilite_residuelle: this.fb.control<number | null>(null),
    justification_probabilite_residuelle: [''],
    montant_residuel: this.fb.control<number | null>(null),
    justification_impact_residuel: [''],
    impacts: this.fb.array([this.nouvelImpact()]),
  });
  protected readonly sourcesChoisies = signal<ReadonlySet<string>>(new Set());

  protected get impacts(): FormArray<GroupeImpact> {
    return this.formulaire.controls.impacts;
  }

  // --- Aperçu du calcul ---
  private readonly entreeApercu = signal<EntreeApercu | null>(null);
  protected readonly apercu = rxResource({
    params: () => this.entreeApercu() ?? undefined,
    stream: ({ params }) => this.service.apercu(params),
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);

  constructor() {
    const abonnement = this.formulaire.valueChanges
      .pipe(debounceTime(350))
      .subscribe(() => this.entreeApercu.set(this.pourApercu()));
    inject(DestroyRef).onDestroy(() => abonnement.unsubscribe());
    this.entreeApercu.set(this.pourApercu());

    // Préremplissage d'une modification, une seule fois.
    let rempli = false;
    effect(() => {
      const lue = this.existante.value();
      if (!lue || rempli) {
        return;
      }
      rempli = true;
      this.remplir(lue);
    });
  }

  protected nouvelImpact() {
    return this.fb.group({
      nature: this.fb.control<NatureImpact>('RECETTES'),
      sens: this.fb.control<SensImpact>('DEFAVORABLE'),
      montant: this.fb.control<number | null>(null),
      pib: this.fb.control<number | null>(null),
      periode_pib: [new Date().getFullYear().toString()],
      secteur: [''],
      variable: [''],
      delai: [''],
      transmission: [''],
      hypotheses: [''],
    });
  }

  protected ajouterImpact(): void {
    // Le PIB et sa période sont souvent les mêmes d'un impact à l'autre : on les reprend.
    const dernier = this.impacts.at(this.impacts.length - 1)?.getRawValue();
    const impact = this.nouvelImpact();
    if (dernier) {
      impact.patchValue({ pib: dernier.pib, periode_pib: dernier.periode_pib });
    }
    this.impacts.push(impact);
  }

  protected retirerImpact(i: number): void {
    this.impacts.removeAt(i);
  }

  protected basculerSource(uuid: string): void {
    this.sourcesChoisies.update((s) => {
      const copie = new Set(s);
      if (copie.has(uuid)) {
        copie.delete(uuid);
      } else {
        copie.add(uuid);
      }
      return copie;
    });
    this.formulaire.markAsDirty();
  }

  protected enregistrer(): void {
    const fiche = this.ficheUuid();
    if (!fiche) {
      return;
    }
    const saisie = this.saisie();
    const lue = this.existante.value();
    const requete: Observable<EvaluationVersionnee> =
      this.modification() && lue
        ? this.service.modifier(lue.evaluation.uuid, lue.version, saisie)
        : this.service.creer(fiche, saisie);
    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    requete.subscribe({
      next: (r) => {
        this.envoi.set(false);
        void this.router.navigate(['/evaluations', r.evaluation.uuid]);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        this.erreur.set(
          p?.detail ??
            (statut(e) === 422
              ? 'Certaines valeurs sont invalides.'
              : statut(e) === 412
                ? 'L’évaluation a été modifiée entre-temps : rechargez la page.'
                : 'L’enregistrement n’a pas abouti. Réessayez dans un instant.'),
        );
        this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
      },
    });
  }

  /** Texte d'une grandeur de l'aperçu : valeur, ou raison si elle n'est pas calculable. */
  protected resultat(
    r: ResultatCalcul | undefined,
    format: (v: number) => string = String,
  ): string {
    if (!r) {
      return '—';
    }
    if (r.statut === 'NON_CALCULABLE') {
      return 'Non calculable';
    }
    return typeof r.valeur === 'number' ? format(r.valeur) : String(r.valeur ?? '—');
  }

  /** Libellé d'une classe d'après la méthode appliquée par l'API. */
  protected libelleClasse(code: unknown): string {
    const classes = this.apercu.value()?.methode_detail.classes ?? [];
    return typeof code === 'string' ? (classes.find((c) => c.code === code)?.libelle ?? code) : '—';
  }

  protected rangClasse(code: unknown): number {
    return rangClasse(
      typeof code === 'string' ? code : null,
      this.apercu.value()?.methode_detail.classes ?? [],
    );
  }

  private saisie(): EvaluationSaisie {
    const v = this.formulaire.getRawValue();
    const texte = (x: string): string | null => x.trim() || null;
    return {
      type: v.type,
      periode: v.periode.trim(),
      date_evaluation: v.date_evaluation,
      evenement_declencheur: v.type === 'EVENEMENTIELLE' ? texte(v.evenement_declencheur) : null,
      probabilite: v.probabilite,
      methode_estimation: texte(v.methode_estimation),
      source_probabilite: texte(v.source_probabilite),
      niveau_confiance: (texte(v.niveau_confiance) as 'FAIBLE' | 'MOYEN' | 'ELEVE' | null) ?? null,
      justification: texte(v.justification),
      probabilite_residuelle: v.probabilite_residuelle,
      justification_probabilite_residuelle: texte(v.justification_probabilite_residuelle),
      montant_residuel: v.montant_residuel,
      justification_impact_residuel: texte(v.justification_impact_residuel),
      impacts: v.impacts.map((i) => ({
        nature: i.nature,
        sens: i.sens,
        montant: i.montant,
        pib: i.pib,
        periode_pib: texte(i.periode_pib),
        secteur: texte(i.secteur),
        variable: texte(i.variable),
        delai: texte(i.delai),
        transmission: texte(i.transmission),
        hypotheses: texte(i.hypotheses),
      })),
      sources: [...this.sourcesChoisies()],
    };
  }

  private pourApercu(): EntreeApercu {
    const v = this.formulaire.getRawValue();
    const nombre = (x: number | null): number | null =>
      x === null || Number.isNaN(x) ? null : Number(x);
    return {
      probabilite: nombre(v.probabilite),
      probabilite_residuelle: nombre(v.probabilite_residuelle),
      montant_residuel: nombre(v.montant_residuel),
      impacts: v.impacts.map((i) => ({
        montant: nombre(i.montant),
        pib: nombre(i.pib) && (nombre(i.pib) ?? 0) > 0 ? nombre(i.pib) : null,
        sens: i.sens,
      })),
    };
  }

  private remplir({ evaluation: e }: EvaluationVersionnee): void {
    this.impacts.clear();
    for (const i of e.impacts) {
      const g = this.nouvelImpact();
      g.patchValue({
        nature: i.nature,
        sens: i.sens,
        montant: i.montant ?? null,
        pib: i.pib ?? null,
        periode_pib: i.periode_pib ?? '',
        secteur: i.secteur ?? '',
        variable: i.variable ?? '',
        delai: i.delai ?? '',
        transmission: i.transmission ?? '',
        hypotheses: i.hypotheses ?? '',
      });
      this.impacts.push(g);
    }
    this.formulaire.patchValue({
      type: e.type,
      periode: e.periode,
      date_evaluation: e.date_evaluation,
      evenement_declencheur: e.evenement_declencheur ?? '',
      probabilite: e.probabilite,
      methode_estimation: e.methode_estimation ?? '',
      source_probabilite: e.source_probabilite ?? '',
      niveau_confiance: e.niveau_confiance ?? '',
      justification: e.justification ?? '',
      probabilite_residuelle: e.probabilite_residuelle,
      justification_probabilite_residuelle: e.justification_probabilite_residuelle ?? '',
      montant_residuel: e.montant_residuel,
      justification_impact_residuel: e.justification_impact_residuel ?? '',
    });
    this.sourcesChoisies.set(new Set(e.sources.map((s) => s.uuid)));
  }
}
