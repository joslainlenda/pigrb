import { Component, input, linkedSignal } from '@angular/core';

/** Silhouette affichée pour les utilisateurs qui n'ont pas de photo de profil (fournie par la DEAMB). */
export const AVATAR_DEFAUT = '/images/avatar-defaut.png';

/**
 * Pastille ronde devant un nom : la photo de profil quand elle existe, sinon la silhouette par
 * défaut. Purement décorative : le nom est toujours écrit à côté.
 */
@Component({
  selector: 'pg-avatar',
  template: `<img
    class="avatar avatar--image"
    [src]="source() ?? defaut"
    [width]="taille()"
    [height]="taille()"
    [style.width.px]="taille()"
    [style.height.px]="taille()"
    alt=""
    loading="lazy"
    (error)="source.set(null)"
  />`,
  host: { style: 'display: inline-flex' },
})
export class Avatar {
  /** Lien de la photo de profil ; absent tant que l'agent n'en a pas. */
  readonly photo = input<string | null | undefined>(null);
  readonly taille = input(22);
  /** Photo affichée ; une photo illisible (lien expiré, fichier absent) cède la place à la silhouette. */
  protected readonly source = linkedSignal(() => this.photo() ?? null);
  protected readonly defaut = AVATAR_DEFAUT;
}
