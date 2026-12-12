import { Component, DestroyRef, computed, effect, inject, input, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { debounceTime, map } from 'rxjs';
import { statut } from '../api/probleme';
import type {
  Boite,
  Conversation,
  ConversationResume,
  Correspondant,
  PieceJointe,
} from '../api/types-messagerie';
import { Avatar } from '../ui/avatar';
import { Icone } from '../ui/icone';
import { rxResource } from '../ui/ressource';
import { MessagerieService } from './messagerie.service';
import { NouveauMessage, messageEnvoi } from './nouveau-message';
import { PiecesAJoindre, famille, taille } from './pieces-a-joindre';

const JOUR = new Intl.DateTimeFormat('fr-FR', {
  day: 'numeric',
  month: 'short',
  timeZone: 'Africa/Kinshasa',
});
const HEURE = new Intl.DateTimeFormat('fr-FR', {
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Africa/Kinshasa',
});
const COMPLET = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'long',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});
const CLE_JOUR = new Intl.DateTimeFormat('fr-CA', { timeZone: 'Africa/Kinshasa' });

/** Date courte de la liste : l'heure pour aujourd'hui, le jour sinon (heure de Kinshasa). */
export function dateCourte(iso: string, maintenant = new Date()): string {
  const date = new Date(iso);
  return CLE_JOUR.format(date) === CLE_JOUR.format(maintenant)
    ? HEURE.format(date)
    : JOUR.format(date);
}

/** Messagerie interne : boîtes, liste des conversations et fil de la conversation ouverte. */
@Component({
  selector: 'pg-messagerie-page',
  imports: [ReactiveFormsModule, RouterLink, Avatar, Icone, NouveauMessage, PiecesAJoindre],
  templateUrl: './messagerie-page.html',
  styleUrl: './messagerie-page.scss',
})
export class MessageriePage {
  private readonly service = inject(MessagerieService);
  private readonly router = inject(Router);

  /** Paramètre de route : conversation ouverte. */
  readonly uuid = input<string | undefined>(undefined);

  protected readonly onglets: { valeur: Boite; libelle: string }[] = [
    { valeur: 'toutes', libelle: 'Boîte de réception' },
    { valeur: 'non_lues', libelle: 'Non lues' },
    { valeur: 'archivees', libelle: 'Archivées' },
  ];
  protected readonly boite = signal<Boite>('toutes');
  protected readonly page = signal(1);
  protected readonly redaction = signal(false);
  protected readonly annonce = signal<string | null>(null);
  protected readonly nonLues = this.service.nonLues;

  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly terme = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );

  protected readonly liste = rxResource({
    params: () => ({ boite: this.boite(), q: this.terme(), page: this.page() }),
    stream: ({ params }) => this.service.lister(params.boite, params.q, params.page),
  });

  protected readonly conversation = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly introuvable = computed(() => statut(this.conversation.error()) === 404);

  // Réponse en cours.
  protected readonly reponse = new FormControl('', { nonNullable: true });
  protected readonly fichiers = signal<File[]>([]);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly lienEnCours = signal<string | null>(null);

  protected readonly taille = taille;
  protected readonly famille = famille;
  protected readonly dateCourte = dateCourte;

  constructor() {
    // La liste suit la lecture : la conversation ouverte n'est plus comptée comme non lue.
    effect(() => {
      if (this.conversation.value()) {
        this.liste.reload();
      }
    });
    // Nouveaux messages des autres : relecture chaque minute, comme la cloche.
    const minuterie = setInterval(() => {
      this.liste.reload();
      this.service.actualiserNonLues();
    }, 60_000);
    inject(DestroyRef).onDestroy(() => clearInterval(minuterie));
  }

  protected choisirBoite(boite: Boite): void {
    this.boite.set(boite);
    this.page.set(1);
  }

  /** D'autres conversations, plus anciennes, restent à afficher. */
  protected readonly plusAnciennes = computed(() => {
    const meta = this.liste.value()?.meta;
    return !!meta && (meta.total ?? 0) > (meta.page ?? 1) * (meta.par_page ?? 30);
  });

  protected suivante(): void {
    this.page.update((p) => p + 1);
  }

  protected premiere(): void {
    this.page.set(1);
  }

  protected noms(c: ConversationResume): string {
    return c.correspondants.map((p) => p.nom_complet).join(', ') || 'Vous seul';
  }

  protected premier(c: ConversationResume): Correspondant | undefined {
    return c.correspondants[0];
  }

  protected complet(iso: string): string {
    return COMPLET.format(new Date(iso));
  }

  protected envoye(conversation: Conversation): void {
    this.redaction.set(false);
    this.annonce.set('Message envoyé.');
    this.boite.set('toutes');
    this.liste.reload();
    void this.router.navigate(['/messagerie', conversation.uuid]);
  }

  protected repondre(c: Conversation): void {
    if (this.envoi()) {
      return;
    }
    if (!this.reponse.value.trim()) {
      this.erreur.set('Écrivez votre réponse.');
      return;
    }
    this.erreur.set(null);
    this.envoi.set(true);
    this.service.repondre(c.uuid, this.reponse.value, this.fichiers()).subscribe({
      next: (misAJour) => {
        this.envoi.set(false);
        this.reponse.setValue('');
        this.fichiers.set([]);
        this.conversation.set(misAJour);
        this.liste.reload();
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.erreur.set(messageEnvoi(e));
      },
    });
  }

  protected archiver(c: Conversation): void {
    this.service.archiver(c.uuid, !c.archivee).subscribe({
      next: (misAJour) => {
        this.annonce.set(
          misAJour.archivee
            ? 'Conversation archivée.'
            : 'Conversation remise dans la boîte de réception.',
        );
        this.liste.reload();
        if (misAJour.archivee) {
          void this.router.navigate(['/messagerie']);
        } else {
          this.conversation.set(misAJour);
        }
      },
      error: () => this.erreur.set('L’archivage n’a pas abouti. Réessayez dans un instant.'),
    });
  }

  protected ouvrirPiece(piece: PieceJointe): void {
    this.lienEnCours.set(piece.uuid);
    this.service.lienPieceJointe(piece.uuid).subscribe({
      next: (lien) => {
        this.lienEnCours.set(null);
        window.open(lien.url, '_blank', 'noopener');
      },
      error: (e: unknown) => {
        this.lienEnCours.set(null);
        this.erreur.set(
          statut(e) === 409
            ? 'Ce fichier est en cours d’analyse antivirus (ou a été détecté infecté).'
            : 'Le fichier n’a pas pu être ouvert.',
        );
      },
    });
  }
}
