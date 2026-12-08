import { Component } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

interface EntreeMenu {
  libelle: string;
  lien: string | null;
  compteur?: number;
}

/** Cadre commun des écrans authentifiés (maquette validée le 08/12/2026). */
@Component({
  selector: 'pg-coque',
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  templateUrl: './coque.html',
  styleUrl: './coque.scss',
})
export class Coque {
  protected readonly principal: EntreeMenu[] = [
    { libelle: 'Tableau de bord', lien: null },
    { libelle: "Demandes d'enregistrement", lien: null },
    { libelle: 'Agents', lien: null },
    { libelle: 'Comptes utilisateurs', lien: null },
  ];

  protected readonly administration: EntreeMenu[] = [
    { libelle: 'Structures', lien: null },
    { libelle: 'Référentiels', lien: '/referentiels' },
    { libelle: "Journal d'audit", lien: null },
    { libelle: 'Paramètres', lien: null },
  ];
}
