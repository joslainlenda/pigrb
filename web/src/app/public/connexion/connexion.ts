import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

/** Écran de connexion : branché sur Laravel Sanctum à l'itération 2. */
@Component({
  selector: 'pg-connexion',
  imports: [RouterLink],
  template: `
    <div class="bande" aria-hidden="true"><span></span><span></span><span></span></div>
    <main class="public">
      <h1>Connexion à la plateforme</h1>
      <p>La connexion sera disponible à l'itération 2.</p>
      <a routerLink="/enregistrement">Remplir le formulaire d'enregistrement</a>
    </main>
  `,
  styles: `
    .bande { display: flex; height: 4px; }
    .bande span { flex: 1; }
    .bande span:nth-child(1) { background: #00aeef; }
    .bande span:nth-child(2) { background: #fff200; }
    .bande span:nth-child(3) { background: #ed1c24; }
    .public { max-width: 420px; margin: 80px auto; padding: 0 24px; text-align: center; }
    h1 { font-size: 22px; margin: 0 0 8px; }
    p { color: var(--pg-texte-doux); }
  `,
})
export class Connexion {}
