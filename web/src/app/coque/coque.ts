import { Component, computed, inject, isDevMode, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { SessionService } from '../auth/session.service';
import { initiales, teinte } from '../ui/avatar';
import { Icone, NomIcone } from '../ui/icone';

interface EntreeMenu {
  libelle: string;
  icone: NomIcone;
  lien: string | null;
  /** Permission requise pour voir l'entrée (x-permission du contrat). */
  permission?: string;
}

/** Cadre commun des écrans authentifiés : menu latéral clair et zone de travail blanche. */
@Component({
  selector: 'pg-coque',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, Icone],
  templateUrl: './coque.html',
  styleUrl: './coque.scss',
  host: {
    '(document:keydown.escape)': 'menuCompte.set(false)',
  },
})
export class Coque {
  private readonly session = inject(SessionService);
  private readonly router = inject(Router);

  protected readonly nomComplet = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly identifiant = computed(() => this.session.compte()?.identifiant ?? '');
  protected readonly initiales = computed(() => initiales(this.nomComplet()));
  protected readonly teinte = computed(() => teinte(this.identifiant()));
  protected readonly menuCompte = signal(false);
  protected readonly deconnexionEnCours = signal(false);
  /** Rappel affiché hors production : le dépôt et l'hébergement de test n'ont que des données fictives. */
  protected readonly environnementDeTest =
    isDevMode() ||
    (typeof location !== 'undefined' && /localhost|vercel\.app/.test(location.hostname));

  protected seDeconnecter(): void {
    this.menuCompte.set(false);
    this.deconnexionEnCours.set(true);
    this.session.deconnecter().subscribe(() => void this.router.navigateByUrl('/connexion'));
  }

  private readonly menuPrincipal: EntreeMenu[] = [
    { libelle: 'Tableau de bord', icone: 'tableauDeBord', lien: null },
    {
      libelle: "Demandes d'enregistrement",
      icone: 'demandes',
      lien: null,
      permission: 'noyau.demande.consulter',
    },
    { libelle: 'Agents', icone: 'agents', lien: null, permission: 'noyau.agent.consulter' },
    {
      libelle: 'Comptes utilisateurs',
      icone: 'comptes',
      lien: '/comptes',
      permission: 'noyau.compte.consulter',
    },
    {
      libelle: 'Rôles et permissions',
      icone: 'roles',
      lien: '/roles',
      permission: 'noyau.compte.consulter',
    },
  ];

  private readonly menuAdministration: EntreeMenu[] = [
    { libelle: 'Structures', icone: 'structures', lien: null },
    { libelle: 'Référentiels', icone: 'referentiels', lien: '/referentiels' },
    {
      libelle: "Journal d'audit",
      icone: 'audit',
      lien: '/audit',
      permission: 'noyau.audit.consulter',
    },
    { libelle: 'Paramètres', icone: 'parametres', lien: null, permission: 'noyau.parametre.gerer' },
  ];

  /** Seules les entrées autorisées par les permissions de la session sont affichées. */
  protected readonly principal = computed(() => this.visibles(this.menuPrincipal));
  protected readonly administration = computed(() => this.visibles(this.menuAdministration));

  private visibles(entrees: EntreeMenu[]): EntreeMenu[] {
    return entrees.filter((e) => !e.permission || this.session.possede(e.permission));
  }
}
