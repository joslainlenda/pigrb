import { Component, computed, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  ActionFiche,
  EtapeFiche,
  FicheRisque,
  SourceFiche,
  SourceSaisie,
  StatutCircuit,
} from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { HEURE_KINSHASA, JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import {
  ACTIONS_CIRCUIT,
  ETAPES_CIRCUIT,
  LIBELLES_CHAMP_FICHE,
  LIBELLES_CIRCUIT,
  LIBELLES_COMMENTAIRE,
  LIBELLES_ETAPE,
  LIBELLES_HORIZON,
  LIBELLES_RISQUE,
  LIBELLES_SOURCE,
  LIBELLES_TENDANCE,
} from './libelles';
import { EvaluationService } from '../evaluation/evaluation.service';
import {
  LIBELLES_STATUT_EVALUATION,
  LIBELLES_TYPE_EVALUATION,
  montant,
} from '../evaluation/libelles';
import { MesureService } from '../mesures/mesure.service';
import { MesuresRisque } from '../mesures/mesures-risque';
import { FicheVersionnee, RegistreService } from './registre.service';

type Onglet = 'fiche' | 'evaluations' | 'mesures' | 'sources' | 'commentaires' | 'historique';

const ACTIONS_ORDONNEES: ActionFiche[] = [
  'soumettre',
  'valider_technique',
  'valider',
  'demander_correction',
  'cloturer',
];

/**
 * Fiche de risque : données, sources, commentaires et historique ; boutons du circuit selon
 * les actions que l'API déclare possibles pour le compte (elle reste seule juge).
 */
@Component({
  selector: 'pg-risque-page',
  imports: [ReactiveFormsModule, RouterLink, Icone, MesuresRisque],
  templateUrl: './risque-page.html',
  styleUrl: './risque-page.scss',
})
export class RisquePage {
  private readonly service = inject(RegistreService);
  private readonly evaluationService = inject(EvaluationService);
  private readonly mesureService = inject(MesureService);
  private readonly session = inject(SessionService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesCircuit = LIBELLES_CIRCUIT;
  protected readonly libellesRisque = LIBELLES_RISQUE;
  protected readonly libellesHorizon = LIBELLES_HORIZON;
  protected readonly libellesTendance = LIBELLES_TENDANCE;
  protected readonly libellesCommentaire = LIBELLES_COMMENTAIRE;
  protected readonly libellesSource = LIBELLES_SOURCE;
  protected readonly actionsCircuit = ACTIONS_CIRCUIT;
  protected readonly etapesCircuit = ETAPES_CIRCUIT;
  protected readonly libellesStatutEvaluation = LIBELLES_STATUT_EVALUATION;
  protected readonly libellesTypeEvaluation = LIBELLES_TYPE_EVALUATION;
  protected readonly montant = montant;
  protected readonly aujourdhui = new Date().toISOString().slice(0, 10);

  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly fiche = computed<FicheRisque | undefined>(() => this.lecture.value()?.fiche);
  private readonly version = computed(() => this.lecture.value()?.version);

  protected readonly historique = rxResource({
    params: () => (this.version() ? { uuid: this.uuid(), version: this.version() } : undefined),
    stream: ({ params }) => this.service.historique(params.uuid),
  });
  protected readonly commentaires = rxResource({
    params: () => (this.version() ? { uuid: this.uuid(), version: this.version() } : undefined),
    stream: ({ params }) => this.service.commentaires(params.uuid),
  });
  /** Évaluations visibles (étape 5b) ; seules les fiches validées en reçoivent. */
  protected readonly evaluations = rxResource({
    params: () => (this.version() ? { uuid: this.uuid(), version: this.version() } : undefined),
    stream: ({ params }) => this.evaluationService.lister(params.uuid),
  });
  protected readonly evaluateur = computed(() => this.session.possede('pigrb.risque.evaluer'));
  /** Mesures d'atténuation et leur synthèse (étape 5c) ; seules les fiches validées en reçoivent. */
  protected readonly mesures = rxResource({
    params: () => (this.version() ? { uuid: this.uuid(), version: this.version() } : undefined),
    stream: ({ params }) => this.mesureService.lister(params.uuid),
  });
  protected readonly gestionnaireMesures = computed(() =>
    this.session.possede('pigrb.mesure.gerer'),
  );
  protected readonly sources = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.sources(params),
  });

  protected readonly modifiable = computed(() => !!this.fiche()?.actions.includes('modifier'));
  protected readonly actions = computed(() =>
    ACTIONS_ORDONNEES.filter((a) => this.fiche()?.actions.includes(a)),
  );
  /** Seuls les participants au circuit commentent (l'API le vérifie aussi sur la structure). */
  protected readonly peutCommenter = computed(() =>
    ['pigrb.risque.saisir', 'pigrb.risque.valider_technique', 'pigrb.risque.valider'].some((p) =>
      this.session.possede(p),
    ),
  );

  protected readonly onglet = signal<Onglet>('fiche');
  protected readonly onglets = computed(() => [
    { cle: 'fiche' as const, libelle: 'Fiche' },
    {
      cle: 'evaluations' as const,
      libelle: `Évaluations (${this.evaluations.value()?.donnees.length ?? 0})`,
    },
    {
      cle: 'mesures' as const,
      libelle: `Mesures (${this.mesures.value()?.donnees.length ?? 0})`,
    },
    { cle: 'sources' as const, libelle: `Sources (${this.sources.value()?.length ?? 0})` },
    {
      cle: 'commentaires' as const,
      libelle: `Commentaires (${this.commentaires.value()?.length ?? 0})`,
    },
    { cle: 'historique' as const, libelle: 'Historique' },
  ]);

  // --- Circuit ---
  protected readonly fenetre = signal<ActionFiche | null>(null);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);
  protected readonly motif = this.fb.control('', [Validators.maxLength(2000)]);

  /** Motif exigé : demande de correction, clôture, et nouvelle soumission après correction. */
  protected motifObligatoire(action: ActionFiche): boolean {
    return (
      ACTIONS_CIRCUIT[action].motif === 'obligatoire' ||
      (action === 'soumettre' && this.fiche()?.statut_circuit === 'A_CORRIGER')
    );
  }

  protected ouvrir(action: ActionFiche): void {
    this.fenetre.set(action);
    this.reinitialiserMessages();
    this.motif.reset('');
  }

  protected fermer(): void {
    this.fenetre.set(null);
    this.reinitialiserMessages();
  }

  protected confirmer(): void {
    const action = this.fenetre();
    const lu = this.lecture.value();
    if (!action || !lu) {
      return;
    }
    const motif = this.motif.value.trim();
    if (this.motifObligatoire(action) && motif.length < 5) {
      this.erreur.set('Le motif est obligatoire (5 caractères au moins).');
      return;
    }
    this.executer(
      this.service.transition(lu.fiche.uuid, lu.version, action, motif || undefined),
      ACTIONS_CIRCUIT[action].succes,
    );
  }

  private executer(requete: Observable<FicheVersionnee>, succes: string): void {
    this.envoi.set(true);
    this.reinitialiserMessages();
    requete.subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.lecture.set(nouvelle);
        this.fenetre.set(null);
        this.annonce.set(succes);
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  protected recharger(): void {
    this.reinitialiserMessages();
    this.fenetre.set(null);
    this.lecture.reload();
  }

  // --- Commentaires ---
  protected readonly commentaire = this.fb.control('', [
    Validators.required,
    Validators.minLength(2),
    Validators.maxLength(2000),
  ]);

  protected commenter(): void {
    if (this.commentaire.invalid) {
      this.commentaire.markAsTouched();
      return;
    }
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.commenter(this.uuid(), this.commentaire.value.trim()).subscribe({
      next: () => {
        this.envoi.set(false);
        this.commentaire.reset('');
        this.commentaires.reload();
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  // --- Sources ---
  protected readonly ajoutSource = signal(false);
  protected readonly fichier = signal<File | null>(null);
  protected readonly source = this.fb.group({
    type: this.fb.control<SourceSaisie['type']>('EN_LIGNE'),
    institution: [''],
    url: [''],
    date_consultation: [new Date().toISOString().slice(0, 10)],
    date_document: [''],
    version_document: [''],
    commentaire: [''],
  });

  protected choisirFichier(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    this.fichier.set(champ.files?.[0] ?? null);
  }

  protected ajouterSource(): void {
    const v = this.source.getRawValue();
    const vide = (x: string): string | null => x.trim() || null;
    if (!v.institution.trim() || !v.date_consultation) {
      this.erreur.set(
        'L’institution source et la date de réception ou de consultation sont obligatoires.',
      );
      return;
    }
    if (v.type !== 'EN_LIGNE' && !this.fichier()) {
      this.erreur.set('Joignez le fichier de la source.');
      return;
    }
    const saisie: SourceSaisie = {
      type: v.type,
      institution: v.institution.trim(),
      url: v.type === 'EN_LIGNE' ? vide(v.url) : null,
      date_consultation: v.date_consultation,
      date_document: v.type === 'DOCUMENT' ? vide(v.date_document) : null,
      version_document: v.type === 'DOCUMENT' ? vide(v.version_document) : null,
      commentaire: vide(v.commentaire),
    };
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service
      .ajouterSource(this.uuid(), saisie, v.type === 'EN_LIGNE' ? null : this.fichier())
      .subscribe({
        next: () => {
          this.envoi.set(false);
          this.ajoutSource.set(false);
          this.source.reset({ type: 'EN_LIGNE', date_consultation: this.aujourdhui });
          this.fichier.set(null);
          this.annonce.set('Source ajoutée.');
          this.sources.reload();
        },
        error: (e: unknown) => this.signalerErreur(e),
      });
  }

  protected retirerSource(s: SourceFiche): void {
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.retirerSource(this.uuid(), s.uuid).subscribe({
      next: () => {
        this.envoi.set(false);
        this.annonce.set('Source retirée.');
        this.sources.reload();
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  protected ouvrirFichier(s: SourceFiche): void {
    this.reinitialiserMessages();
    this.service.lienSource(this.uuid(), s.uuid).subscribe({
      next: (url) => window.open(url, '_blank', 'noopener'),
      error: (e: unknown) =>
        this.erreur.set(
          statut(e) === 409
            ? 'Le fichier est en cours d’analyse antivirus : il sera consultable une fois déclaré sain.'
            : 'Le fichier n’a pas pu être ouvert.',
        ),
    });
  }

  // --- Affichage ---

  /** Position de chaque étape de la frise par rapport au statut actuel. */
  protected etat(etape: StatutCircuit): 'fait' | 'courant' | 'a-venir' {
    const actuel = this.fiche()?.statut_circuit;
    const rang = (s: StatutCircuit | undefined): number =>
      s === 'A_CORRIGER' ? 0 : ETAPES_CIRCUIT.indexOf(s ?? 'BROUILLON');
    if (actuel === etape || (actuel === 'A_CORRIGER' && etape === 'BROUILLON')) {
      return 'courant';
    }
    return ETAPES_CIRCUIT.indexOf(etape) < rang(actuel) ? 'fait' : 'a-venir';
  }

  protected libelleEtape(e: EtapeFiche): string {
    return LIBELLES_ETAPE[e.action] ?? e.action;
  }

  protected modifications(e: EtapeFiche): { champ: string; avant: string; apres: string }[] {
    return Object.entries(e.modifications ?? {}).map(([champ, v]) => ({
      champ: LIBELLES_CHAMP_FICHE[champ] ?? champ,
      avant: this.valeurChamp(champ, v.avant),
      apres: this.valeurChamp(champ, v.apres),
    }));
  }

  /** Valeur d'un champ de l'historique, traduite quand elle a un libellé connu. */
  private valeurChamp(champ: string, valeur: unknown): string {
    const libelles: Record<string, Record<string | number, string>> = {
      tendance: LIBELLES_TENDANCE,
      statut_risque: LIBELLES_RISQUE,
      horizon_temporel: LIBELLES_HORIZON,
    };
    const code = typeof valeur === 'string' || typeof valeur === 'number' ? valeur : null;
    return (code !== null && libelles[champ]?.[code]) || this.texte(valeur);
  }

  protected texte(valeur: unknown): string {
    return valeur === null || valeur === undefined || valeur === '' ? '—' : String(valeur);
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected taille(octets: number): string {
    return octets < 1024 * 1024
      ? `${Math.max(1, Math.round(octets / 1024))} Ko`
      : `${(octets / 1024 / 1024).toFixed(1).replace('.', ',')} Mo`;
  }

  private signalerErreur(e: unknown): void {
    this.envoi.set(false);
    const p = probleme(e);
    this.versionDepassee.set(statut(e) === 412);
    this.erreur.set(
      p?.detail ??
        (statut(e) === 422
          ? 'Certaines valeurs sont invalides.'
          : 'L’action n’a pas pu aboutir. Réessayez dans un instant.'),
    );
    this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
  }

  private reinitialiserMessages(): void {
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }
}
