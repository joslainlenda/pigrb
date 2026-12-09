import { NgTemplateOutlet } from '@angular/common';
import { Component, computed, inject, input, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import {
  FormControl,
  NonNullableFormBuilder,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import type { Agent, CompteBancaire } from '../../api/types';
import { Icone } from '../../ui/icone';
import { JOUR_KINSHASA } from '../demandes/libelles';
import { AgentsService, aujourdhui } from './agents.service';
import { EtatAction } from './etat-action';

/**
 * Onglet « Comptes bancaires » : numéros masqués ; l'affichage en clair est une action
 * explicite, journalisée par l'API, et le numéro n'est gardé qu'à l'écran.
 */
@Component({
  selector: 'pg-agent-comptes',
  imports: [NgTemplateOutlet, ReactiveFormsModule, Icone],
  template: `
    <section class="bloc">
      <h2>
        <pg-icone nom="cle" />Comptes bancaires
        @if (peutGerer() && !ajout()) {
          <button type="button" class="lien bloc__modifier" (click)="ouvrirAjout()">
            Ajouter un compte
          </button>
        }
      </h2>

      @if (ajout()) {
        <form [formGroup]="formulaire" (ngSubmit)="ajouter()" novalidate class="formulaire">
          <div class="grille">
            <div class="champ">
              <label for="cb-banque">Banque *</label>
              <select id="cb-banque" formControlName="banque_code">
                @for (b of banques(); track b.code) {
                  <option [value]="b.code">{{ b.libelle }}</option>
                }
              </select>
            </div>
            <div class="champ">
              <label for="cb-numero">Numéro de compte *</label>
              <input
                id="cb-numero"
                formControlName="numero"
                autocomplete="off"
                inputmode="numeric"
              />
            </div>
          </div>
          <label class="case">
            <input type="checkbox" formControlName="principal" />
            Compte principal (celui qui reçoit les versements)
          </label>
          <ng-container [ngTemplateOutlet]="erreurs" />
          <div class="boutons">
            <button type="submit" class="bouton bouton--principal" [disabled]="action.envoi()">
              Enregistrer
            </button>
            <button type="button" class="bouton bouton--secondaire" (click)="ajout.set(false)">
              Annuler
            </button>
          </div>
        </form>
      }

      @if (comptes.error()) {
        <p class="message message--erreur" role="alert">Les comptes n'ont pas pu être chargés.</p>
      } @else if (comptes.value(); as liste) {
        @if (!liste.length) {
          <p class="doux">Aucun compte enregistré.</p>
        } @else {
          <div class="liste liste--integree">
            <table>
              <thead>
                <tr>
                  <th scope="col">Banque</th>
                  <th scope="col">Numéro</th>
                  <th scope="col">Période</th>
                  <th scope="col"><span class="visuellement-masque">Actions</span></th>
                </tr>
              </thead>
              <tbody>
                @for (c of liste; track c.uuid) {
                  <tr [class.clos]="c.date_fin">
                    <td>
                      {{ c.banque }}
                      @if (c.principal && !c.date_fin) {
                        <span class="puce">Principal</span>
                      }
                    </td>
                    <td class="code">{{ reveles()[c.uuid!] ?? c.numero_masque }}</td>
                    <td>
                      depuis le {{ jour(c.date_debut) }}
                      @if (c.date_fin) {
                        <span class="doux"> · clos le {{ jour(c.date_fin) }}</span>
                      }
                    </td>
                    <td>
                      <div class="actions">
                        @if (!reveles()[c.uuid!]) {
                          <button type="button" class="lien" (click)="reveler(c)">
                            <pg-icone nom="oeil" [taille]="14" />Afficher<span
                              class="visuellement-masque"
                            >
                              le numéro {{ c.numero_masque }}</span
                            >
                          </button>
                        }
                        @if (peutGerer() && !c.date_fin) {
                          @if (!c.principal) {
                            <button type="button" class="lien" (click)="rendrePrincipal(c)">
                              Rendre principal
                            </button>
                          }
                          <button type="button" class="lien" (click)="ouvrirCloture(c)">
                            Clore
                          </button>
                        }
                      </div>
                    </td>
                  </tr>
                  @if (cloture() === c.uuid) {
                    <tr class="ligne-cloture">
                      <td colspan="4">
                        <div class="ligne-cloture__contenu">
                          <label for="cb-fin"
                            >Date de clôture du compte {{ c.numero_masque }}</label
                          >
                          <input
                            id="cb-fin"
                            type="date"
                            [formControl]="dateFin"
                            [max]="aujourdhui"
                          />
                          <button
                            type="button"
                            class="bouton bouton--danger"
                            (click)="clore(c)"
                            [disabled]="action.envoi()"
                          >
                            Clore le compte
                          </button>
                          <button
                            type="button"
                            class="bouton bouton--secondaire"
                            (click)="cloture.set(null)"
                          >
                            Annuler
                          </button>
                        </div>
                      </td>
                    </tr>
                  }
                }
              </tbody>
            </table>
          </div>
          <p class="aide">L'affichage d'un numéro en clair est inscrit au journal d'audit.</p>
        }
      } @else {
        <p role="status">Chargement…</p>
      }

      @if (!ajout()) {
        <ng-container [ngTemplateOutlet]="erreurs" />
      }
      @if (action.annonce(); as m) {
        <p class="message message--succes" role="status">{{ m }}</p>
      }
    </section>

    <ng-template #erreurs>
      @if (action.erreur()) {
        <div class="message message--erreur" role="alert">
          {{ action.erreur() }}
          @for (m of action.champs(); track $index) {
            <div>{{ m }}</div>
          }
        </div>
      }
    </ng-template>
  `,
  styles: `
    .formulaire {
      margin-bottom: 14px;
    }
    .case {
      display: flex;
      align-items: center;
      gap: 8px;
      margin: 0 0 12px;
      font-size: 13.5px;
    }
    .liste--integree {
      margin: 0 0 8px;
    }
    .actions {
      display: flex;
      gap: 12px;
      justify-content: flex-end;

      .lien {
        display: inline-flex;
        align-items: center;
        gap: 4px;
      }
    }
    .clos {
      color: var(--pg-texte-doux);
    }
    .puce {
      margin-left: 6px;
    }
    .ligne-cloture__contenu {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
    }
  `,
})
export class AgentComptes {
  private readonly service = inject(AgentsService);
  private readonly fb = inject(NonNullableFormBuilder);

  readonly agent = input.required<Agent>();
  readonly peutGerer = input(false);

  protected readonly action = new EtatAction();
  protected readonly ajout = signal(false);
  protected readonly cloture = signal<string | null>(null);
  /** Numéros affichés en clair, par compte (jamais conservés ailleurs). */
  protected readonly reveles = signal<Record<string, string>>({});
  protected readonly aujourdhui = aujourdhui();
  protected readonly dateFin = new FormControl(aujourdhui(), { nonNullable: true });

  protected readonly comptes = rxResource({
    params: () => this.agent().uuid!,
    stream: ({ params }) => this.service.comptes(params),
  });
  private readonly referentiels = rxResource({ stream: () => this.service.referentiels$ });
  protected readonly banques = computed(() => this.referentiels.value()?.banques ?? []);

  protected readonly formulaire = this.fb.group({
    banque_code: ['', Validators.required],
    numero: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(40)]],
    principal: [true],
  });

  protected ouvrirAjout(): void {
    this.action.effacer();
    this.formulaire.reset({
      banque_code: this.banques()[0]?.code ?? '',
      numero: '',
      principal: true,
    });
    this.ajout.set(true);
  }

  protected ajouter(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    this.action.executer(
      this.service.ajouterCompte(this.agent().uuid!, this.formulaire.getRawValue()),
      'Compte bancaire ajouté.',
      () => {
        this.ajout.set(false);
        this.comptes.reload();
      },
    );
  }

  protected reveler(c: CompteBancaire): void {
    this.action.executer(
      this.service.revelerCompte(this.agent().uuid!, c.uuid!),
      'Numéro affiché ; l’affichage est journalisé.',
      (numero) => this.reveles.update((r) => ({ ...r, [c.uuid!]: numero })),
    );
  }

  protected rendrePrincipal(c: CompteBancaire): void {
    this.action.executer(
      this.service.modifierCompte(this.agent().uuid!, c.uuid!, { principal: true }),
      `Le compte ${c.numero_masque} est désormais le compte principal.`,
      () => this.comptes.reload(),
    );
  }

  protected ouvrirCloture(c: CompteBancaire): void {
    this.action.effacer();
    this.dateFin.setValue(aujourdhui());
    this.cloture.set(c.uuid!);
  }

  protected clore(c: CompteBancaire): void {
    this.action.executer(
      this.service.modifierCompte(this.agent().uuid!, c.uuid!, { date_fin: this.dateFin.value }),
      `Le compte ${c.numero_masque} est clos.`,
      () => {
        this.cloture.set(null);
        this.comptes.reload();
      },
    );
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }
}
