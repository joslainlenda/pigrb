import { Component, computed, input } from '@angular/core';

/** Cercle et rectangle arrondi exprimés en tracé SVG (toutes les icônes sont des « path »). */
function cercle(cx: number, cy: number, r: number): string {
  return `M${cx - r} ${cy}a${r} ${r} 0 1 0 ${2 * r} 0a${r} ${r} 0 1 0 ${-2 * r} 0`;
}

function rect(x: number, y: number, l: number, h: number, r = 2): string {
  return (
    `M${x + r} ${y}h${l - 2 * r}a${r} ${r} 0 0 1 ${r} ${r}v${h - 2 * r}` +
    `a${r} ${r} 0 0 1 ${-r} ${r}h${-(l - 2 * r)}a${r} ${r} 0 0 1 ${-r} ${-r}` +
    `v${-(h - 2 * r)}a${r} ${r} 0 0 1 ${r} ${-r}z`
  );
}

/**
 * Icônes de l'application, dessinées sur une grille de 24 px, trait de 1,75 px.
 * Embarquées avec l'application : aucun appel à un service externe.
 */
export const ICONES = {
  recherche: [cercle(11, 11, 7), 'M16.5 16.5 21 21'],
  notifications: [
    'M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9',
    'M10 20a2.2 2.2 0 0 0 4 0',
  ],
  taches: [rect(3.5, 3.5, 17, 17, 3), 'm8 12 3 3 5-6'],
  tableauDeBord: [
    rect(3.5, 3.5, 7, 7, 1.5),
    rect(13.5, 3.5, 7, 7, 1.5),
    rect(3.5, 13.5, 7, 7, 1.5),
    rect(13.5, 13.5, 7, 7, 1.5),
  ],
  demandes: [
    'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z',
    'M14 3v5h5',
    'M9 13h6M9 17h4',
  ],
  agents: [
    cercle(9, 8, 3.5),
    'M2.5 20a6.5 6.5 0 0 1 13 0',
    'M16 4.6a3.5 3.5 0 0 1 0 6.8',
    'M18.5 14.2a6.5 6.5 0 0 1 3 5.8',
  ],
  utilisateur: [cercle(12, 8, 4), 'M4 21a8 8 0 0 1 16 0'],
  comptes: [
    cercle(9, 8, 4),
    'M2 21a7 7 0 0 1 11-5.7',
    cercle(17.5, 16.5, 2.5),
    'M17.5 12v2M17.5 19v2M13 16.5h2M20 16.5h2',
  ],
  roles: ['M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6z', 'm9 12 2 2 4-4'],
  structures: [
    'M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16',
    'M16 9h2a2 2 0 0 1 2 2v10',
    'M3 21h18',
    'M8 7h4M8 11h4M8 15h4',
  ],
  referentiels: ['M9 6h11M9 12h11M9 18h11', 'M4.5 6h.01M4.5 12h.01M4.5 18h.01'],
  audit: ['M3.5 12a8.5 8.5 0 1 0 2.5-6', 'M3.5 4v4h4', 'M12 7.5V12l3 2'],
  parametres: [
    'M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1',
    cercle(15, 6, 2),
    cercle(9, 12, 2),
    cercle(17, 18, 2),
  ],
  modules: ['m12 3 9 5-9 5-9-5z', 'm3 13 9 5 9-5'],
  risques: ['M12 4 2.8 19.5h18.4z', 'M12 10v4.5', 'M12 17.2v.1'],
  plus: ['M12 5v14M5 12h14'],
  telecharger: ['M12 4v11m-4.5-4.5L12 15l4.5-4.5', 'M5 19h14'],
  filtre: ['M4 5h16l-6 7.5V19l-4 2v-8.5z'],
  tri: ['M7 4v16M3.5 7.5 7 4l3.5 3.5', 'M17 20V4M13.5 16.5 17 20l3.5-3.5'],
  chevronBas: ['m6 9 6 6 6-6'],
  chevronDroite: ['m9 6 6 6-6 6'],
  chevronGauche: ['m15 6-6 6 6 6'],
  fermer: ['M6 6l12 12M18 6 6 18'],
  copier: [
    rect(8.5, 8.5, 12, 12, 2),
    'M15.5 8.5V5a1.5 1.5 0 0 0-1.5-1.5H5A1.5 1.5 0 0 0 3.5 5v9A1.5 1.5 0 0 0 5 15.5h3.5',
  ],
  qr: [
    rect(3.5, 3.5, 7, 7, 1),
    rect(13.5, 3.5, 7, 7, 1),
    rect(3.5, 13.5, 7, 7, 1),
    'M14 14h2.5v2.5H14zM18 18h2.5v2.5H18zM14 18.5h.01M18.5 14h2',
  ],
  sortie: ['M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3', 'M10 17l5-5-5-5', 'M15 12H4'],
  cle: [cercle(8, 15, 4), 'M11 12l9-9M17 6l3 3M14.5 8.5l2 2'],
  aide: [cercle(12, 12, 9), 'M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.4', 'M12 17h.01'],
  calendrier: [rect(3.5, 5, 17, 15.5, 2), 'M3.5 10h17M8 3v4M16 3v4'],
  horloge: [cercle(12, 12, 9), 'M12 7v5l3 2'],
  actualiser: ['M20 11.5a8 8 0 1 1-2.6-5.9', 'M20 4v5h-5'],
  coche: ['m5 12.5 4.5 4.5L19 7.5'],
  imprimer: ['M7 9V3.5h10V9', rect(3.5, 9, 17, 8, 2), rect(7, 14, 10, 6.5, 1)],
  plusDActions: ['M5.5 12h.01M12 12h.01M18.5 12h.01'],
  tableau: [rect(3.5, 4.5, 17, 15, 2), 'M3.5 10h17M9.5 10v9.5'],
  etiquette: ['M3.5 3.5h7.5l9.5 9.5-8 8-9-9z', 'M7.5 7.5h.01'],
  statut: [cercle(12, 12, 8.5), cercle(12, 12, 3)],
  diese: ['M5 9h15M4 15h15M10.5 3.5l-2 17M15.5 3.5l-2 17'],
  courriel: [rect(3, 5, 18, 14, 2), 'm3.5 7 8.5 6 8.5-6'],
  photo: [
    'M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z',
    cercle(12, 13.5, 3.5),
  ],
  envoi: ['M12 16V4', 'm7 9 5-5 5 5', 'M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4'],
  messagerie: ['M4 5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-5 4v-4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z'],
  envoyer: ['M21 3 10 14', 'M21 3l-7 18-4-7-7-4z'],
  trombone: [
    'M20 11.5 12.2 19.3a5 5 0 0 1-7-7l8.3-8.3a3.3 3.3 0 0 1 4.7 4.7l-8.3 8.3a1.7 1.7 0 0 1-2.4-2.4l7.6-7.6',
  ],
  fichier: [
    'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z',
    'M14 3v5h5',
    'M9 13h6M9 17h4',
  ],
  archive: [rect(3, 4, 18, 4.5, 1), 'M5 8.5V19a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8.5', 'M10 12.5h4'],
  repondre: ['M9 7 4 12l5 5', 'M4 12h11a5 5 0 0 1 5 5v2'],
  corbeille: [
    'M4 7h16M10 11v6M14 11v6',
    'M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13',
    'M9 7V4h6v3',
  ],
  partage: [
    cercle(12, 12, 9),
    'M3 12h18',
    'M12 3c2.5 2.6 3.7 5.6 3.7 9s-1.2 6.4-3.7 9c-2.5-2.6-3.7-5.6-3.7-9s1.2-6.4 3.7-9',
  ],
  oeil: ['M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z', cercle(12, 12, 3)],
  verrou: [rect(5, 10.5, 14, 10.5, 2), 'M8 10.5V7a4 4 0 0 1 8 0v3.5'],
  dossier: ['M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z'],
  integrite: ['M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6z', 'M9.5 12.5l2 2 3.5-4'],
  menuLateral: [rect(3.5, 4.5, 17, 15, 2.5), 'M9.5 4.5v15'],
  lune: ['M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5'],
  soleil: [
    cercle(12, 12, 4),
    'M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4',
  ],
  camera: [
    'M4 8a2 2 0 0 1 2-2h2l1.5-2h5L16 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z',
    cercle(12, 13, 3.5),
  ],
  lien: [
    'M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1.2 1.2',
    'M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1.2-1.2',
  ],
  // Matrice de criticité : grille 3 × 3, coin supérieur droit plein (zone la plus haute).
  matrice: [
    rect(3.5, 3.5, 17, 17, 2.5),
    'M9.2 3.5v17M14.8 3.5v17M3.5 9.2h17M3.5 14.8h17',
    'M16.5 5.5h2v2h-2z',
  ],
  // Évaluation : jauge.
  jauge: ['M4 16a8 8 0 1 1 16 0', 'M12 16l4-5', cercle(12, 16, 1.2)],
  courbe: ['M4 19.5h16', 'm5 15 4.5-5 4 3.5L19 7'],
  bouclier: ['M12 3.5 5 6.5v5c0 4.4 3 7.9 7 9 4-1.1 7-4.6 7-9v-5z', 'm9 12 2 2 4-4'],
} satisfies Record<string, string[]>;

export type NomIcone = keyof typeof ICONES;

/** Icône décorative : le libellé voisin porte le sens (aria-hidden). */
@Component({
  selector: 'pg-icone',
  template: `
    <svg
      viewBox="0 0 24 24"
      [attr.width]="taille()"
      [attr.height]="taille()"
      fill="none"
      stroke="currentColor"
      [attr.stroke-width]="epaisseur()"
      stroke-linecap="round"
      stroke-linejoin="round"
      aria-hidden="true"
      focusable="false"
    >
      @for (d of traces(); track $index) {
        <path [attr.d]="d" />
      }
    </svg>
  `,
  styles: `
    :host {
      display: inline-flex;
      flex: none;
      line-height: 0;
    }
  `,
})
export class Icone {
  readonly nom = input.required<NomIcone>();
  readonly taille = input(16);
  readonly epaisseur = input(1.75);

  protected readonly traces = computed(() => ICONES[this.nom()]);
}
