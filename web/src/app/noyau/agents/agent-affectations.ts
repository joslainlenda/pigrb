import { NgTemplateOutlet } from '@angular/common';
import { Component, computed, inject, input, output, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import type { Agent, Structure } from '../../api/types';
import { Icone } from '../../ui/icone';
import { JOUR_KINSHASA } from '../demandes/libelles';
import { AgentsService } from './agents.service';
import { EtatAction } from './etat-action';

/** Onglet « Affectations et transferts » : historique et ajout, la précédente close la veille. */
@Component({
  selector: 'pg-agent-affectations',
  imports: [NgTemplateOutlet, ReactiveFormsModule, Icone],
  template: `
    <section class="bloc">
      <h2>
        <pg-icone nom="structures" />Affectations
        @if (peutGerer() && panneau() !== 'affectation') {
          <button type="button" class="lien bloc__modifier" (click)="ouvrir('affectation')">
            Nouvelle affectation
          </button>
        }
      </h2>
      @if (panneau() === 'affectation') {
        <form [formGroup]="affectation" (ngSubmit)="affecter()" novalidate class="formulaire">
          <p class="aide">L'affectation en cours sera close la veille de la date de début.</p>
          <div class="grille">
            <div class="champ">
              <label for="af-structure">Structure *</label>
              <select id="af-structure" formControlName="structure_uuid">
                <option value="">Choisir…</option>
                @for (s of structures(); track s.uuid) {
                  <option [value]="s.uuid">{{ s.retrait }}{{ s.code }} · {{ s.libelle }}</option>
                }
              </select>
            </div>
            <div class="champ">
              <label for="af-debut">Date de début *</label>
              <input id="af-debut" type="date" formControlName="date_debut" />
            </div>
            <div class="champ">
              <label for="af-ref">Réf. de la commission</label>
              <input id="af-ref" formControlName="reference_commission" />
            </div>
            <div class="champ">
              <label for="af-date">Date de la commission</label>
              <input id="af-date" type="date" formControlName="date_commission" />
            </div>
          </div>
          <ng-container *ngTemplateOutlet="pied" />
        </form>
      }
      @if (affectations.value(); as liste) {
        <ol class="historique">
          @for (af of liste; track $index) {
            <li>
              <strong>{{ af.structure?.code }} · {{ af.structure?.libelle }}</strong>
              <span class="historique__quand">
                du {{ jour(af.date_debut) }}
                {{ af.date_fin ? 'au ' + jour(af.date_fin) : '(en cours)' }}
                @if (af.reference_commission) {
                  · commission {{ af.reference_commission }}
                }
              </span>
            </li>
          } @empty {
            <li class="doux">Aucune affectation.</li>
          }
        </ol>
      } @else if (affectations.error()) {
        <p class="message message--erreur" role="alert">L'historique n'a pas pu être chargé.</p>
      }
    </section>

    <section class="bloc">
      <h2>
        <pg-icone nom="dossier" />Arrêtés de transfert
        @if (peutGerer() && panneau() !== 'transfert') {
          <button type="button" class="lien bloc__modifier" (click)="ouvrir('transfert')">
            Ajouter un arrêté
          </button>
        }
      </h2>
      @if (panneau() === 'transfert') {
        <form [formGroup]="transfert" (ngSubmit)="ajouterTransfert()" novalidate class="formulaire">
          <div class="grille">
            <div class="champ">
              <label for="tr-ref">Référence de l'arrêté *</label>
              <input id="tr-ref" formControlName="reference_arrete" />
            </div>
            <div class="champ">
              <label for="tr-date">Date de l'arrêté</label>
              <input id="tr-date" type="date" formControlName="date_arrete" />
            </div>
          </div>
          <div class="champ">
            <label for="tr-commentaire">Commentaire</label>
            <input id="tr-commentaire" formControlName="commentaire" />
          </div>
          <ng-container *ngTemplateOutlet="pied" />
        </form>
      }
      @if (transferts.value(); as liste) {
        <dl>
          @for (t of liste; track t.uuid) {
            <dt>{{ jour(t.date_arrete) }}</dt>
            <dd>
              {{ t.reference_arrete }}
              @if (t.commentaire) {
                <span class="doux"> · {{ t.commentaire }}</span>
              }
            </dd>
          } @empty {
            <dd class="doux">Aucun arrêté de transfert.</dd>
          }
        </dl>
      }
    </section>

    @if (action.annonce(); as m) {
      <p class="message message--succes" role="status">{{ m }}</p>
    }

    <ng-template #pied>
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
        <button type="button" class="bouton bouton--secondaire" (click)="panneau.set(null)">
          Annuler
        </button>
      </div>
    </ng-template>
  `,
  styles: `
    .formulaire {
      margin-bottom: 14px;
    }
    .historique strong {
      font-size: 13.5px;
      font-weight: 500;
    }
  `,
})
export class AgentAffectations {
  private readonly service = inject(AgentsService);
  private readonly fb = inject(NonNullableFormBuilder);

  readonly agent = input.required<Agent>();
  readonly peutGerer = input(false);
  /** L'affectation en cours de la fiche a changé. */
  readonly modifie = output<void>();

  protected readonly action = new EtatAction();
  protected readonly panneau = signal<'affectation' | 'transfert' | null>(null);

  protected readonly affectations = rxResource({
    params: () => this.agent().uuid!,
    stream: ({ params }) => this.service.affectations(params),
  });
  protected readonly transferts = rxResource({
    params: () => this.agent().uuid!,
    stream: ({ params }) => this.service.transferts(params),
  });
  private readonly referentiels = rxResource({ stream: () => this.service.referentiels$ });

  /** Toutes les structures, à plat, indentées selon leur niveau. */
  protected readonly structures = computed(() => {
    const aPlat: (Structure & { retrait: string })[] = [];
    const parcourir = (s: Structure | undefined, niveau: number): void => {
      if (!s) {
        return;
      }
      aPlat.push({ ...s, retrait: '  '.repeat(niveau) });
      (s.enfants ?? []).forEach((e) => parcourir(e, niveau + 1));
    };
    parcourir(this.referentiels.value()?.structures, 0);
    return aPlat;
  });

  protected readonly affectation = this.fb.group({
    structure_uuid: ['', Validators.required],
    date_debut: ['', Validators.required],
    reference_commission: [''],
    date_commission: [''],
  });
  protected readonly transfert = this.fb.group({
    reference_arrete: ['', Validators.required],
    date_arrete: [''],
    commentaire: [''],
  });

  protected ouvrir(panneau: 'affectation' | 'transfert'): void {
    this.action.effacer();
    this.affectation.reset();
    this.transfert.reset();
    this.panneau.set(panneau);
  }

  protected affecter(): void {
    if (this.affectation.invalid) {
      this.affectation.markAllAsTouched();
      return;
    }
    const v = this.affectation.getRawValue();
    this.action.executer(
      this.service.affecter(this.agent().uuid!, {
        structure_uuid: v.structure_uuid,
        date_debut: v.date_debut,
        reference_commission: v.reference_commission || undefined,
        date_commission: v.date_commission || undefined,
      }),
      'Nouvelle affectation enregistrée.',
      () => {
        this.panneau.set(null);
        this.affectations.reload();
        this.modifie.emit();
      },
    );
  }

  protected ajouterTransfert(): void {
    if (this.transfert.invalid) {
      this.transfert.markAllAsTouched();
      return;
    }
    const v = this.transfert.getRawValue();
    this.action.executer(
      this.service.ajouterTransfert(this.agent().uuid!, {
        reference_arrete: v.reference_arrete.trim(),
        date_arrete: v.date_arrete || null,
        commentaire: v.commentaire.trim() || null,
      }),
      'Arrêté de transfert ajouté.',
      () => {
        this.panneau.set(null);
        this.transferts.reload();
      },
    );
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }
}
