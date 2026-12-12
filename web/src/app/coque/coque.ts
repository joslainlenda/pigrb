import {
  Component,
  DOCUMENT,
  ElementRef,
  OnDestroy,
  computed,
  effect,
  inject,
  isDevMode,
  signal,
  viewChild,
} from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { SessionService } from '../auth/session.service';
import { Cloche } from '../noyau/notifications/cloche';
import { MessagerieService } from '../messagerie/messagerie.service';
import { Avatar } from '../ui/avatar';
import { Icone, NomIcone } from '../ui/icone';

interface EntreeMenu {
  libelle: string;
  icone: NomIcone;
  lien: string | null;
  /** Permission requise pour voir l'entrée (x-permission du contrat). */
  permission?: string;
  /** Rôle requis dans un module (préfixe de permission), quand l'écran n'a pas de permission propre. */
  module?: string;
  /** Pastille des conversations non lues (messagerie). */
  pastille?: boolean;
}

export type Theme = 'clair' | 'sombre';

/** Préférences d'affichage gardées dans le navigateur (aucune donnée personnelle). */
const CLE_THEME = 'pigrb.theme';
const CLE_MENU = 'pigrb.menu-replie';
/** En dessous de cette largeur, le menu devient un panneau qui s'ouvre par-dessus le contenu. */
const ECRAN_ETROIT = '(max-width: 860px)';

function lirePreference(cle: string): string | null {
  try {
    return localStorage.getItem(cle);
  } catch {
    return null;
  }
}

function ecrirePreference(cle: string, valeur: string): void {
  try {
    localStorage.setItem(cle, valeur);
  } catch {
    // Navigation privée ou stockage refusé : la préférence vaut pour la session seulement.
  }
}

/** Comparaison sans casse ni accents (« referentiel » trouve « Référentiels »). */
function normaliser(texte: string): string {
  return texte.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
}

/**
 * Cadre commun des écrans authentifiés : menu latéral repliable, barre supérieure (recherche,
 * thème, compte) et zone de travail. Le thème sombre ne s'applique qu'ici : en sortant de la coque
 * (déconnexion), les écrans publics retrouvent le thème clair.
 */
@Component({
  selector: 'pg-coque',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, NgTemplateOutlet, Icone, Avatar, Cloche],
  templateUrl: './coque.html',
  styleUrl: './coque.scss',
  host: {
    '(document:keydown.escape)': 'fermerTout()',
    '(document:keydown)': 'raccourci($event)',
  },
})
export class Coque implements OnDestroy {
  protected readonly session = inject(SessionService);
  private readonly router = inject(Router);
  private readonly document = inject(DOCUMENT);

  protected readonly nomComplet = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly identifiant = computed(() => this.session.compte()?.identifiant ?? '');
  protected readonly menuCompte = signal(false);
  protected readonly deconnexionEnCours = signal(false);
  /** Rappel affiché hors production : le dépôt et l'hébergement de test n'ont que des données fictives. */
  protected readonly environnementDeTest =
    isDevMode() ||
    (typeof location !== 'undefined' && /localhost|vercel\.app/.test(location.hostname));

  // --- Menu latéral : replié en rail d'icônes (grand écran) ou panneau ouvert (petit écran) ---
  protected readonly replie = signal(lirePreference(CLE_MENU) === 'oui');
  protected readonly menuMobile = signal(false);

  protected basculerMenu(): void {
    if (this.ecranEtroit()) {
      this.menuMobile.update((ouvert) => !ouvert);
    } else {
      this.replie.update((r) => !r);
      ecrirePreference(CLE_MENU, this.replie() ? 'oui' : 'non');
    }
  }

  protected readonly libelleBascule = computed(() =>
    this.replie() && !this.menuMobile() ? 'Déplier le menu' : 'Replier le menu',
  );

  private ecranEtroit(): boolean {
    return typeof matchMedia !== 'undefined' && matchMedia(ECRAN_ETROIT).matches;
  }

  // --- Thème ---
  protected readonly theme = signal<Theme>(this.themeInitial());

  protected basculerTheme(): void {
    this.theme.update((t) => (t === 'sombre' ? 'clair' : 'sombre'));
    ecrirePreference(CLE_THEME, this.theme());
  }

  private themeInitial(): Theme {
    const choix = lirePreference(CLE_THEME);
    if (choix === 'clair' || choix === 'sombre') {
      return choix;
    }
    return typeof matchMedia !== 'undefined' && matchMedia('(prefers-color-scheme: dark)').matches
      ? 'sombre'
      : 'clair';
  }

  // --- Recherche des écrans (en attendant la recherche des agents et des demandes) ---
  private readonly champRecherche = viewChild<ElementRef<HTMLInputElement>>('champRecherche');
  protected readonly recherche = signal('');
  protected readonly rechercheOuverte = signal(false);
  protected readonly resultatActif = signal(0);

  protected readonly resultats = computed(() => {
    const terme = normaliser(this.recherche());
    const cibles: EntreeMenu[] = [
      ...this.principal(),
      ...this.administration(),
      ...this.modules(),
      { libelle: 'Changer mon mot de passe', icone: 'cle', lien: '/mot-de-passe' } as EntreeMenu,
    ].filter((e) => e.lien);
    return terme ? cibles.filter((e) => normaliser(e.libelle).includes(terme)) : cibles;
  });

  protected saisirRecherche(valeur: string): void {
    this.recherche.set(valeur);
    this.resultatActif.set(0);
    this.rechercheOuverte.set(true);
  }

