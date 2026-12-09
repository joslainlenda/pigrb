import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  CandidatDoublon,
  Demande,
  DemandeSaisie,
  EvenementHistorique,
  Structure,
  ValeurReferentiel,
} from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { DemandePubliqueService } from '../../public/enregistrement/demande-publique.service';
import { Icone } from '../../ui/icone';
import { ActionDemande, CorpsTransition, DEPARTS, DemandesService } from './demandes.service';
import {
  HEURE_KINSHASA,
  JOUR_KINSHASA,
  LIBELLES_STATUT_DEMANDE_INTERNE,
  joursDepuis,
} from './libelles';

type Fenetre = 'complement' | 'rejet' | 'acceptation' | 'correction';

const LIBELLES_CRITERE: Record<string, string> = {
  MATRICULE: 'Même matricule',
  NOM_PROCHE: 'Nom proche',
  DATE_NAISSANCE: 'Même date de naissance',
  TELEPHONE: 'Même téléphone',
  EMAIL: 'Même courriel',
};

/** Libellés des chemins de champs, pour l'historique des corrections. */
const LIBELLES_CHAMP: Record<string, string> = {
  'identite.nom': 'Nom',
  'identite.postnom': 'Postnom',
  'identite.prenom': 'Prénom',
  'identite.sexe': 'Sexe',
  'identite.date_naissance': 'Date de naissance',
  'identite.ville_naissance': 'Ville de naissance',
  'identite.pays_naissance': 'Pays de naissance',
  'identite.telephone': 'Téléphone',
  'identite.email': 'Courriel',
  'identite.adresse': 'Adresse',
  'administratif.matricule': 'Matricule',
  'administratif.matricule_statut': 'Statut du matricule',
  'administratif.bureau_uuid': 'Bureau',
  'administratif.grade_actuel_code': 'Grade actuel',
};

/**
 * Détail d'une demande et son traitement : prise en charge, correction, complément, décision.
 * Les boutons suivent le statut et les permissions ; l'API reste seule juge (périmètre,
 * séparation des fonctions, version).
 */
