import { NgTemplateOutlet } from '@angular/common';
import { Component, computed, inject, input, signal } from '@angular/core';
import { rxResource } from '../../ui/ressource';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { of } from 'rxjs';
import type { Agent, AgentSaisie, StatutAgent, ValeurReferentiel } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { Camera, cameraDisponible } from '../../public/enregistrement/camera';
import { Avatar } from '../../ui/avatar';
import { Icone } from '../../ui/icone';
import { LIBELLES_STATUT as LIBELLES_STATUT_COMPTE } from '../comptes/comptes-page';
import { HEURE_KINSHASA, JOUR_KINSHASA } from '../demandes/libelles';
import { AgentAffectations } from './agent-affectations';
import { AgentComptes } from './agent-comptes';
import { AgentFamille } from './agent-famille';
import { AgentRemuneration } from './agent-remuneration';
import { AgentsService, LIBELLES_STATUT_AGENT, aujourdhui } from './agents.service';
import { EtatAction } from './etat-action';

type Onglet = 'carriere' | 'affectations' | 'famille' | 'remuneration' | 'comptes';
type Bloc = 'identite' | 'administratif' | 'formation' | 'position';
type Liste = 'grades' | 'niveaux_etudes' | 'positions_administratives' | 'etats_civils' | 'banques';

/**
 * Fiche complète d'un agent. Les onglets sensibles (famille, rémunération, comptes) n'existent
 * que si l'API les a renvoyés, c'est-à-dire avec noyau.agent.consulter_sensible sur sa structure.
 */
