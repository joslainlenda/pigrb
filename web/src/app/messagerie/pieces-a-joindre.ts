import { Component, ElementRef, model, signal, viewChild } from '@angular/core';
import { Icone } from '../ui/icone';

export const PIECES_MAX = 5;
export const TAILLE_MAX = 10 * 1024 * 1024;
export const EXTENSIONS = [
  'pdf',
  'doc',
  'docx',
  'xls',
  'xlsx',
  'ppt',
  'pptx',
  'csv',
  'txt',
  'jpg',
  'jpeg',
  'png',
];

/** Taille lisible : 2 Mo, 340 Ko. */
export function taille(octets: number): string {
  if (octets >= 1024 * 1024) {
    return `${(octets / 1024 / 1024).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mo`;
  }
  return `${Math.max(1, Math.round(octets / 1024))} Ko`;
}

/** Famille du fichier, pour la pastille de couleur : pdf, texte, tableur, présentation, image. */
export function famille(
  nom: string,
): 'pdf' | 'texte' | 'tableur' | 'presentation' | 'image' | 'autre' {
  const extension = nom.split('.').pop()?.toLowerCase() ?? '';
  if (extension === 'pdf') return 'pdf';
  if (['doc', 'docx', 'txt'].includes(extension)) return 'texte';
  if (['xls', 'xlsx', 'csv'].includes(extension)) return 'tableur';
  if (['ppt', 'pptx'].includes(extension)) return 'presentation';
  if (['jpg', 'jpeg', 'png'].includes(extension)) return 'image';
  return 'autre';
}

/**
 * Pièces jointes d'un message en préparation : bouton trombone, cartes des fichiers choisis,
 * contrôles faits aussi par l'API (5 fichiers, 10 Mo, formats bureautiques et images).
 */
@Component({
  selector: 'pg-pieces-a-joindre',
  imports: [Icone],
  template: `
    @if (fichiers().length) {
      <ul class="pieces" aria-label="Pièces jointes">
        @for (f of fichiers(); track $index) {
          <li class="piece">
            <span class="piece__icone piece__icone--{{ famille(f.name) }}"
              ><pg-icone nom="fichier" [taille]="18"
            /></span>
            <span class="piece__texte">
              <span class="piece__nom" [title]="f.name">{{ f.name }}</span>
              <span class="piece__taille">{{ taille(f.size) }}</span>
            </span>
            <button
              type="button"
              class="piece__retirer"
              [attr.aria-label]="'Retirer ' + f.name"
              (click)="retirer($index)"
            >
              <pg-icone nom="fermer" [taille]="14" />
            </button>
          </li>
        }
      </ul>
    }
    @if (refus(); as m) {
      <p class="message message--erreur" role="alert">{{ m }}</p>
    }
    <input #champ type="file" multiple hidden [accept]="accept" (change)="ajouter($event)" />
  `,
  styleUrl: './pieces-a-joindre.scss',
})
export class PiecesAJoindre {
  readonly fichiers = model<File[]>([]);
  protected readonly refus = signal<string | null>(null);
  private readonly champ = viewChild.required<ElementRef<HTMLInputElement>>('champ');

  protected readonly accept = EXTENSIONS.map((e) => '.' + e).join(',');
  protected readonly taille = taille;
  protected readonly famille = famille;

  /** Ouvre le sélecteur de fichiers (bouton trombone du parent). */
  ouvrir(): void {
    this.champ().nativeElement.click();
  }

  protected ajouter(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    const nouveaux = Array.from(champ.files ?? []);
    champ.value = '';
    const refuses: string[] = [];
    const acceptes = nouveaux.filter((f) => {
      const extension = f.name.split('.').pop()?.toLowerCase() ?? '';
      if (!EXTENSIONS.includes(extension)) {
        refuses.push(`${f.name} : format refusé`);
        return false;
      }
      if (f.size > TAILLE_MAX) {
        refuses.push(`${f.name} : plus de 10 Mo`);
        return false;
      }
      return true;
    });
    const total = [...this.fichiers(), ...acceptes];
    if (total.length > PIECES_MAX) {
      refuses.push(`Au plus ${PIECES_MAX} pièces jointes`);
    }
    this.fichiers.set(total.slice(0, PIECES_MAX));
    this.refus.set(refuses.length ? refuses.join(' ; ') + '.' : null);
  }

  protected retirer(index: number): void {
    this.fichiers.update((liste) => liste.filter((_, i) => i !== index));
    this.refus.set(null);
  }
}