@Component({
  selector: 'pg-demande-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './demande-page.html',
  styleUrl: './demande-page.scss',
})
export class DemandePage {
  private readonly service = inject(DemandesService);
  private readonly publique = inject(DemandePubliqueService);
  private readonly session = inject(SessionService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_DEMANDE_INTERNE;
  protected readonly libellesCritere = LIBELLES_CRITERE;
  protected readonly peutTraiter = computed(() => this.session.possede('noyau.demande.traiter'));
  protected readonly peutDecider = computed(() => this.session.possede('noyau.demande.decider'));

  /** Demande et version (ETag) ; remplacées après chaque action réussie. */
  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly demande = computed<Demande | undefined>(() => this.lecture.value()?.demande);
  protected readonly saisie = computed<DemandeSaisie | undefined>(() => this.demande()?.donnees);

  protected readonly referentiels = rxResource({ stream: () => this.publique.referentiels() });
  protected readonly historique = rxResource({
    params: () => ({ uuid: this.uuid(), version: this.lecture.value()?.version }),
    stream: ({ params }) => this.service.historique(params.uuid),
  });
  protected readonly doublons = rxResource({
    params: () =>
      this.peutTraiter() ? { uuid: this.uuid(), v: this.lecture.value()?.version } : undefined,
    stream: ({ params }) => (params ? this.service.doublons(params.uuid) : of([])),
  });
  protected readonly photo = rxResource({
    params: () => this.demande()?.photo_uuid ?? undefined,
    stream: ({ params }) => (params ? this.service.lienDocument(params) : of(null)),
  });

  protected readonly agentsCandidats = computed(() =>
    (this.doublons.value() ?? []).filter((c) => c.type === 'AGENT'),
  );

  // --- Actions ---
  protected readonly fenetre = signal<Fenetre | null>(null);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  protected readonly motif = this.fb.control('', [Validators.required, Validators.minLength(5)]);
  protected readonly decision = this.fb.group({
    type: this.fb.control<'CREATION' | 'FUSION'>('CREATION'),
    agent_uuid: this.fb.control(''),
  });
  protected readonly correction = this.fb.group({
    identite: this.fb.group({
      nom: ['', Validators.required],
      postnom: ['', Validators.required],
      prenom: ['', Validators.required],
      sexe: ['M' as 'M' | 'F'],
      date_naissance: ['', Validators.required],
      ville_naissance: [''],
      pays_naissance: [''],
      telephone: ['', Validators.required],
      email: ['', [Validators.required, Validators.email]],
      adresse: [''],
    }),
    administratif: this.fb.group({
      matricule: ['', Validators.required],
      bureau_uuid: ['', Validators.required],
      grade_actuel_code: [''],
    }),
    commentaire: ['', [Validators.required, Validators.minLength(5)]],
  });

  constructor() {
    // Sans agent ressemblant, une fusion n'a pas de cible.
    effect(() => {
      if (!this.agentsCandidats().length) {
        this.decision.controls.type.setValue('CREATION');
      }
    });
  }

  protected possible(action: ActionDemande): boolean {
    const statutActuel = this.demande()?.statut;
    const permis =
      action === 'accepter' || action === 'rejeter' ? this.peutDecider() : this.peutTraiter();
    return permis && !!statutActuel && DEPARTS[action].includes(statutActuel);
  }

  protected ouvrir(fenetre: Fenetre): void {
    this.fenetre.set(fenetre);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.annonce.set(null);
    this.motif.reset('');
    if (fenetre === 'correction') {
      this.preparerCorrection();
    }
    if (fenetre === 'acceptation') {
      const premier = this.agentsCandidats()[0];
      this.decision.reset({ type: 'CREATION', agent_uuid: premier?.uuid ?? '' });
    }
  }

  protected fermer(): void {
    this.fenetre.set(null);
    this.erreur.set(null);
    this.erreursChamps.set([]);
  }

  protected prendreEnCharge(): void {
    this.transition({ action: 'prendre_en_charge' }, 'Demande prise en charge.');
  }

  protected demanderComplement(): void {
    if (this.motif.invalid) {
      this.motif.markAsTouched();
      return;
    }
    this.transition(
      { action: 'demander_complement', motif: this.motif.value.trim() },
      'Complément demandé : le demandeur a reçu par courriel un lien valable 20 jours.',
    );
  }

  protected rejeter(): void {
    if (this.motif.invalid) {
      this.motif.markAsTouched();
      return;
    }
    this.transition({ action: 'rejeter', motif: this.motif.value.trim() }, 'Demande rejetée.');
  }

  protected accepter(): void {
    const { type, agent_uuid } = this.decision.getRawValue();
    if (type === 'FUSION' && !agent_uuid) {
      this.erreur.set('Choisissez la fiche agent à compléter.');
      return;
    }
    this.transition(
      type === 'FUSION'
        ? { action: 'accepter', decision: 'FUSION', agent_uuid }
        : { action: 'accepter', decision: 'CREATION' },
      type === 'FUSION'
        ? 'Demande acceptée : la fiche agent existante a été complétée.'
        : 'Demande acceptée : la fiche agent a été créée.',
    );
  }

  protected corriger(): void {
    const lu = this.lecture.value();
    if (!lu || this.correction.invalid) {
      this.correction.markAllAsTouched();
      return;
    }
    const valeurs = this.correction.getRawValue();
    const actuelle = lu.demande.donnees as DemandeSaisie;
    const corrections: DemandeSaisie = {
      ...actuelle,
      identite: { ...actuelle.identite, ...valeurs.identite },
      administratif: {
        ...actuelle.administratif,
        ...valeurs.administratif,
        grade_actuel_code: valeurs.administratif.grade_actuel_code || undefined,
      },
      confirmation_exactitude: true,
    };
    this.executer(
      this.service.corriger(lu.demande.uuid!, lu.version, corrections, valeurs.commentaire.trim()),
      'Corrections enregistrées et inscrites à l’historique.',
    );
  }

  private transition(corps: CorpsTransition, succes: string): void {
    const lu = this.lecture.value();
    if (!lu) {
      return;
    }
    this.executer(this.service.transition(lu.demande.uuid!, lu.version, corps), succes);
  }

  private executer(requete: ReturnType<DemandesService['transition']>, succes: string): void {
    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);
    requete.subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.lecture.set(nouvelle);
        this.fenetre.set(null);
        this.annonce.set(succes);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        if (statut(e) === 412) {
          this.versionDepassee.set(true);
        }
        this.erreur.set(
          p?.detail ??
            (statut(e) === 422
              ? 'Certaines valeurs sont invalides.'
              : 'L’action n’a pas pu aboutir. Réessayez dans un instant.'),
        );
        this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
      },
    });
  }

  protected recharger(): void {
    this.versionDepassee.set(false);
    this.erreur.set(null);
    this.fenetre.set(null);
    this.lecture.reload();
  }

  private preparerCorrection(): void {
    const s = this.saisie();
    if (!s) {
      return;
    }
    this.correction.reset({
      identite: {
        nom: s.identite.nom,
        postnom: s.identite.postnom,
        prenom: s.identite.prenom,
        sexe: s.identite.sexe,
        date_naissance: s.identite.date_naissance,
        ville_naissance: s.identite.ville_naissance ?? '',
        pays_naissance: s.identite.pays_naissance ?? '',
        telephone: s.identite.telephone,
        email: s.identite.email,
        adresse: s.identite.adresse ?? '',
      },
      administratif: {
        matricule: s.administratif.matricule,
        bureau_uuid: s.administratif.bureau_uuid,
        grade_actuel_code: s.administratif.grade_actuel_code ?? '',
      },
      commentaire: '',
    });
  }

  // --- Affichage ---

  /** Bureaux actifs, groupés par division, pour la correction. */
  protected readonly divisions = computed<Structure[]>(
    () => this.referentiels.value()?.structures?.enfants ?? [],
  );

  protected libelle(liste: keyof Omit<ReferentielsListes, never>, code: unknown): string {
    if (code === null || code === undefined || code === '') {
      return '—';
    }
    const valeurs: ValeurReferentiel[] = this.referentiels.value()?.[liste] ?? [];
    return valeurs.find((v) => v.code === code)?.libelle ?? String(code);
  }

  protected structure(uuid: string | undefined): string {
    const trouver = (s: Structure | undefined): Structure | undefined =>
      !s ? undefined : s.uuid === uuid ? s : (s.enfants ?? []).map(trouver).find(Boolean);
    const s = trouver(this.referentiels.value()?.structures);
    return s ? `${s.code} · ${s.libelle}` : (this.demande()?.bureau?.code ?? '—');
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected anciennete(): number {
    return joursDepuis(this.demande()?.soumise_le);
  }

  protected texte(valeur: unknown): string {
    if (valeur === null || valeur === undefined || valeur === '') {
      return '—';
    }
    if (typeof valeur === 'boolean') {
      return valeur ? 'Oui' : 'Non';
    }
    return String(valeur);
  }

  protected libelleStatut(code: string | null | undefined): string {
    return (
      (code && (LIBELLES_STATUT_DEMANDE_INTERNE as Record<string, string>)[code]) || (code ?? '')
    );
  }

  protected libelleChamp(chemin: string): string {
    return LIBELLES_CHAMP[chemin] ?? chemin;
  }

  protected corrections(e: EvenementHistorique): { champ: string; avant: string; apres: string }[] {
    return Object.entries(
      (e.corrections ?? {}) as Record<string, { avant?: unknown; apres?: unknown }>,
    ).map(([chemin, v]) => ({
      champ: this.libelleChamp(chemin),
      avant: this.texte(v.avant),
      apres: this.texte(v.apres),
    }));
  }

  protected scorePourcent(c: CandidatDoublon): number {
    return Math.round((c.score ?? 0) * 100);
  }

  protected percu(type: string): string {
    const r = this.saisie()?.remuneration?.find((e) => e.type_code === type);
    return r ? (r.percu ? 'Perçu' : 'Non perçu') : '—';
  }
}

/** Listes de valeurs des référentiels publics (clés de ReferentielsPublics hors structures). */
interface ReferentielsListes {
  grades: unknown;
  niveaux_etudes: unknown;
  etats_civils: unknown;
  positions_administratives: unknown;
  banques: unknown;
  types_remuneration: unknown;
}
