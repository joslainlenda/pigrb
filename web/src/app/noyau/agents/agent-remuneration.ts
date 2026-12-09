import { Component, inject, input, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import type { Agent, ElementRemuneration } from '../../api/types';
import { Icone } from '../../ui/icone';
import { JOUR_KINSHASA } from '../demandes/libelles';
import { AgentsService, ElementSaisi, aujourdhui } from './agents.service';
import { EtatAction } from './etat-action';

/**
 * Onglet « Rémunération » : éléments perçus ou non, sans montant. Chaque changement ferme la
 * ligne en cours la veille de la date d'effet et en ouvre une nouvelle (historique côté API).
 */
@Component({
  selector: 'pg-agent-remuneration',
  imports: [FormsModule, Icone],
  template: `
    <section class="bloc">
      <h2>
        <pg-icone nom="etiquette" />Éléments de rémunération
        @if (peutGerer() && !edition() && elements.value()) {
          <button type="button" class="lien bloc__modifier" (click)="modifier()">Modifier</button>
        }
      </h2>
      <p class="aide">Seule la perception est enregistrée, jamais le montant.</p>
      @if (elements.error()) {
        <p class="message message--erreur" role="alert">Les éléments n'ont pas pu être chargés.</p>
      } @else if (edition()) {
        <form (ngSubmit)="enregistrer()">
          @for (e of brouillon(); track e.type_code) {
            <label class="case">
              <input type="checkbox" [name]="e.type_code ?? ''" [(ngModel)]="e.percu" />
              {{ e.libelle }}
            </label>
          }
          <div class="grille">
            <div class="champ">
              <label for="re-effet">Date d'effet des changements *</label>
              <input id="re-effet" name="effet" type="date" required [(ngModel)]="effet" />
            </div>
          </div>
          @if (action.erreur()) {
            <div class="message message--erreur" role="alert">
              {{ action.erreur() }}
              @for (m of action.champs(); track $index) {
                <div>{{ m }}</div>
              }
            </div>
          }
          <div class="boutons">
            <button type="submit" class="bouton bouton--principal" [disabled]="action.envoi()">
              Enregistrer
            </button>
            <button type="button" class="bouton bouton--secondaire" (click)="edition.set(false)">
              Annuler
            </button>
          </div>
        </form>
      } @else if (elements.value(); as liste) {
        <dl>
          @for (e of liste; track e.type_code) {
            <dt>{{ e.libelle }}</dt>
            <dd>
              @if (e.percu) {
                <span class="statut" data-statut="ACTIF"
                  ><span class="statut__point" aria-hidden="true"></span>Perçu</span
                >
                <span class="doux"> depuis le {{ jour(e.depuis) }}</span>
              } @else {
                <span class="statut" data-statut="DESACTIVE"
                  ><span class="statut__point" aria-hidden="true"></span>Non perçu</span
                >
                @if (e.depuis) {
                  <span class="doux"> depuis le {{ jour(e.depuis) }}</span>
                }
              }
            </dd>
          }
        </dl>
      } @else {
        <p role="status">Chargement…</p>
      }
      @if (action.annonce(); as m) {
        <p class="message message--succes" role="status">{{ m }}</p>
      }
    </section>
  `,
  styles: `
    .case {
      display: flex;
      align-items: center;
      gap: 8px;
      min-height: 32px;
      font-size: 13.5px;
    }
  `,
})
export class AgentRemuneration {
  private readonly service = inject(AgentsService);

  readonly agent = input.required<Agent>();
  readonly peutGerer = input(false);

  protected readonly action = new EtatAction();
  protected readonly edition = signal(false);
  protected readonly brouillon = signal<ElementRemuneration[]>([]);
  protected effet = aujourdhui();

  protected readonly elements = rxResource({
    params: () => this.agent().uuid!,
    stream: ({ params }) => this.service.remuneration(params),
  });

  protected modifier(): void {
    this.action.effacer();
    this.brouillon.set((this.elements.value() ?? []).map((e) => ({ ...e })));
    this.effet = aujourdhui();
    this.edition.set(true);
  }

  protected enregistrer(): void {
    const avant = new Map((this.elements.value() ?? []).map((e) => [e.type_code, e.percu]));
    const changes: ElementSaisi[] = this.brouillon()
      .filter((e) => avant.get(e.type_code) !== e.percu)
      .map((e) => ({ type_code: e.type_code!, percu: !!e.percu, date_effet: this.effet }));
    if (!changes.length) {
      this.edition.set(false);
      return;
    }
    this.action.executer(
      this.service.majRemuneration(this.agent().uuid!, changes),
      'Éléments de rémunération enregistrés.',
      (liste) => {
        this.elements.set(liste);
        this.edition.set(false);
      },
    );
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }
}
