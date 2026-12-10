import { Component, input } from '@angular/core';

/**
 * Cadre des écrans publics (connexion, activation, enregistrement) : bandeau tricolore
 * et logo officiel du Ministère du Budget (public/images/logo-ministere-budget.png).
 */
@Component({
  selector: 'pg-cadre-public',
  template: `
    <div class="bande" aria-hidden="true"><span></span><span></span><span></span></div>
    <header class="cadre__entete">
      <img
        class="cadre__logo"
        src="images/logo-ministere-budget.png"
        alt="République Démocratique du Congo, Ministère du Budget"
        width="280"
        height="118"
      />
      <p class="cadre__direction">Direction des Enquêtes et Analyses Macro-Budgétaires</p>
    </header>
    <main class="cadre__carte" [style.max-width.px]="largeur()">
      <ng-content />
    </main>
  `,
  styles: `
    :host {
      display: block;
      min-height: 100vh;
      background: var(--pg-fond-public);
      /* Écrans publics : actions principales au bleu de la charte. */
      --pg-action: var(--pg-primaire);
      --pg-action-survol: var(--pg-primaire-fonce);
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
    /* Noms préfixés « cadre__ » : les styles globaux des pages (.entete…) ne s'y appliquent pas. */
    .cadre__entete {
      display: block;
      text-align: center;
      padding: 32px 24px 0;
    }
    .cadre__logo {
      display: block;
      width: 280px;
      max-width: 100%;
      height: auto;
      margin: 0 auto;
    }
    .cadre__direction {
      margin: 12px 0 0;
      font-size: 14px;
      color: var(--pg-texte-doux);
    }
    .cadre__carte {
      margin: 24px auto 48px;
      padding: 32px;
      background: var(--pg-surface);
      border: 1px solid var(--pg-bordure);
      border-radius: 16px;
    }
    @media (max-width: 480px) {
      .cadre__carte {
        margin: 16px 12px;
        padding: 24px 20px;
      }
    }
  `,
})
export class CadrePublic {
  readonly largeur = input(440);
}
