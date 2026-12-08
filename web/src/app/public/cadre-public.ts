import { Component, input } from '@angular/core';

/**
 * Cadre des écrans publics (connexion, activation, enregistrement) : bandeau tricolore
 * et en-tête institutionnel. Le logo officiel sera ajouté dès que le fichier sera fourni.
 */
@Component({
  selector: 'pg-cadre-public',
  template: `
    <div class="bande" aria-hidden="true"><span></span><span></span><span></span></div>
    <header class="entete">
      <p class="entete__pays">République Démocratique du Congo</p>
      <p class="entete__ministere">Ministère du Budget · DEAMB</p>
    </header>
    <main class="carte" [style.max-width.px]="largeur()">
      <ng-content />
    </main>
  `,
  styles: `
    :host {
      display: block;
      min-height: 100vh;
      background: var(--pg-fond);
    }
    .bande {
      display: flex;
      height: 6px;
    }
    .bande span {
      flex: 1;
    }
    .bande span:nth-child(1) {
      background: #00aeef;
    }
    .bande span:nth-child(2) {
      background: #fff200;
    }
    .bande span:nth-child(3) {
      background: #ed1c24;
    }
    .entete {
      text-align: center;
      padding: 40px 24px 0;
    }
    .entete p {
      margin: 0;
    }
    .entete__pays {
      font-size: 12px;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: var(--pg-texte-doux);
    }
    .entete__ministere {
      margin-top: 4px !important;
      font-size: 15px;
      font-weight: 600;
    }
    .carte {
      margin: 24px auto 48px;
      padding: 32px;
      background: var(--pg-surface);
      border: 1px solid var(--pg-bordure);
      border-radius: 16px;
    }
    @media (max-width: 480px) {
      .carte {
        margin: 16px 12px;
        padding: 24px 20px;
      }
    }
  `,
})
export class CadrePublic {
  readonly largeur = input(440);
}
