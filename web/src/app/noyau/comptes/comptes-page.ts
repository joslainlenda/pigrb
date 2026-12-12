import { BandeauStatistiques } from '../statistiques/bandeau-statistiques';
import { Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { rxResource } from '../../ui/ressource';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { debounceTime, map } from 'rxjs';
import { veilleDe, veilleKinshasa } from '../../api/dates';
import { probleme, statut } from '../../api/probleme';
import type {
  Attribution,
  Compte,
  CompteAvecLien,
  LienActivation,
  StatutCompte,
} from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { ACTIONS_PAR_STATUT, ActionCompte, ComptesService } from './comptes.service';
import { AttributionForm } from './attribution-form';
import { CreationCompte } from './creation-compte';
import { LienQr } from './lien-qr';
import { Avatar } from '../../ui/avatar';
import { Icone } from '../../ui/icone';

export const LIBELLES_STATUT: Record<StatutCompte, string> = {
  ACTIF: 'Actif',
  EN_ATTENTE_ACTIVATION: "En attente d'activation",
  DESACTIVE: 'Désactivé',
  REVOQUE: 'Révoqué',
};

export const LIBELLES_ACTION: Record<
  ActionCompte,
  { bouton: string; confirmation: string; succes: string }
> = {
  activer: { bouton: 'Réactiver', confirmation: 'Réactiver le compte', succes: 'Compte réactivé.' },
  desactiver: {
    bouton: 'Désactiver',
    confirmation: 'Désactiver le compte',
    succes: 'Compte désactivé ; ses sessions sont fermées.',
  },
  reinitialiser: {
    bouton: 'Envoyer un nouveau lien',
    confirmation: 'Envoyer le lien',
    succes: 'Nouveau lien émis (valable 24 heures) ; le compte est déverrouillé.',
  },
  revoquer: {
    bouton: 'Révoquer',
    confirmation: 'Révoquer définitivement',
    succes: 'Compte révoqué ; ses rôles ont pris fin.',
  },
};

const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});

/** Comptes utilisateurs du périmètre : liste, détail dépliable, actions motivées et création. */
@Component({
  selector: 'pg-comptes-page',
  imports: [
    ReactiveFormsModule,
    FormsModule,
    CreationCompte,
    LienQr,
    AttributionForm,
    Icone,
    Avatar,
    BandeauStatistiques,
  ],
  templateUrl: './comptes-page.html',
  styleUrl: './comptes-page.scss',
})
export class ComptesPage {
  private readonly service = inject(ComptesService);
  private readonly session = inject(SessionService);

  protected readonly libellesStatut = LIBELLES_STATUT;
  protected readonly libellesAction = LIBELLES_ACTION;
  protected readonly statuts = Object.keys(LIBELLES_STATUT) as StatutCompte[];
  protected readonly peutGerer = computed(() => this.session.possede('noyau.compte.gerer'));
  protected readonly peutAttribuer = computed(() => this.session.possede('noyau.role.attribuer'));

