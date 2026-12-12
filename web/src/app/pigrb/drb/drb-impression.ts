import { Component, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DocumentDrbVue } from './document-drb';
import { DrbService } from './drb.service';
import { LIBELLES_STATUT_DRB } from './libelles';

/** Version imprimable du dernier document produit d'une DRB (impression par le navigateur). */
@Component({
  selector: 'pg-drb-impression',
  imports: [RouterLink, Icone, DocumentDrbVue],
  template: `
    <div class="entete pas-imprime">
      <div>
        <a class="retour" [routerLink]="['/drb', uuid()]"
          ><pg-icone nom="chevronGauche" [taille]="14" />Déclaration</a
        >
        <h1>Version imprimable</h1>
        @if (drb.value(); as d) {
          <p>
            {{ d.reference }} · {{ libellesStatut[d.statut] }}
            @if (d.statut !== 'VALIDEE' && d.statut !== 'DIFFUSEE') {
              · document non validé
            }
          </p>
        }
      </div>
      <div class="entete__actions">
        <button type="button" class="bouton bouton--principal" (click)="imprimer()">
          <pg-icone nom="imprimer" />Imprimer
        </button>
      </div>
    </div>
    <div class="page-corps">
      @if (drb.error()) {
        <p class="message message--erreur" role="alert">Cette déclaration est introuvable.</p>
      } @else if (drb.value(); as d) {
        @if (d.contenu; as c) {
          @if (d.statut !== 'VALIDEE' && d.statut !== 'DIFFUSEE') {
            <p class="filigrane">Projet · non validé</p>
          }
          <pg-document-drb [contenu]="c" />
        } @else {
          <p class="message message--avertissement">Aucun document produit pour l'instant.</p>
        }
      } @else {
        <p role="status">Chargement…</p>
      }
    </div>
  `,
  styles: `
    .filigrane {
      margin: 0 0 12px;
      color: var(--pg-danger);
      font-weight: 600;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
  `,
})
export class DrbImpression {
  private readonly service = inject(DrbService);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_DRB;
  protected readonly drb = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });

  protected imprimer(): void {
    window.print();
  }
}
