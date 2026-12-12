import { Routes } from '@angular/router';
import { authGuard } from './auth/auth.guard';
import { accueilGuard, exigeModule, exigePermission } from './auth/permission.guard';

export const routes: Routes = [
  // Écrans publics, sans le cadre de l'application.
  {
    path: 'enregistrement',
    title: "Enregistrement d'un agent · PIGRB",
    loadComponent: () =>
      import('./public/enregistrement/enregistrement').then((m) => m.Enregistrement),
  },
  {
    path: 'suivi',
    title: 'Suivi de ma demande · PIGRB',
    loadComponent: () => import('./public/suivi/suivi').then((m) => m.Suivi),
  },
  {
    path: 'connexion',
    title: 'Connexion · PIGRB',
    loadComponent: () => import('./public/connexion/connexion').then((m) => m.Connexion),
  },
  {
    path: 'activation',
    title: 'Activation du compte · PIGRB',
    loadComponent: () => import('./public/activation/activation').then((m) => m.Activation),
  },
  // Écrans authentifiés, dans le cadre commun.
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./coque/coque').then((m) => m.Coque),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'tableau-de-bord' },
      {
        path: 'tableau-de-bord',
        title: 'Tableau de bord · PIGRB',
        canActivate: [accueilGuard],
        loadComponent: () =>
          import('./noyau/tableau-de-bord/tableau-de-bord').then((m) => m.TableauDeBord),
      },
      {
        path: 'messagerie',
        title: 'Messagerie · PIGRB',
        loadComponent: () => import('./messagerie/messagerie-page').then((m) => m.MessageriePage),
      },
      {
        path: 'messagerie/:uuid',
        title: 'Messagerie · PIGRB',
        loadComponent: () => import('./messagerie/messagerie-page').then((m) => m.MessageriePage),
      },
      {
        path: 'structures',
        title: 'Structures · PIGRB',
        canActivate: [exigeModule('noyau.')],
        loadComponent: () =>
          import('./noyau/structures/structures-page').then((m) => m.StructuresPage),
      },
      // Le menu pointe sur /referentiels : on ouvre la première table.
      { path: 'referentiels', pathMatch: 'full', redirectTo: 'referentiels/grade' },
      {
        path: 'referentiels/:table',
        title: 'Référentiels · PIGRB',
        canActivate: [exigeModule('noyau.')],
        loadComponent: () =>
          import('./noyau/referentiels/referentiels-page').then((m) => m.ReferentielsPage),
      },
      {
        path: 'demandes',
        title: "Demandes d'enregistrement · PIGRB",
        canActivate: [exigePermission('noyau.demande.consulter')],
        loadComponent: () => import('./noyau/demandes/demandes-page').then((m) => m.DemandesPage),
      },
      {
        path: 'demandes/:uuid',
        title: "Demande d'enregistrement · PIGRB",
        canActivate: [exigePermission('noyau.demande.consulter')],
        loadComponent: () => import('./noyau/demandes/demande-page').then((m) => m.DemandePage),
      },
      {
        path: 'agents',
        title: 'Agents · PIGRB',
        canActivate: [exigePermission('noyau.agent.consulter')],
        loadComponent: () => import('./noyau/agents/agents-page').then((m) => m.AgentsPage),
      },
      {
        path: 'agents/:uuid',
        title: 'Fiche agent · PIGRB',
        canActivate: [exigePermission('noyau.agent.consulter')],
        loadComponent: () => import('./noyau/agents/agent-page').then((m) => m.AgentPage),
      },
      {
        path: 'comptes',
        title: 'Comptes utilisateurs · PIGRB',
        canActivate: [exigePermission('noyau.compte.consulter')],
        loadComponent: () => import('./noyau/comptes/comptes-page').then((m) => m.ComptesPage),
      },
      {
        path: 'roles',
        title: 'Rôles et permissions · PIGRB',
        canActivate: [exigePermission('noyau.compte.consulter')],
        loadComponent: () => import('./noyau/roles/roles-page').then((m) => m.RolesPage),
      },
      {
        path: 'audit',
        title: "Journal d'audit · PIGRB",
        canActivate: [exigePermission('noyau.audit.consulter')],
        loadComponent: () => import('./noyau/audit/audit-page').then((m) => m.AuditPage),
      },
      // Module PIGRB : registre des risques budgétaires.
      {
        path: 'risques',
        title: 'Registre des risques · PIGRB',
        canActivate: [exigePermission('pigrb.risque.consulter')],
        loadComponent: () => import('./pigrb/registre/risques-page').then((m) => m.RisquesPage),
      },
      {
        path: 'risques/nouveau',
        title: 'Nouvelle fiche de risque · PIGRB',
        canActivate: [exigePermission('pigrb.risque.saisir')],
        loadComponent: () =>
          import('./pigrb/registre/risque-formulaire').then((m) => m.RisqueFormulaire),
      },
      {
        path: 'risques/:uuid',
        title: 'Fiche de risque · PIGRB',
        canActivate: [exigePermission('pigrb.risque.consulter')],
        loadComponent: () => import('./pigrb/registre/risque-page').then((m) => m.RisquePage),
      },
      {
        path: 'risques/:uuid/modifier',
        title: 'Modifier une fiche de risque · PIGRB',
        canActivate: [exigePermission('pigrb.risque.saisir')],
        loadComponent: () =>
          import('./pigrb/registre/risque-formulaire').then((m) => m.RisqueFormulaire),
      },
      // Étape 5b : évaluations et cartographie.
      {
        path: 'risques/:fiche/evaluations/nouvelle',
        title: 'Nouvelle évaluation · PIGRB',
        canActivate: [exigePermission('pigrb.risque.evaluer')],
        loadComponent: () =>
          import('./pigrb/evaluation/evaluation-formulaire').then((m) => m.EvaluationFormulaire),
      },
      {
        path: 'evaluations/:uuid',
        title: 'Évaluation d’un risque · PIGRB',
        canActivate: [exigePermission('pigrb.risque.consulter')],
        loadComponent: () =>
          import('./pigrb/evaluation/evaluation-page').then((m) => m.EvaluationPage),
      },
      {
        path: 'evaluations/:uuid/modifier',
        title: 'Modifier une évaluation · PIGRB',
        canActivate: [exigePermission('pigrb.risque.evaluer')],
        loadComponent: () =>
          import('./pigrb/evaluation/evaluation-formulaire').then((m) => m.EvaluationFormulaire),
      },
      // Étape 5c : mesures d'atténuation et leur suivi.
      {
        path: 'risques/:fiche/mesures/nouvelle',
        title: 'Nouvelle mesure d’atténuation · PIGRB',
        canActivate: [exigePermission('pigrb.mesure.gerer')],
        loadComponent: () =>
          import('./pigrb/mesures/mesure-formulaire').then((m) => m.MesureFormulaire),
      },
      {
        path: 'mesures/:uuid',
        title: 'Mesure d’atténuation · PIGRB',
        canActivate: [exigePermission('pigrb.risque.consulter')],
        loadComponent: () => import('./pigrb/mesures/mesure-page').then((m) => m.MesurePage),
      },
      {
        path: 'mesures/:uuid/modifier',
        title: 'Modifier une mesure d’atténuation · PIGRB',
        canActivate: [exigePermission('pigrb.mesure.gerer')],
        loadComponent: () =>
          import('./pigrb/mesures/mesure-formulaire').then((m) => m.MesureFormulaire),
      },
      {
        path: 'cartographie',
        title: 'Cartographie des risques · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () =>
          import('./pigrb/cartographie/cartographie-page').then((m) => m.CartographiePage),
      },
      // Étape 5d : alertes sur les risques.
      {
        path: 'alertes',
        title: 'Alertes sur les risques · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/alertes/alertes-page').then((m) => m.AlertesPage),
      },
      {
        path: 'alertes/regles',
        title: 'Règles d’alerte · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/alertes/regles-page').then((m) => m.ReglesPage),
      },
      {
        path: 'alertes/:uuid',
        title: 'Alerte · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/alertes/alerte-page').then((m) => m.AlertePage),
      },
      // Étape 5e : données économiques.
      {
        path: 'donnees',
        title: 'Données économiques · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/donnees/donnees-page').then((m) => m.DonneesPage),
      },
      {
        path: 'donnees/jeux',
        title: 'Jeux de données · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/donnees/jeux-page').then((m) => m.JeuxPage),
      },
      {
        path: 'donnees/jeux/nouveau',
        title: 'Nouveau jeu de données · PIGRB',
        canActivate: [exigePermission('pigrb.donnee.saisir')],
        loadComponent: () => import('./pigrb/donnees/jeu-formulaire').then((m) => m.JeuFormulaire),
      },
      {
        path: 'donnees/jeux/:uuid',
        title: 'Jeu de données · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/donnees/jeu-page').then((m) => m.JeuPage),
      },
      // Étape 5f : simulations et modèles de transmission.
      {
        path: 'simulations',
        title: 'Simulations · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () =>
          import('./pigrb/simulations/simulations-page').then((m) => m.SimulationsPage),
      },
      {
        path: 'simulations/nouvelle',
        title: 'Nouvelle simulation · PIGRB',
        canActivate: [exigePermission('pigrb.simulation.executer')],
        loadComponent: () =>
          import('./pigrb/simulations/simulation-formulaire').then((m) => m.SimulationFormulaire),
      },
      {
        path: 'simulations/modeles',
        title: 'Modèles de transmission · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/simulations/modeles-page').then((m) => m.ModelesPage),
      },
      {
        path: 'simulations/modeles/nouveau',
        title: 'Nouveau modèle de transmission · PIGRB',
        canActivate: [exigePermission('pigrb.methode.gerer')],
        loadComponent: () => import('./pigrb/simulations/modele-page').then((m) => m.ModelePage),
      },
      {
        path: 'simulations/modeles/:uuid',
        title: 'Modèle de transmission · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/simulations/modele-page').then((m) => m.ModelePage),
      },
      {
        path: 'simulations/:uuid/modifier',
        title: 'Modifier une simulation · PIGRB',
        canActivate: [exigePermission('pigrb.simulation.executer')],
        loadComponent: () =>
          import('./pigrb/simulations/simulation-formulaire').then((m) => m.SimulationFormulaire),
      },
      {
        path: 'simulations/:uuid',
        title: 'Simulation · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () =>
          import('./pigrb/simulations/simulation-page').then((m) => m.SimulationPage),
      },
      // Étape 5g : passifs éventuels.
      {
        path: 'passifs',
        title: 'Passifs éventuels · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/passifs/passifs-page').then((m) => m.PassifsPage),
      },
      {
        path: 'passifs/nouveau',
        title: 'Nouveau passif éventuel · PIGRB',
        canActivate: [exigePermission('pigrb.passif.gerer')],
        loadComponent: () =>
          import('./pigrb/passifs/passif-formulaire').then((m) => m.PassifFormulaire),
      },
      {
        path: 'passifs/:uuid/modifier',
        title: 'Modifier un passif éventuel · PIGRB',
        canActivate: [exigePermission('pigrb.passif.gerer')],
        loadComponent: () =>
          import('./pigrb/passifs/passif-formulaire').then((m) => m.PassifFormulaire),
      },
      {
        path: 'passifs/:uuid',
        title: 'Passif éventuel · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/passifs/passif-page').then((m) => m.PassifPage),
      },
      // Étape 5h : tableau de bord et DRB.
      {
        path: 'pilotage',
        title: 'Tableau de bord des risques · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/pilotage/pilotage-page').then((m) => m.PilotagePage),
      },
      {
        path: 'drb',
        title: 'Déclarations sur les risques budgétaires · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/drb/drb-liste').then((m) => m.DrbListe),
      },
      {
        path: 'drb/criteres',
        title: 'Critères de sélection de la DRB · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/drb/drb-criteres').then((m) => m.DrbCriteres),
      },
      {
        path: 'drb/nouvelle',
        title: 'Nouvelle DRB · PIGRB',
        canActivate: [exigePermission('pigrb.drb.preparer')],
        loadComponent: () => import('./pigrb/drb/drb-formulaire').then((m) => m.DrbFormulaire),
      },
      {
        path: 'drb/:uuid/modifier',
        title: 'Modifier une DRB · PIGRB',
        canActivate: [exigePermission('pigrb.drb.preparer')],
        loadComponent: () => import('./pigrb/drb/drb-formulaire').then((m) => m.DrbFormulaire),
      },
      {
        path: 'drb/:uuid/document',
        title: 'DRB, version imprimable · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/drb/drb-impression').then((m) => m.DrbImpression),
      },
      {
        path: 'drb/:uuid',
        title: 'DRB · PIGRB',
        canActivate: [exigePermission('pigrb.analyse.consulter')],
        loadComponent: () => import('./pigrb/drb/drb-page').then((m) => m.DrbPage),
      },
      {
        path: 'mot-de-passe',
        title: 'Mon mot de passe · PIGRB',
        loadComponent: () =>
          import('./noyau/mot-de-passe/mot-de-passe-page').then((m) => m.MotDePassePage),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