  protected clavierRecherche(evenement: KeyboardEvent): void {
    const nombre = this.resultats().length;
    if (evenement.key === 'ArrowDown' && nombre) {
      evenement.preventDefault();
      this.rechercheOuverte.set(true);
      this.resultatActif.update((i) => (i + 1) % nombre);
    } else if (evenement.key === 'ArrowUp' && nombre) {
      evenement.preventDefault();
      this.resultatActif.update((i) => (i - 1 + nombre) % nombre);
    } else if (evenement.key === 'Enter') {
      const cible = this.resultats()[this.resultatActif()];
      if (cible) {
        evenement.preventDefault();
        this.ouvrir(cible);
      }
    }
  }

  protected ouvrir(entree: EntreeMenu): void {
    this.rechercheOuverte.set(false);
    this.recherche.set('');
    this.champRecherche()?.nativeElement.blur();
    if (entree.lien) {
      void this.router.navigateByUrl(entree.lien);
    }
  }

  /** Donne le focus au champ de recherche de la barre supérieure (⌘K, Ctrl+K ou menu latéral). */
  protected focaliserRecherche(): void {
    this.menuMobile.set(false);
    this.champRecherche()?.nativeElement.focus();
    this.rechercheOuverte.set(true);
  }

  protected raccourci(evenement: KeyboardEvent): void {
    if ((evenement.metaKey || evenement.ctrlKey) && evenement.key.toLowerCase() === 'k') {
      evenement.preventDefault();
      this.focaliserRecherche();
    }
  }

  protected fermerTout(): void {
    this.menuCompte.set(false);
    this.rechercheOuverte.set(false);
    this.menuMobile.set(false);
  }

  /** Conversations non lues : pastille de l'entrée « Messagerie », relue chaque minute. */
  private readonly messagerie = inject(MessagerieService);
  protected readonly messagesNonLus = this.messagerie.nonLues;
  private readonly minuterieMessages = setInterval(
    () => this.messagerie.actualiserNonLues(),
    60_000,
  );

  constructor() {
    this.messagerie.actualiserNonLues();
    effect(() => {
      this.document.documentElement.dataset['theme'] = this.theme();
    });
    // Sur petit écran, le panneau du menu se referme une fois la page choisie.
    this.router.events
      .pipe(
        filter((e) => e instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe(() => this.menuMobile.set(false));
  }

  ngOnDestroy(): void {
    clearInterval(this.minuterieMessages);
    delete this.document.documentElement.dataset['theme'];
  }

  protected seDeconnecter(): void {
    this.menuCompte.set(false);
    this.deconnexionEnCours.set(true);
    this.session.deconnecter().subscribe(() => void this.router.navigateByUrl('/connexion'));
  }

  private readonly menuPrincipal: EntreeMenu[] = [
    {
      libelle: 'Tableau de bord',
      icone: 'tableauDeBord',
      lien: '/tableau-de-bord',
      module: 'noyau.',
    },
    // Messagerie interne : tout compte actif (12/12/2026).
    { libelle: 'Messagerie', icone: 'messagerie', lien: '/messagerie', pastille: true },
    {
      libelle: "Demandes d'enregistrement",
      icone: 'demandes',
      lien: '/demandes',
      permission: 'noyau.demande.consulter',
    },
    { libelle: 'Agents', icone: 'agents', lien: '/agents', permission: 'noyau.agent.consulter' },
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
    // Réservés aux rôles du noyau : un agent de saisie PIGRB ne les voit pas (12/12/2026).
    { libelle: 'Structures', icone: 'structures', lien: '/structures', module: 'noyau.' },
    { libelle: 'Référentiels', icone: 'referentiels', lien: '/referentiels', module: 'noyau.' },
    {
      libelle: "Journal d'audit",
      icone: 'audit',
      lien: '/audit',
      permission: 'noyau.audit.consulter',
    },
    { libelle: 'Paramètres', icone: 'parametres', lien: null, permission: 'noyau.parametre.gerer' },
  ];

  /** Module PIGRB (lot 2) : gestion des risques budgétaires. */
  private readonly menuModules: EntreeMenu[] = [
    {
      libelle: 'Tableau de bord des risques',
      icone: 'tableauDeBord',
      lien: '/pilotage',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Registre des risques',
      icone: 'risques',
      lien: '/risques',
      permission: 'pigrb.risque.consulter',
    },
    {
      libelle: 'Cartographie',
      icone: 'matrice',
      lien: '/cartographie',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Alertes',
      icone: 'notifications',
      lien: '/alertes',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Données économiques',
      icone: 'jauge',
      lien: '/donnees',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Simulations',
      icone: 'courbe',
      lien: '/simulations',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Passifs éventuels',
      icone: 'bouclier',
      lien: '/passifs',
      permission: 'pigrb.analyse.consulter',
    },
    {
      libelle: 'Déclarations (DRB)',
      icone: 'dossier',
      lien: '/drb',
      permission: 'pigrb.analyse.consulter',
    },
  ];

  /** Seules les entrées autorisées par les permissions de la session sont affichées. */
  protected readonly principal = computed(() => this.visibles(this.menuPrincipal));
  protected readonly administration = computed(() => this.visibles(this.menuAdministration));
  protected readonly modules = computed(() => this.visibles(this.menuModules));

  private visibles(entrees: EntreeMenu[]): EntreeMenu[] {
    return entrees.filter(
      (e) =>
        (!e.permission || this.session.possede(e.permission)) &&
        (!e.module || this.session.possedeModule(e.module)),
    );
  }
}
