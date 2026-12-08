import { Routes } from '@angular/router';
import { authGuard } from './auth/auth.guard';
import { exigePermission } from './auth/permission.guard';

export const routes: Routes = [
  // Écrans publics, sans le cadre de l'application.
  {
    path: 'enregistrement',
    title: "Enregistrement d'un agent · PIGRB",
    loadComponent: () => import('./public/enregistrement/enregistrement').then((m) => m.Enregistrement),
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
      { path: '', pathMatch: 'full', redirectTo: 'referentiels/grade' },
      {
        path: 'referentiels/:table',
        title: 'Référentiels · PIGRB',
        loadComponent: () => import('./noyau/referentiels/referentiels-page').then((m) => m.ReferentielsPage),
      },
      {
        path: 'comptes',
        title: 'Comptes utilisateurs · PIGRB',
        canActivate: [exigePermission('noyau.compte.consulter')],
        loadComponent: () => import('./noyau/comptes/comptes-page').then((m) => m.ComptesPage),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
