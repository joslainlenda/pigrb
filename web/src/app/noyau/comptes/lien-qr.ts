import {
  Component,
  ElementRef,
  afterNextRender,
  input,
  output,
  signal,
  viewChild,
} from '@angular/core';
import type { LienActivation } from '../../api/types';
import { Icone } from '../../ui/icone';

const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'long',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});

/**
 * Remise du lien d'activation en code QR (12/12/2026) : l'agent le scanne sur l'écran du
 * gestionnaire. Le code n'est montré qu'une fois ; en le fermant, il ne peut plus être revu
 * (un nouveau lien s'obtient par « Envoyer un nouveau lien »).
 */
@Component({
  selector: 'pg-lien-qr',
  imports: [Icone],
  template: `
    <dialog
      #fenetre
      class="qr"
      aria-labelledby="qr-titre"
      aria-describedby="qr-aide"
      (cancel)="$event.preventDefault(); fermer.emit()"
    >
      <div class="qr__entete">
        <div>
          <h2 id="qr-titre">{{ titre() }}</h2>
          <p id="qr-aide" class="qr__aide">
            Compte <strong>{{ identifiant() }}</strong> de {{ nom() }}. L'agent scanne ce code avec
            l'appareil photo de son téléphone pour ouvrir le lien et choisir son mot de passe.
          </p>
        </div>
        <button type="button" class="qr__fermer" aria-label="Fermer" (click)="fermer.emit()">
          <pg-icone nom="fermer" [taille]="18" />
        </button>
      </div>

      <div class="qr__etape">
        <span class="qr__puce">Étape 1</span>
        <h3>Scanner le code QR</h3>
      </div>
      <div class="qr__corps">
        <img
          class="qr__image"
          [src]="lien().qr_code"
          width="168"
          height="168"
          alt="Code QR du lien d'activation"
        />
        <div class="qr__secours">
          <p class="qr__question">Impossible de scanner ?</p>
          <p class="qr__aide">Copiez le lien et transmettez-le à l'agent lui-même.</p>
          <code class="qr__url">{{ lien().url }}</code>
          <button type="button" class="bouton bouton--secondaire" (click)="copier()">
            <pg-icone [nom]="copie() ? 'coche' : 'copier'" [taille]="16" />
            {{ copie() ? 'Lien copié' : 'Copier le lien' }}
          </button>
        </div>
      </div>

      <div class="qr__etape">
        <span class="qr__puce">Étape 2</span>
        <h3>L'agent choisit son mot de passe</h3>
      </div>
      <ul class="qr__faits">
        <li>
          <pg-icone nom="horloge" [taille]="16" />Valable jusqu'au {{ echeance() }}, une seule fois.
        </li>
        <li>
          <pg-icone nom="courriel" [taille]="16" />
          {{
            lien().envoye_par_courriel
              ? 'Le même lien a aussi été envoyé par courriel à l’agent.'
              : 'L’agent n’a pas d’adresse électronique : ce code est le seul moyen de lui remettre le lien.'
          }}
        </li>
        <li>
          <pg-icone nom="verrou" [taille]="16" />Ce code ne sera plus affiché après fermeture. Ne le
          photographiez pas et ne le transmettez qu'à l'agent.
        </li>
      </ul>

      <div class="qr__pied">
        <button type="button" class="bouton bouton--principal" (click)="fermer.emit()">
          Terminé
        </button>
      </div>
    </dialog>
  `,
  styles: `
    .qr {
      width: min(520px, calc(100vw - 24px));
      padding: 0;
      border: 1px solid var(--pg-bordure);
      border-radius: 12px;
      background: var(--pg-surface);
      color: var(--pg-texte);
      box-shadow: 0 16px 40px var(--pg-ombre);
      &::backdrop {
        background: rgb(17 24 39 / 45%);
      }
    }
    .qr__entete {
      display: flex;
      justify-content: space-between;
      gap: 16px;
      padding: 20px 24px 8px;
    }
    h2 {
      margin: 0 0 4px;
      font-size: 18px;
      font-weight: 600;
    }
    h3 {
      margin: 0;
      font-size: 15px;
      font-weight: 600;
    }
    .qr__aide {
      margin: 0;
      font-size: 14px;
      color: var(--pg-texte-doux);
    }
    .qr__fermer {
      display: inline-grid;
      place-items: center;
      width: 32px;
      height: 32px;
      flex: none;
      border: 0;
      border-radius: 8px;
      background: none;
      color: var(--pg-texte-doux);
      cursor: pointer;
      &:hover {
        background: var(--pg-survol);
      }
    }
    .qr__etape {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 12px 24px;
    }
    .qr__puce {
      padding: 1px 8px;
      border: 1px solid var(--pg-bordure-forte);
      border-radius: 999px;
      font-size: 12px;
      color: var(--pg-texte-doux);
    }
    .qr__corps {
      display: flex;
      gap: 20px;
      align-items: center;
      padding: 16px 24px;
      border-block: 1px solid var(--pg-ligne);
      background: var(--pg-surface-douce);
    }
    .qr__image {
      flex: none;
      padding: 8px;
      border: 1px solid var(--pg-bordure);
      border-radius: 8px;
      background: var(--pg-fond-qr);
    }
    .qr__secours {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      gap: 6px;
      min-width: 0;
    }
    .qr__question {
      margin: 0;
      font-size: 14px;
      font-weight: 600;
    }
    .qr__url {
      display: block;
      max-width: 100%;
      padding: 6px 8px;
      border-radius: 6px;
      background: var(--pg-puce);
      font-size: 12px;
      overflow-wrap: anywhere;
      max-height: 4.5em;
      overflow: hidden;
    }
    .qr__faits {
      display: grid;
      gap: 8px;
      margin: 0;
      padding: 0 24px 16px;
      list-style: none;
      font-size: 14px;
      color: var(--pg-texte-doux);
      li {
        display: flex;
        gap: 8px;
        align-items: flex-start;
      }
      pg-icone {
        margin-top: 2px;
        flex: none;
      }
    }
    .qr__pied {
      display: flex;
      justify-content: flex-end;
      padding: 12px 24px;
      border-top: 1px solid var(--pg-ligne);
      background: var(--pg-surface-douce);
      border-radius: 0 0 12px 12px;
    }
    @media (max-width: 520px) {
      .qr__corps {
        flex-direction: column;
      }
    }
  `,
})
export class LienQr {
  readonly lien = input.required<LienActivation>();
  readonly identifiant = input('');
  readonly nom = input('');
  readonly titre = input('Remettre le lien d’activation');
  readonly fermer = output<void>();

  protected readonly copie = signal(false);
  private readonly fenetre = viewChild.required<ElementRef<HTMLDialogElement>>('fenetre');

  constructor() {
    afterNextRender(() => {
      const fenetre = this.fenetre().nativeElement;
      if (typeof fenetre.showModal === 'function') {
        fenetre.showModal();
      } else {
        fenetre.setAttribute('open', '');
      }
    });
  }

  protected echeance(): string {
    return HEURE_KINSHASA.format(new Date(this.lien().expire_le));
  }

  protected copier(): void {
    void navigator.clipboard?.writeText(this.lien().url).then(() => this.copie.set(true));
  }
}
