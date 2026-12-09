import { Component, computed, inject, input, output, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { aujourdhuiKinshasa } from '../../api/dates';
import { probleme, statut } from '../../api/probleme';
import type { Attribution } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { ComptesService } from './comptes.service';

/** Message pour un refus de POST /comptes/{uuid}/attributions. */
export function messageAttribution(erreur: unknown): string {
  const corps = probleme(erreur);
  switch (statut(erreur)) {
    case 403:
      return corps?.detail ?? 'Vous ne pouvez pas attribuer ce rôle sur ce périmètre.';
    case 422:
      return (
        Object.values(corps?.erreurs ?? {})
          .flat()
          .join(' ') || 'Données invalides.'
      );
    default:
      return "Le rôle n'a pas pu être attribué. Réessayez dans un instant.";
  }
}

/** Attribution d'un rôle sur un périmètre, limitée aux structures de son propre périmètre. */
@Component({
  selector: 'pg-attribution-form',
  imports: [ReactiveFormsModule],
  template: `
    <form [formGroup]="formulaire" (ngSubmit)="envoyer()" novalidate class="attribution">
      <div class="grille">
        <div class="champ">
          <label for="role">Rôle</label>
          <select id="role" formControlName="role_code">
            <option value="" disabled>Choisir un rôle</option>
            @for (r of roles.value() ?? []; track r.code) {
              <option [value]="r.code">{{ r.libelle }}</option>
            }
          </select>
        </div>
        <div class="champ">
          <label for="perimetre">Périmètre</label>
          <select id="perimetre" formControlName="perimetre_uuid">
            <option value="" disabled>Choisir une structure</option>
            @for (s of structuresPermises(); track s.uuid) {
              <option [value]="s.uuid">
                {{ s.type === 'BUREAU' ? '  · ' : '' }}{{ s.code }} — {{ s.libelle }}
              </option>
            }
          </select>
        </div>
        <div class="champ">
          <label for="debut">Début</label>
          <input id="debut" type="date" formControlName="date_debut" [min]="aujourdhui" />
        </div>
        <div class="champ">
          <label for="fin">Fin (facultative)</label>
          <input
            id="fin"
            type="date"
            formControlName="date_fin"
            [min]="formulaire.controls.date_debut.value"
          />
        </div>
      </div>
      <label class="case"
        ><input type="checkbox" formControlName="inclut_sous_structures" /> Inclure les
        sous-structures</label
      >
      <div class="champ">
        <label for="motif-attribution">Motif</label>
        <input id="motif-attribution" formControlName="motif" maxlength="500" />
      </div>

      @if (erreur(); as message) {
        <p class="message message--erreur" role="alert">{{ message }}</p>
      }
      <div class="boutons">
        <button type="submit" class="bouton bouton--principal" [disabled]="envoi()">
          Attribuer le rôle
        </button>
        <button type="button" class="bouton bouton--secondaire" (click)="annuler.emit()">
          Annuler
        </button>
      </div>
    </form>
  `,
  styles: `
    .grille {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 0 12px;
    }
    select {
      height: 44px;
      padding: 0 10px;
      border: 1px solid var(--pg-bordure-champ);
      border-radius: var(--pg-rayon);
      background: var(--pg-surface);
    }
    .case {
      display: flex;
      align-items: center;
      gap: 8px;
      min-height: 44px;
      margin-bottom: 8px;
      font-size: 14px;
    }
    .case input {
      width: 18px;
      height: 18px;
    }
    .boutons {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
  `,
})
export class AttributionForm {
  private readonly service = inject(ComptesService);
  private readonly session = inject(SessionService);

  readonly compteUuid = input.required<string>();
  readonly attribue = output<Attribution>();
  readonly annuler = output<void>();

  protected readonly aujourdhui = aujourdhuiKinshasa();
  protected readonly roles = rxResource({ stream: () => this.service.roles() });
  private readonly structures = rxResource({ stream: () => this.service.structures() });

  /** Seules les structures couvertes par son propre périmètre « noyau.role.attribuer » sont proposées. */
  protected readonly structuresPermises = computed(() => {
    const permises = new Set(this.session.perimetres('noyau.role.attribuer'));
    return (this.structures.value() ?? []).filter(
      (s) => s.uuid && permises.has(s.uuid) && s.actif !== false,
    );
  });

  protected readonly formulaire = inject(NonNullableFormBuilder).group({
    role_code: ['', Validators.required],
    perimetre_uuid: ['', Validators.required],
    inclut_sous_structures: [true],
    date_debut: [this.aujourdhui, Validators.required],
    date_fin: [''],
    motif: [''],
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected envoyer(): void {
    if (this.formulaire.invalid || this.envoi()) {
      this.erreur.set('Choisissez un rôle, un périmètre et une date de début.');
      return;
    }
    const { date_fin, motif, ...saisie } = this.formulaire.getRawValue();
    this.envoi.set(true);
    this.erreur.set(null);

    this.service
      .attribuer(this.compteUuid(), {
        ...saisie,
        ...(date_fin ? { date_fin } : {}),
        ...(motif.trim() ? { motif: motif.trim() } : {}),
      })
      .subscribe({
        next: (attribution) => {
          this.envoi.set(false);
          this.attribue.emit(attribution);
        },
        error: (e: unknown) => {
          this.envoi.set(false);
          this.erreur.set(messageAttribution(e));
        },
      });
  }
}
