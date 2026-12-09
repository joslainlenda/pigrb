import {
  Component,
  ElementRef,
  OnDestroy,
  afterNextRender,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { Icone } from '../../ui/icone';

/** Format de la photo d'identité : portrait 4:5, 960 px de haut au plus, JPEG. */
const RATIO = 4 / 5;
const HAUTEUR_MAX = 960;
const QUALITE_JPEG = 0.9;

/** La caméra du navigateur est-elle utilisable (contexte sécurisé, API présente) ? */
export function cameraDisponible(): boolean {
  return (
    typeof navigator !== 'undefined' &&
    typeof navigator.mediaDevices?.getUserMedia === 'function' &&
    (typeof isSecureContext === 'undefined' || isSecureContext)
  );
}

/** Message compréhensible pour chaque refus de getUserMedia. */
export function messageCamera(erreur: unknown): string {
  const nom = erreur instanceof DOMException ? erreur.name : '';
  switch (nom) {
    case 'NotAllowedError':
    case 'SecurityError':
      return "L'accès à la caméra a été refusé. Autorisez-le dans les réglages du navigateur, ou choisissez une photo existante.";
    case 'NotFoundError':
    case 'OverconstrainedError':
      return 'Aucune caméra n’a été trouvée sur cet appareil. Choisissez une photo existante.';
    case 'NotReadableError':
      return 'La caméra est déjà utilisée par une autre application. Fermez-la puis réessayez.';
    default:
      return "La caméra n'a pas pu être ouverte. Choisissez une photo existante.";
  }
}

/**
 * Prise de la photo d'identité avec la caméra de l'appareil, dans une fenêtre modale.
 * L'image ne quitte pas le navigateur : elle est rendue au formulaire comme un fichier JPEG,
 * puis envoyée avec la demande comme une photo choisie.
 */
@Component({
  selector: 'pg-camera',
  imports: [Icone],
  template: `
    <dialog
      #fenetre
      class="camera"
      aria-labelledby="camera-titre"
      (cancel)="$event.preventDefault(); annuler()"
    >
      <div class="camera__entete">
        <h2 id="camera-titre">Prendre la photo</h2>
        <button type="button" class="camera__fermer" aria-label="Fermer" (click)="annuler()">
          <pg-icone nom="fermer" [taille]="18" />
        </button>
      </div>

      <div class="camera__cadre">
        <video
          #video
          [hidden]="!!cliche() || !!erreur()"
          autoplay
          playsinline
          muted
          aria-label="Image de la caméra"
        ></video>
        @if (cliche(); as src) {
          <img [src]="src" alt="Photo prise, à vérifier" />
        }
        @if (!cliche() && !erreur()) {
          <div class="camera__guide" aria-hidden="true"></div>
        }
        @if (erreur(); as m) {
          <p class="camera__erreur" role="alert">{{ m }}</p>
        } @else if (!pret() && !cliche()) {
          <p class="camera__attente">Ouverture de la caméra…</p>
        }
      </div>

      <p class="camera__aide">
        Placez votre visage dans l'ovale, de face, devant un fond clair et bien éclairé.
      </p>

      <div class="camera__actions">
        <button type="button" class="bouton bouton--secondaire" (click)="annuler()">Annuler</button>
        @if (cliche()) {
          <button type="button" class="bouton bouton--secondaire" (click)="reprendre()">
            Reprendre
          </button>
          <button type="button" class="bouton bouton--principal" (click)="utiliser()">
            <pg-icone nom="coche" />Utiliser cette photo
          </button>
        } @else {
          <button
            type="button"
            class="bouton bouton--principal"
            (click)="declencher()"
            [disabled]="!pret()"
          >
            <pg-icone nom="camera" />Prendre la photo
          </button>
        }
      </div>
    </dialog>
  `,
  styles: `
    .camera {
      width: min(440px, calc(100vw - 24px));
      padding: 16px;
      border: 0;
      border-radius: 14px;
      box-shadow: 0 24px 64px rgb(0 0 0 / 30%);
      color: var(--pg-texte);
      background: var(--pg-surface);

      &::backdrop {
        background: rgb(17 24 39 / 55%);
      }
    }
    .camera__entete {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 12px;

      h2 {
        margin: 0;
        font-size: 17px;
      }
    }
    .camera__fermer {
      display: grid;
      place-items: center;
      width: 44px;
      height: 44px;
      border: 0;
      border-radius: 8px;
      background: none;
      color: var(--pg-texte-doux);
      cursor: pointer;

      &:hover {
        background: var(--pg-survol);
      }
    }
    .camera__cadre {
      position: relative;
      display: grid;
      place-items: center;
      aspect-ratio: 4 / 5;
      overflow: hidden;
      border-radius: 10px;
      background: #111;

      video,
      img {
        width: 100%;
        height: 100%;
        object-fit: cover;
      }
      /* Aperçu en miroir, plus naturel ; la photo enregistrée, elle, n'est pas inversée. */
      video {
        transform: scaleX(-1);
      }
    }
    .camera__guide {
      position: absolute;
      inset: 12% 20% 18%;
      border: 2px dashed rgb(255 255 255 / 85%);
      border-radius: 50%;
      box-shadow: 0 0 0 999px rgb(0 0 0 / 25%);
      pointer-events: none;
    }
    .camera__attente,
    .camera__erreur {
      position: absolute;
      margin: 0;
      padding: 0 24px;
      text-align: center;
      font-size: 14px;
      line-height: 1.5;
      color: #fff;
    }
    .camera__aide {
      margin: 12px 0;
      font-size: 13px;
      color: var(--pg-texte-doux);
    }
    .camera__actions {
      display: flex;
      flex-wrap: wrap;
      justify-content: flex-end;
      gap: 8px;
    }
  `,
})
export class Camera implements OnDestroy {
  /** Photo retenue, au format JPEG. */
  readonly capture = output<File>();
  /** Fenêtre fermée sans photo. */
  readonly fermer = output<void>();

  private readonly fenetre = viewChild.required<ElementRef<HTMLDialogElement>>('fenetre');
  private readonly video = viewChild.required<ElementRef<HTMLVideoElement>>('video');

  protected readonly pret = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly cliche = signal<string | null>(null);
  private flux: MediaStream | null = null;
  private fichier: File | null = null;

  constructor() {
    afterNextRender(() => {
      const fenetre = this.fenetre().nativeElement;
      if (typeof fenetre.showModal === 'function') {
        fenetre.showModal();
      } else {
        fenetre.setAttribute('open', '');
      }
      void this.demarrer();
    });
  }

  private async demarrer(): Promise<void> {
    this.pret.set(false);
    this.erreur.set(null);
    try {
      this.flux = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } },
        audio: false,
      });
      const video = this.video().nativeElement;
      video.srcObject = this.flux;
      await video.play();
      this.pret.set(true);
    } catch (e) {
      this.arreter();
      this.erreur.set(messageCamera(e));
    }
  }

  protected declencher(): void {
    const video = this.video().nativeElement;
    const largeurSource = video.videoWidth;
    const hauteurSource = video.videoHeight;
    if (!largeurSource || !hauteurSource) {
      return;
    }
    // Recadrage centré au format portrait 4:5.
    let largeur = largeurSource;
    let hauteur = largeur / RATIO;
    if (hauteur > hauteurSource) {
      hauteur = hauteurSource;
      largeur = hauteur * RATIO;
    }
    const echelle = Math.min(1, HAUTEUR_MAX / hauteur);
    const toile = document.createElement('canvas');
    toile.width = Math.round(largeur * echelle);
    toile.height = Math.round(hauteur * echelle);
    toile
      .getContext('2d')
      ?.drawImage(
        video,
        (largeurSource - largeur) / 2,
        (hauteurSource - hauteur) / 2,
        largeur,
        hauteur,
        0,
        0,
        toile.width,
        toile.height,
      );
    toile.toBlob(
      (blob) => {
        if (!blob) {
          this.erreur.set("La photo n'a pas pu être enregistrée. Réessayez.");
          return;
        }
        this.fichier = new File([blob], 'photo-camera.jpg', { type: 'image/jpeg' });
        this.cliche.set(toile.toDataURL('image/jpeg', QUALITE_JPEG));
      },
      'image/jpeg',
      QUALITE_JPEG,
    );
  }

  protected reprendre(): void {
    this.fichier = null;
    this.cliche.set(null);
  }

  protected utiliser(): void {
    if (this.fichier) {
      this.capture.emit(this.fichier);
    }
    this.fermerFenetre();
  }

  protected annuler(): void {
    this.fermer.emit();
    this.fermerFenetre();
  }

  private fermerFenetre(): void {
    this.arreter();
    this.fenetre().nativeElement.close?.();
  }

  /** Éteint la caméra (le voyant de l'appareil s'éteint aussi). */
  private arreter(): void {
    this.flux?.getTracks().forEach((piste) => piste.stop());
    this.flux = null;
  }

  ngOnDestroy(): void {
    this.arreter();
  }
}
