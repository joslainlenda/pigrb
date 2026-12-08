import { Component, computed, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { SessionService } from '../auth/session.service';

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
  private readonly session = inject(SessionService);
  private readonly router = inject(Router);

  protected readonly nomComplet = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly identifiant = computed(() => this.session.compte()?.identifiant ?? '');
  protected readonly initiales = computed(() =>
    this.nomComplet()
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((mot) => mot[0])
      .join('')
      .toUpperCase(),
  );
  protected readonly deconnexionEnCours = signal(false);

  protected seDeconnecter(): void {
    this.deconnexionEnCours.set(true);
    this.session.deconnecter().subscribe(() => void this.router.navigateByUrl('/connexion'));
  }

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
