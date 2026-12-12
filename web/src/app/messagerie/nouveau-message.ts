import {
  Component,
  ElementRef,
  afterNextRender,
  computed,
  inject,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { debounceTime, map } from 'rxjs';
import { of } from 'rxjs';
import { probleme, statut } from '../api/probleme';
import type { Conversation, Correspondant } from '../api/types-messagerie';
import { SessionService } from '../auth/session.service';
import { Avatar } from '../ui/avatar';
import { Icone } from '../ui/icone';
import { rxResource } from '../ui/ressource';
import { PiecesAJoindre } from './pieces-a-joindre';
import { MessagerieService } from './messagerie.service';

/** Message pour un refus d'envoi (422 : erreurs de validation réunies). */
export function messageEnvoi(erreur: unknown): string {
  if (statut(erreur) === 422) {
    return (
      Object.values(probleme(erreur)?.erreurs ?? {})
        .flat()
        .join(' ') || 'Message incomplet.'
    );
  }
  if (statut(erreur) === 429) {
    return 'Trop d’envois en peu de temps. Réessayez dans une minute.';
  }
  return 'Le message n’a pas pu être envoyé. Réessayez dans un instant.';
}

/** Fenêtre « Nouveau message » : destinataires, objet, message et pièces jointes. */
@Component({
  selector: 'pg-nouveau-message',
  imports: [ReactiveFormsModule, Avatar, Icone, PiecesAJoindre],
  templateUrl: './nouveau-message.html',
  styleUrl: './nouveau-message.scss',
})
export class NouveauMessage {
  private readonly service = inject(MessagerieService);
  private readonly session = inject(SessionService);

  readonly envoye = output<Conversation>();
  readonly fermer = output<void>();

  private readonly fenetre = viewChild.required<ElementRef<HTMLDialogElement>>('fenetre');
  private readonly champDestinataire = viewChild<ElementRef<HTMLInputElement>>('champ');

  protected readonly moi = computed(() => this.session.compte());
  protected readonly photo = computed(() => this.session.photo());

  protected readonly choisis = signal<Correspondant[]>([]);
  protected readonly recherche = new FormControl('', { nonNullable: true });
  protected readonly sujet = new FormControl('', { nonNullable: true });
  protected readonly corps = new FormControl('', { nonNullable: true });
  protected readonly fichiers = signal<File[]>([]);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  private readonly terme = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(250),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );

  private readonly trouves = rxResource({
    params: () => this.terme(),
    stream: ({ params }) => (params.length < 2 ? of([]) : this.service.destinataires(params)),
  });

  /** Suggestions, sans les comptes déjà choisis. */
  protected readonly suggestions = computed(() => {
    const pris = new Set(this.choisis().map((c) => c.uuid));
    return (this.trouves.value() ?? []).filter((c) => !pris.has(c.uuid));
  });
  protected readonly enRecherche = computed(() => this.trouves.isLoading());

  constructor() {
    afterNextRender(() => {
      const fenetre = this.fenetre().nativeElement;
      if (typeof fenetre.showModal === 'function') {
        fenetre.showModal();
      } else {
        fenetre.setAttribute('open', '');
      }
      this.champDestinataire()?.nativeElement.focus();
    });
  }

  protected choisir(compte: Correspondant): void {
    this.choisis.update((liste) => [...liste, compte]);
    this.recherche.setValue('');
    this.champDestinataire()?.nativeElement.focus();
  }

  protected retirer(compte: Correspondant): void {
    this.choisis.update((liste) => liste.filter((c) => c.uuid !== compte.uuid));
  }

  protected touche(evenement: KeyboardEvent): void {
    if (evenement.key === 'Enter') {
      evenement.preventDefault();
      const premier = this.suggestions()[0];
      if (premier) {
        this.choisir(premier);
      }
    } else if (evenement.key === 'Backspace' && !this.recherche.value) {
      const dernier = this.choisis().at(-1);
      if (dernier) {
        this.retirer(dernier);
      }
    }
  }

  protected envoyer(): void {
    if (this.envoi()) {
      return;
    }
    if (!this.choisis().length) {
      this.erreur.set('Choisissez au moins un destinataire.');
      return;
    }
    if (!this.sujet.value.trim() || !this.corps.value.trim()) {
      this.erreur.set('Indiquez l’objet et écrivez le message.');
      return;
    }
    this.erreur.set(null);
    this.envoi.set(true);
    this.service
      .ecrire(
        this.choisis().map((c) => c.uuid),
        this.sujet.value,
        this.corps.value,
        this.fichiers(),
      )
      .subscribe({
        next: (conversation) => {
          this.envoi.set(false);
          this.envoye.emit(conversation);
        },
        error: (e: unknown) => {
          this.envoi.set(false);
          this.erreur.set(messageEnvoi(e));
        },
      });
  }
}