  // Filtres et page.
  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly q = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );
  protected readonly statutFiltre = signal<StatutCompte | ''>('');
  protected readonly roleFiltre = signal('');
  protected readonly page = signal(1);
  protected readonly menuFiltres = signal(false);
  protected readonly nombreFiltres = computed(
    () => (this.statutFiltre() ? 1 : 0) + (this.roleFiltre() ? 1 : 0),
  );

  /** Vue des utilisateurs connectés (session active dans les dernières minutes). */
  protected readonly enLigne = signal(false);

  protected readonly comptes = rxResource({
    params: () => ({
      q: this.q(),
      statut: this.statutFiltre(),
      role: this.roleFiltre(),
      page: this.page(),
      enLigne: this.enLigne(),
    }),
    stream: ({ params }) => this.service.lister(params),
  });
  /** Nombre d'utilisateurs connectés, pour le bouton de la barre d'outils. */
  protected readonly connectes = rxResource({
    stream: () =>
      this.service
        .lister({ q: '', statut: '', role: '', page: 1, enLigne: true }, 1)
        .pipe(map((p) => p.meta?.total ?? 0)),
  });
  protected readonly roles = rxResource({ stream: () => this.service.roles() });

  protected readonly pages = computed(() => {
    const meta = this.comptes.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  // Ligne dépliée et action en cours de saisie.
  protected readonly ouvert = signal<string | null>(null);
  protected readonly actionEnCours = signal<ActionCompte | null>(null);
  /** Lien d'activation à remettre en code QR, montré une seule fois. */
  protected readonly lienRemis = signal<{
    lien: LienActivation;
    identifiant: string;
    nom: string;
    titre: string;
  } | null>(null);
  protected readonly motif = signal('');
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly annonce = signal<string | null>(null);
  protected readonly creationOuverte = signal(false);

  // Rôles : formulaire d'attribution ouvert, fin d'attribution en cours de saisie.
  protected readonly attributionOuverte = signal(false);
  protected readonly finEnCours = signal<string | null>(null);
  protected readonly motifFin = signal('');

  constructor() {
    // Toute nouvelle recherche repart de la première page.
    this.recherche.valueChanges.subscribe(() => this.page.set(1));

    // Les connexions changent sans action de l'utilisateur : rafraîchissement chaque minute.
    const minuterie = setInterval(() => {
      this.connectes.reload();
      if (this.enLigne()) {
        this.comptes.reload();
      }
    }, 60_000);
    inject(DestroyRef).onDestroy(() => clearInterval(minuterie));
  }

  protected effacerFiltres(): void {
    this.statutFiltre.set('');
    this.roleFiltre.set('');
    this.page.set(1);
  }

  protected filtrerStatut(valeur: string): void {
    this.statutFiltre.set(valeur as StatutCompte | '');
    this.page.set(1);
  }

  protected filtrerRole(valeur: string): void {
    this.roleFiltre.set(valeur);
    this.page.set(1);
  }

  protected basculer(compte: Compte): void {
    this.ouvert.set(this.ouvert() === compte.uuid ? null : (compte.uuid ?? null));
    this.preparer(null);
    this.attributionOuverte.set(false);
    this.preparerFin(null);
  }

  protected peutGererRoles(compte: Compte): boolean {
    return this.peutAttribuer() && !this.estMoi(compte) && compte.statut !== 'REVOQUE';
  }

  protected roleAttribue(attribution: Attribution): void {
    this.attributionOuverte.set(false);
    this.annonce.set(
      `Rôle ${attribution.role_libelle} attribué sur ${attribution.perimetre?.code}.`,
    );
    this.comptes.reload();
  }

  protected preparerFin(attributionUuid: string | null): void {
    this.finEnCours.set(attributionUuid);
    this.motifFin.set('');
    this.erreur.set(null);
  }

  /**
   * Fin immédiate : la date de fin étant incluse, c'est la veille. Pour un rôle attribué le jour
   * même ou à venir, c'est la veille de son début, ce qui l'annule.
   */
  protected terminer(attribution: Attribution): void {
    const motif = this.motifFin().trim();
    if (!attribution.uuid || motif.length < 3 || this.envoi()) {
      this.erreur.set('Indiquez un motif (3 caractères au moins).');
      return;
    }
    const veille = veilleKinshasa();
    const dateFin =
      attribution.date_debut && attribution.date_debut > veille
        ? veilleDe(attribution.date_debut)
        : veille;

    this.envoi.set(true);
    this.service.terminer(attribution.uuid, dateFin, motif).subscribe({
      next: () => {
        this.envoi.set(false);
        this.preparerFin(null);
        this.annonce.set(`Fin du rôle ${attribution.role_libelle} enregistrée.`);
        this.comptes.reload();
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.erreur.set(
          Object.values(probleme(e)?.erreurs ?? {})
            .flat()
            .join(' ') ||
            probleme(e)?.detail ||
            "La fin du rôle n'a pas pu être enregistrée.",
        );
      },
    });
  }

  protected preparer(action: ActionCompte | null): void {
    this.actionEnCours.set(action);
    this.motif.set('');
    this.erreur.set(null);
  }

  protected actions(compte: Compte): ActionCompte[] {
    if (!this.peutGerer() || !compte.statut || compte.uuid === this.session.compte()?.uuid) {
      return [];
    }
    return ACTIONS_PAR_STATUT[compte.statut];
  }

  protected estMoi(compte: Compte): boolean {
    return compte.uuid === this.session.compte()?.uuid;
  }

  protected confirmer(compte: Compte): void {
    const action = this.actionEnCours();
    const motif = this.motif().trim();
    if (!action || !compte.uuid || motif.length < 3 || this.envoi()) {
      this.erreur.set('Indiquez un motif (3 caractères au moins).');
      return;
    }

    this.envoi.set(true);
    this.service.agir(compte.uuid, action, motif).subscribe({
      next: (resultat) => {
        this.envoi.set(false);
        this.preparer(null);
        this.annonce.set(LIBELLES_ACTION[action].succes);
        this.remettre(resultat, 'Remettre le nouveau lien');
        this.comptes.reload();
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.erreur.set(
          statut(e) === 409
            ? (probleme(e)?.detail ?? 'Action impossible depuis le statut actuel.')
            : statut(e) === 403
              ? (probleme(e)?.detail ?? "Vous n'avez pas le droit de faire cette action.")
              : "L'action n'a pas abouti. Réessayez dans un instant.",
        );
      },
    });
  }

  protected compteCree(compte: CompteAvecLien): void {
    this.creationOuverte.set(false);
    this.annonce.set(
      `Compte ${compte.identifiant} créé : remettez le lien d'activation à l'agent.`,
    );
    this.remettre(compte, 'Remettre le lien d’activation');
    this.comptes.reload();
  }

  private remettre(compte: CompteAvecLien, titre: string): void {
    if (compte.lien_activation) {
      this.lienRemis.set({
        lien: compte.lien_activation,
        identifiant: compte.identifiant ?? '',
        nom: compte.agent?.nom_complet ?? '',
        titre,
      });
    }
  }

  protected date(valeur: string | null | undefined): string {
    return valeur ? HEURE_KINSHASA.format(new Date(valeur)) : 'Jamais';
  }

  protected basculerEnLigne(): void {
    this.enLigne.update((v) => !v);
    this.page.set(1);
    this.ouvert.set(null);
  }
}
