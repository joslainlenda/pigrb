import { Component, inject, output, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { rxResource } from '../../ui/ressource';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { debounceTime, map, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { AgentResume, CompteAvecLien } from '../../api/types';
import { ComptesService } from './comptes.service';

/** Message pour un refus de POST /comptes. */
export function messageCreation(erreur: unknown): string {
  switch (statut(erreur)) {
    case 409:
      return probleme(erreur)?.detail ?? "Cet agent a déjà un compte ou n'est pas actif.";
    case 422:
      return (
        Object.values(probleme(erreur)?.erreurs ?? {})
          .flat()
          .join(' ') || 'Données invalides.'
      );
    case 404:
      return "Cet agent n'est pas dans votre périmètre.";
    default:
      return 'Le compte n’a pas pu être créé. Réessayez dans un instant.';
  }
}

/** Recherche d'un agent actif sans compte, puis création du compte (lien d'activation de 24 heures). */
@Component({
  selector: 'pg-creation-compte',
  imports: [ReactiveFormsModule],
  template: `
    <section class="creation" aria-labelledby="creation-titre">
      <h2 id="creation-titre">Créer un compte</h2>
      <p class="aide">
        Le lien d'activation, valable 24 heures, s'affiche en code QR à faire scanner par l'agent ;
        il lui est aussi envoyé par courriel s'il en a un. Aucun mot de passe n'est envoyé.
      </p>

      <div class="champ">
        <label for="recherche-agent">Agent</label>
        <input
          id="recherche-agent"
          type="search"
          [formControl]="recherche"
          placeholder="Nom ou matricule (2 caractères au moins)"
          autocomplete="off"
        />
      </div>

      @if (erreur(); as message) {
        <p class="message message--erreur" role="alert">{{ message }}</p>
      }

      @if (agents.isLoading()) {
        <p class="aide" role="status">Recherche…</p>
      } @else if (agents.value(); as liste) {
        @if (liste.length === 0) {
          <p class="aide">Aucun agent actif sans compte ne correspond.</p>
        }
        <ul class="candidats">
          @for (agent of liste; track agent.uuid) {
            <li>
              <span>
                <strong>{{ agent.nom_complet }}</strong>
                <span class="doux"
                  >{{ agent.matricule ?? 'N.U' }} · {{ agent.grade }} ·
                  {{ agent.bureau?.code }}</span
                >
              </span>
              <button
                type="button"
                class="bouton bouton--principal"
                [disabled]="envoi()"
                (click)="creer(agent)"
              >
                Créer le compte
              </button>
            </li>
          }
        </ul>
      }

      <button type="button" class="bouton bouton--secondaire" (click)="fermer.emit()">
        Fermer
      </button>
    </section>
  `,
  styles: `
    .creation {
      margin-top: 16px;
      padding: 20px;
      border: 1px solid var(--pg-bordure);
      border-radius: 12px;
      background: var(--pg-surface-douce);
    }
    h2 {
      margin: 0 0 4px;
      font-size: 17px;
      font-weight: 600;
    }
    .aide {
      margin: 0 0 16px;
      font-size: 14px;
      color: var(--pg-texte-doux);
    }
    .candidats {
      list-style: none;
      margin: 0 0 16px;
      padding: 0;
    }
    .candidats li {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      min-height: 52px;
      border-top: 1px solid var(--pg-ligne);
    }
    .candidats span {
      display: flex;
      flex-direction: column;
      font-size: 15px;
    }
    .doux {
      font-size: 14px;
      color: var(--pg-texte-doux);
    }
  `,
})
export class CreationCompte {
  private readonly service = inject(ComptesService);

  readonly cree = output<CompteAvecLien>();
  readonly fermer = output<void>();

  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly terme = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );

  protected readonly agents = rxResource({
    params: () => this.terme(),
    stream: ({ params }) =>
      params.length < 2
        ? of(null)
        : this.service.agentsSansCompte(params).pipe(map((p) => p.donnees)),
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected creer(agent: AgentResume): void {
    if (!agent.uuid) {
      return;
    }
    this.envoi.set(true);
    this.erreur.set(null);
    this.service.creer(agent.uuid).subscribe({
      next: (compte) => {
        this.envoi.set(false);
        this.recherche.setValue('');
        this.cree.emit(compte);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.erreur.set(messageCreation(e));
      },
    });
  }
}
