import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

/** Formulaire public d'enregistrement : les 7 étapes sont réalisées à l'itération 3. */
@Component({
  selector: 'pg-enregistrement',
  imports: [RouterLink],
  template: `
    <div class="bande" aria-hidden="true"><span></span><span></span><span></span></div>
    <main class="public">
      <h1>Enregistrement d'un agent de la DEAMB</h1>
      <p>Le formulaire en 7 étapes sera disponible à l'itération 3.</p>
      <a routerLink="/connexion">Accéder à la connexion</a>
    </main>
  `,
  styles: `
    .bande { display: flex; height: 4px; }
    .bande span { flex: 1; }
    .bande span:nth-child(1) { background: #00aeef; }
    .bande span:nth-child(2) { background: #fff200; }
    .bande span:nth-child(3) { background: #ed1c24; }
    .public { max-width: 720px; margin: 48px auto; padding: 0 24px; }
    h1 { font-size: 28px; margin: 0 0 8px; }
    p { color: var(--pg-texte-doux); }
  `,
})
export class Enregistrement {}
