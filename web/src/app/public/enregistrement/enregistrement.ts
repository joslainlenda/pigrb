import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { CadrePublic } from '../cadre-public';

/** Formulaire public d'enregistrement : les 7 étapes sont réalisées avec le module 2. */
@Component({
  selector: 'pg-enregistrement',
  imports: [RouterLink, CadrePublic],
  template: `
    <pg-cadre-public [largeur]="720">
      <h1>Enregistrement d'un agent de la DEAMB</h1>
      <p>Le formulaire en 7 étapes sera disponible prochainement.</p>
      <a routerLink="/connexion">Accéder à la connexion</a>
    </pg-cadre-public>
  `,
  styles: `
    h1 {
      font-size: 24px;
      margin: 0 0 8px;
    }
    p {
      color: var(--pg-texte-doux);
    }
  `,
})
export class Enregistrement {}
