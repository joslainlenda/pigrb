import { Component, DestroyRef, computed, effect, inject, input, signal } from '@angular/core';
import { FormArray, NonNullableFormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, debounceTime, map, of, switchMap } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  EvaluationSaisie,
  MesureAttenuation,
  NatureImpact,
  ResultatCalcul,
  SensImpact,
  StatutMesure,
  TypeEvaluation,
} from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_HORIZON, LIBELLES_SOURCE } from '../registre/libelles';
import { MesureService } from '../mesures/mesure.service';
import { RegistreService } from '../registre/registre.service';
import { EntreeApercu, EvaluationService, EvaluationVersionnee } from './evaluation.service';
import {
  LIBELLES_CONFIANCE,
  LIBELLES_NATURE_IMPACT,
  LIBELLES_SENS,
  LIBELLES_STATUT_MESURE,
  LIBELLES_TYPE_EVALUATION,
  METHODES_ESTIMATION,
  montant,
  pourcent,
  rangClasse,
} from './libelles';

type GroupeImpact = ReturnType<EvaluationFormulaire['nouvelImpact']>;
type GroupeMesure = ReturnType<EvaluationFormulaire['nouvelleMesure']>;

/**
 * Saisie d'une évaluation (nouvelle version ou modification d'un brouillon), en sept rubriques :
 * identification, probabilité, impacts, perte et criticité, mesures d'atténuation, risque
 * résiduel, sources. L'aperçu du calcul vient de l'API (POST /evaluations/apercu) ; à
 * l'enregistrement, l'API refait le calcul.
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
  private readonly mesuresService = inject(MesureService);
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
  protected readonly libellesHorizon = LIBELLES_HORIZON;
  protected readonly libellesStatutMesure = LIBELLES_STATUT_MESURE;
  protected readonly methodesEstimation = METHODES_ESTIMATION;
  protected readonly statutsMesure = Object.keys(LIBELLES_STATUT_MESURE) as StatutMesure[];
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
  /**
   * Nouvelle évaluation : la dernière évaluation validée du risque, dont on reprend les mesures
   * d'atténuation (elles se poursuivent souvent d'une évaluation à l'autre).
   */
  protected readonly precedente = rxResource({
    params: () => (this.uuid() ? undefined : this.fiche()),
    stream: ({ params }) =>
      this.service.lister(params).pipe(
        map((l) => l.donnees.find((e) => e.statut === 'VALIDEE')),
        switchMap((e) => (e ? this.service.lire(e.uuid) : of(null))),
      ),
  });
  protected readonly mesuresReprises = signal<number | null>(null);
  /** Mesures suivies au niveau du risque (étape 5c), que l'évaluation peut reprendre. */
  protected readonly mesuresRisque = rxResource({
    params: () => this.ficheUuid(),
    stream: ({ params }) => this.mesuresService.lister(params).pipe(map((l) => l.donnees)),
  });
  /** Version du tableau des mesures, pour recalculer les mesures du risque encore à reprendre. */
  private readonly revisionMesures = signal(0);
  protected readonly mesuresAReprendre = computed(() => {
    this.revisionMesures();
    const reprises = new Set(this.mesures.getRawValue().map((m) => m.mesure_uuid));
    return (this.mesuresRisque.value() ?? []).filter(
      (m) => m.statut !== 'ABANDONNEE' && !reprises.has(m.uuid),
    );
  });

  protected readonly formulaire = this.fb.group({
    type: this.fb.control<TypeEvaluation>('INITIALE'),
    periode: [new Date().getFullYear().toString()],
    date_evaluation: [this.aujourdhui],
    evenement_declencheur: [''],
    commentaire: [''],
    probabilite: this.fb.control<number | null>(null),
    evenement_attendu: [''],
    methode_estimation: [''],
    periode_historique: [''],
    source_probabilite: [''],
    niveau_confiance: [''],
    justification: [''],
    probabilite_residuelle: this.fb.control<number | null>(null),
    justification_probabilite_residuelle: [''],
    montant_residuel: this.fb.control<number | null>(null),
    justification_impact_residuel: [''],
    commentaire_residuel: [''],
    justification_perte: [''],
    limites_calcul: [''],
    impacts: this.fb.array([this.nouvelImpact()]),
    mesures: this.fb.array<GroupeMesure>([]),
  });
  protected readonly sourcesChoisies = signal<ReadonlySet<string>>(new Set());

  protected get impacts(): FormArray<GroupeImpact> {
    return this.formulaire.controls.impacts;
  }

  protected get mesures(): FormArray<GroupeMesure> {
    return this.formulaire.controls.mesures;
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

    // Nouvelle évaluation : reprise des mesures de la dernière évaluation validée, une seule fois.
    let repris = false;
    effect(() => {
      const precedente = this.precedente.value();
      if (!precedente || repris || this.mesures.length > 0) {
        return;
      }
      repris = true;
      this.remplirMesures(precedente.evaluation.mesures);
      this.mesuresReprises.set(
        precedente.evaluation.mesures.length ? precedente.evaluation.numero : null,
      );
    });
  }

  protected nouvelleMesure() {
    return this.fb.group({
      mesure_uuid: this.fb.control<string | null>(null),
      intitule: [''],
      objectif: [''],
      description: [''],
      responsable: [''],
      institution: [''],
      cout_estime: this.fb.control<number | null>(null),
      cout_reel: this.fb.control<number | null>(null),
      statut: this.fb.control<StatutMesure>('PLANIFIEE'),
      date_debut: [''],
      date_fin_prevue: [''],
      resultat: [''],
      indicateur: [''],
    });
  }

  protected ajouterMesure(): void {
    this.mesures.push(this.nouvelleMesure());
    this.revisionMesures.update((n) => n + 1);
  }

  protected retirerMesure(i: number): void {
    this.mesures.removeAt(i);
    this.revisionMesures.update((n) => n + 1);
  }

  /** Reprend une mesure du risque, dans son état d'exécution actuel ; l'évaluation la relie par son uuid. */
  protected reprendreMesure(evenement: Event): void {
    const liste = evenement.target as HTMLSelectElement;
    const uuid = liste.value;
    liste.value = '';
    if (!uuid) {
      return;
    }
    this.mesuresService.lire(uuid).subscribe(({ mesure: m }) => {
      if (m.statut === 'ABANDONNEE') {
        return;
      }
      const g = this.nouvelleMesure();
      g.patchValue({
        mesure_uuid: m.uuid,
        intitule: m.intitule,
        objectif: m.objectif ?? '',
        description: m.description,
        responsable: m.responsable ?? '',
        institution: m.institution ?? '',
        cout_estime: m.cout_estime,
        cout_reel: m.cout_execute,
        statut: m.statut,
        date_debut: m.date_debut ?? '',
        date_fin_prevue: m.date_fin_prevue ?? '',
        resultat: m.resultats ?? '',
        indicateur: m.indicateur ?? '',
      });
      this.mesures.push(g);
      this.revisionMesures.update((n) => n + 1);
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
      evenement_declencheur: texte(v.evenement_declencheur),
      commentaire: texte(v.commentaire),
      probabilite: v.probabilite,
      evenement_attendu: texte(v.evenement_attendu),
      methode_estimation: texte(v.methode_estimation),
      periode_historique: texte(v.periode_historique),
      source_probabilite: texte(v.source_probabilite),
      niveau_confiance: (texte(v.niveau_confiance) as 'FAIBLE' | 'MOYEN' | 'ELEVE' | null) ?? null,
      justification: texte(v.justification),
      probabilite_residuelle: v.probabilite_residuelle,
      justification_probabilite_residuelle: texte(v.justification_probabilite_residuelle),
      montant_residuel: v.montant_residuel,
      justification_impact_residuel: texte(v.justification_impact_residuel),
      commentaire_residuel: texte(v.commentaire_residuel),
      justification_perte: texte(v.justification_perte),
      limites_calcul: texte(v.limites_calcul),
      mesures: v.mesures.map((m) => ({
        mesure_uuid: m.mesure_uuid,
        intitule: m.intitule.trim(),
        objectif: texte(m.objectif),
        description: m.description.trim(),
        responsable: texte(m.responsable),
        institution: texte(m.institution),
        cout_estime: m.cout_estime,
        cout_reel: m.cout_reel,
        statut: m.statut,
        date_debut: texte(m.date_debut),
        date_fin_prevue: texte(m.date_fin_prevue),
        resultat: texte(m.resultat),
        indicateur: texte(m.indicateur),
      })),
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
      commentaire: e.commentaire ?? '',
      probabilite: e.probabilite,
      evenement_attendu: e.evenement_attendu ?? '',
      methode_estimation: e.methode_estimation ?? '',
      periode_historique: e.periode_historique ?? '',
      source_probabilite: e.source_probabilite ?? '',
      niveau_confiance: e.niveau_confiance ?? '',
      justification: e.justification ?? '',
      probabilite_residuelle: e.probabilite_residuelle,
      justification_probabilite_residuelle: e.justification_probabilite_residuelle ?? '',
      montant_residuel: e.montant_residuel,
      justification_impact_residuel: e.justification_impact_residuel ?? '',
      commentaire_residuel: e.commentaire_residuel ?? '',
      justification_perte: e.justification_perte ?? '',
      limites_calcul: e.limites_calcul ?? '',
    });
    this.remplirMesures(e.mesures);
    this.sourcesChoisies.set(new Set(e.sources.map((s) => s.uuid)));
  }

  private remplirMesures(mesures: MesureAttenuation[]): void {
    this.mesures.clear();
    for (const m of mesures) {
      const g = this.nouvelleMesure();
      g.patchValue({
        mesure_uuid: m.mesure_uuid ?? null,
        intitule: m.intitule,
        objectif: m.objectif ?? '',
        description: m.description,
        responsable: m.responsable ?? '',
        institution: m.institution ?? '',
        cout_estime: m.cout_estime ?? null,
        cout_reel: m.cout_reel ?? null,
        statut: m.statut,
        date_debut: m.date_debut ?? '',
        date_fin_prevue: m.date_fin_prevue ?? '',
        resultat: m.resultat ?? '',
        indicateur: m.indicateur ?? '',
      });
      this.mesures.push(g);
    }
    this.revisionMesures.update((n) => n + 1);
  }
}
