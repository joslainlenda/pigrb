import { Routes } from '@angular/router';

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
  // Écrans authentifiés, dans le cadre commun (l'authentification arrive à l'itération 2).
  {
    path: '',
    loadComponent: () => import('./coque/coque').then((m) => m.Coque),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'referentiels/grade' },
      {
        path: 'referentiels/:table',
        title: 'Référentiels · PIGRB',
        loadComponent: () => import('./noyau/referentiels/referentiels-page').then((m) => m.ReferentielsPage),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
