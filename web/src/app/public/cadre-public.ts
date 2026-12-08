import { Component, input } from '@angular/core';

/**
 * Cadre des écrans publics (connexion, activation, enregistrement) : bandeau tricolore
 * et logo officiel du Ministère du Budget (public/images/logo-ministere-budget.png).
 */
@Component({
  selector: 'pg-cadre-public',
  template: `
    <div class="bande" aria-hidden="true"><span></span><span></span><span></span></div>
    <header class="entete">
      <img
        class="entete__logo"
        src="images/logo-ministere-budget.png"
        alt="République Démocratique du Congo, Ministère du Budget"
        width="280"
        height="118"
      />
      <p class="entete__direction">Direction des Enquêtes et Analyses Macro-Budgétaires</p>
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
      padding: 32px 24px 0;
    }
    .entete__logo {
      display: block;
      width: 280px;
      max-width: 100%;
      height: auto;
      margin: 0 auto;
    }
    .entete__direction {
      margin: 12px 0 0;
      font-size: 13px;
      color: var(--pg-texte-doux);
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