@Component({
  selector: 'pg-agent-page',
  imports: [
    NgTemplateOutlet,
    ReactiveFormsModule,
    RouterLink,
    Icone,
    Avatar,
    Camera,
    AgentAffectations,
    AgentFamille,
    AgentRemuneration,
    AgentComptes,
  ],
  templateUrl: './agent-page.html',
  styleUrl: './agent-page.scss',
})
export class AgentPage {
  private readonly service = inject(AgentsService);
  private readonly session = inject(SessionService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_AGENT;
  protected readonly libellesCompte = LIBELLES_STATUT_COMPTE;
  protected readonly statuts = Object.keys(LIBELLES_STATUT_AGENT) as StatutAgent[];
  protected readonly peutGerer = computed(() => this.session.possede('noyau.agent.gerer'));
  protected readonly peutGererSensible = computed(() =>
    this.session.possede('noyau.agent.gerer_sensible'),
  );
  protected readonly camera = cameraDisponible();

  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly agent = computed<Agent | undefined>(() => this.lecture.value()?.valeur);
  protected readonly sensible = computed(() => this.agent()?.famille !== undefined);
  protected readonly referentiels = rxResource({ stream: () => this.service.referentiels$ });
  protected readonly photo = rxResource({
    params: () => this.agent()?.photo_uuid ?? undefined,
    stream: ({ params }) => (params ? this.service.lienDocument(params) : of(null)),
  });

  protected readonly onglet = signal<Onglet>('carriere');
  protected readonly onglets = computed(() => {
    const liste: { cle: Onglet; libelle: string }[] = [
      { cle: 'carriere', libelle: 'Identité et carrière' },
      { cle: 'affectations', libelle: 'Affectations et transferts' },
    ];
    if (this.sensible()) {
      liste.push(
        { cle: 'famille', libelle: 'Famille' },
        { cle: 'remuneration', libelle: 'Rémunération' },
        { cle: 'comptes', libelle: 'Comptes bancaires' },
      );
    }
    return liste;
  });

  protected readonly action = new EtatAction();
  protected readonly edition = signal<Bloc | null>(null);
  protected readonly panneau = signal<'statut' | null>(null);
  protected readonly cameraOuverte = signal(false);

  protected readonly formulaires = {
    identite: this.fb.group({
      nom: ['', Validators.required],
      postnom: ['', Validators.required],
      prenom: ['', Validators.required],
      sexe: ['M' as 'M' | 'F'],
      date_naissance: ['', Validators.required],
      ville_naissance: [''],
      pays_naissance: [''],
      telephone: [''],
      email: ['', Validators.email],
      adresse: [''],
    }),
    administratif: this.fb.group({
      matricule: ['', Validators.required],
      date_arrete_admission: [''],
      grade_engagement_code: [''],
      reference_arrete_admission: [''],
      grade_actuel_code: [''],
      reference_avancement_grade: [''],
    }),
    formation: this.fb.group({
      niveau_etudes_code: [''],
      domaine_etudes: [''],
      formation_complementaire: [''],
      besoin_formation: [false],
      domaine_formation_souhaite: [''],
    }),
    position: this.fb.group({ position_administrative_code: ['', Validators.required] }),
  };

  protected readonly formulaireStatut = this.fb.group({
    statut: ['ACTIF' as StatutAgent, Validators.required],
    date_statut: ['', Validators.required],
    motif: [''],
  });

  protected modifierBloc(bloc: Bloc): void {
    const a = this.agent();
    if (!a) {
      return;
    }
    this.action.effacer();
    this.panneau.set(null);
    const valeurs: Record<Bloc, object> = {
      identite: a.identite ?? {},
      administratif: { ...a.administratif, matricule: a.administratif?.matricule ?? 'N.U' },
      formation: a.formation ?? {},
      position: a.position ?? {},
    };
    // Les valeurs nulles de l'API deviennent des champs vides.
    const propres = Object.fromEntries(
      Object.entries(valeurs[bloc]).map(([k, v]) => [
        k,
        v ?? (k === 'besoin_formation' ? false : ''),
      ]),
    );
    this.formulaires[bloc].reset();
    this.formulaires[bloc].patchValue(propres);
    this.edition.set(bloc);
  }

  protected enregistrerBloc(bloc: Bloc): void {
    const lu = this.lecture.value();
    const formulaire = this.formulaires[bloc];
    if (!lu || formulaire.invalid) {
      formulaire.markAllAsTouched();
      return;
    }
    const corps = { [bloc]: formulaire.getRawValue() } as AgentSaisie;
    this.action.executer(
      this.service.modifier(lu.valeur.uuid!, lu.version, corps),
      'Modifications enregistrées.',
      (nouvelle) => {
        this.lecture.set(nouvelle);
        this.edition.set(null);
      },
    );
  }

  protected ouvrirStatut(): void {
    this.action.effacer();
    this.edition.set(null);
    this.formulaireStatut.reset({
      statut: this.agent()?.statut ?? 'ACTIF',
      date_statut: aujourdhui(),
      motif: '',
    });
    this.panneau.set('statut');
  }

  protected changerStatut(): void {
    const a = this.agent();
    if (!a || this.formulaireStatut.invalid) {
      this.formulaireStatut.markAllAsTouched();
      return;
    }
    const v = this.formulaireStatut.getRawValue();
    this.action.executer(
      this.service.changerStatut(a.uuid!, v.statut, v.date_statut, v.motif.trim()),
      v.statut === 'ACTIF'
        ? 'Statut enregistré.'
        : 'Statut enregistré ; les comptes utilisateurs de l’agent sont désactivés.',
      (nouvelle) => {
        this.lecture.set(nouvelle);
        this.panneau.set(null);
      },
    );
  }

  protected photoChoisie(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    const fichier = champ.files?.[0];
    champ.value = '';
    if (fichier) {
      this.envoyerPhoto(fichier);
    }
  }

  protected envoyerPhoto(fichier: File): void {
    this.cameraOuverte.set(false);
    const a = this.agent();
    if (!a) {
      return;
    }
    this.action.executer(
      this.service.remplacerPhoto(a.uuid!, fichier, fichier.name || 'photo.jpg'),
      'Photo reçue : elle s’affichera après l’analyse antivirus.',
      () => {
        this.lecture.reload();
        // Sa propre photo : l'avatar du menu suit dès que la photo est déclarée saine.
        if (a.uuid === this.session.compte()?.agent?.uuid) {
          this.session.actualiser();
        }
      },
    );
  }

  protected recharger(): void {
    this.action.effacer();
    this.edition.set(null);
    this.lecture.reload();
  }

  /** Après une écriture d'un onglet qui change la fiche (famille : nouvelle version). */
  protected ficheModifiee(): void {
    this.lecture.reload();
  }

  // --- Affichage ---

  protected valeurs(liste: Liste): ValeurReferentiel[] {
    return this.referentiels.value()?.[liste] ?? [];
  }

  protected libelle(liste: Liste, code: string | null | undefined): string {
    if (!code) {
      return '—';
    }
    return this.valeurs(liste).find((v) => v.code === code)?.libelle ?? code;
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
}
