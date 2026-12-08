import { Component, computed, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { SessionService } from '../auth/session.service';

interface EntreeMenu {
  libelle: string;
  lien: string | null;
  /** Permission requise pour voir l'entrée (x-permission du contrat). */
  permission?: string;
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

  private readonly menuPrincipal: EntreeMenu[] = [
    { libelle: 'Tableau de bord', lien: null },
    { libelle: "Demandes d'enregistrement", lien: null, permission: 'noyau.demande.consulter' },
    { libelle: 'Agents', lien: null, permission: 'noyau.agent.consulter' },
    { libelle: 'Comptes utilisateurs', lien: '/comptes', permission: 'noyau.compte.consulter' },
    { libelle: 'Rôles et permissions', lien: '/roles', permission: 'noyau.compte.consulter' },
  ];

  private readonly menuAdministration: EntreeMenu[] = [
    { libelle: 'Structures', lien: null },
    { libelle: 'Référentiels', lien: '/referentiels' },
    { libelle: "Journal d'audit", lien: '/audit', permission: 'noyau.audit.consulter' },
    { libelle: 'Paramètres', lien: null, permission: 'noyau.parametre.gerer' },
  ];

  /** Seules les entrées autorisées par les permissions de la session sont affichées. */
  protected readonly principal = computed(() => this.visibles(this.menuPrincipal));
  protected readonly administration = computed(() => this.visibles(this.menuAdministration));

  private visibles(entrees: EntreeMenu[]): EntreeMenu[] {
    return entrees.filter((e) => !e.permission || this.session.possede(e.permission));
  }
}
