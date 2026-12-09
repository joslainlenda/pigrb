import { Component, computed, inject, input, output, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import type { Agent, Famille } from '../../api/types';
import { Icone } from '../../ui/icone';
import { JOUR_KINSHASA } from '../demandes/libelles';
import { AgentsService } from './agents.service';
import { EtatAction } from './etat-action';

/** Onglet « Famille » (données sensibles) : lecture et remplacement sous verrou de version. */
@Component({
  selector: 'pg-agent-famille',
  imports: [ReactiveFormsModule, Icone],
  template: `
    <section class="bloc">
      <h2>
        <pg-icone nom="utilisateur" />Situation familiale
        @if (peutGerer() && !edition() && lecture.value()) {
          <button type="button" class="lien bloc__modifier" (click)="modifier()">Modifier</button>
        }
      </h2>
      @if (lecture.error()) {
        <p class="message message--erreur" role="alert">
          La situation familiale n'a pas pu être chargée.
        </p>
      } @else if (edition()) {
        <form [formGroup]="formulaire" (ngSubmit)="enregistrer()" novalidate>
          <div class="grille">
            <div class="champ">
              <label for="fa-etat">État civil *</label>
              <select id="fa-etat" formControlName="etat_civil_code">
                @for (e of etatsCivils(); track e.code) {
                  <option [value]="e.code">{{ e.libelle }}</option>
                }
              </select>
            </div>
            @if (formulaire.controls.etat_civil_code.value === 'MARIE') {
              <div class="champ">
                <label for="fa-conjoint">Nom du conjoint *</label>
                <input id="fa-conjoint" formControlName="nom_conjoint" />
              </div>
            }
            <div class="champ">
              <label for="fa-contact">Contact de la famille</label>
              <input
                id="fa-contact"
                type="tel"
                formControlName="contact_famille"
                placeholder="+243 8XX XXX XXX"
              />
            </div>
            <div class="champ">
              <label for="fa-nombre">Nombre d'enfants *</label>
              <input
                id="fa-nombre"
                type="number"
                min="0"
                max="30"
                formControlName="nombre_enfants"
              />
            </div>
          </div>
          <fieldset class="enfants">
            <legend>Enfants listés</legend>
            @for (e of formulaire.controls.enfants.controls; track e; let i = $index) {
              <div class="enfants__ligne" [formGroup]="e">
                <div class="champ">
                  <label [for]="'fa-enfant-' + i">Nom complet *</label>
                  <input [id]="'fa-enfant-' + i" formControlName="nom_complet" />
                </div>
                <div class="champ">
                  <label [for]="'fa-naissance-' + i">Date de naissance</label>
                  <input [id]="'fa-naissance-' + i" type="date" formControlName="date_naissance" />
                </div>
                <button type="button" class="bouton bouton--secondaire" (click)="retirerEnfant(i)">
                  <pg-icone nom="corbeille" /><span class="visuellement-masque"
                    >Retirer l'enfant {{ i + 1 }}</span
                  >
                </button>
              </div>
            }
            <button type="button" class="lien" (click)="ajouterEnfant()">Ajouter un enfant</button>
          </fieldset>
          @if (action.erreur()) {
            <div class="message message--erreur" role="alert">
              {{ action.erreur() }}
              @for (m of action.champs(); track $index) {
                <div>{{ m }}</div>
              }
              @if (action.versionDepassee()) {
                <button type="button" class="lien" (click)="recharger()">Recharger</button>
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
      } @else if (famille(); as f) {
        <dl>
          <dt>État civil</dt>
          <dd>{{ libelleEtat(f.etat_civil_code) }}</dd>
          @if (f.nom_conjoint) {
            <dt>Conjoint</dt>
            <dd>{{ f.nom_conjoint }}</dd>
          }
          <dt>Contact de la famille</dt>
          <dd>{{ f.contact_famille ?? '—' }}</dd>
          <dt>Enfants</dt>
          <dd>{{ f.nombre_enfants }}</dd>
          @for (e of f.enfants ?? []; track $index) {
            <dt class="doux">Enfant {{ $index + 1 }}</dt>
            <dd>{{ e.nom_complet }} · {{ jour(e.date_naissance) }}</dd>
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
    .enfants {
      margin: 0 0 12px;
      padding: 0;
      border: 0;

      legend {
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 600;
      }
      &__ligne {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
        gap: 0 12px;
        align-items: end;
      }
      &__ligne .bouton {
        margin-bottom: 14px;
      }
    }
  `,
})
export class AgentFamille {
  private readonly service = inject(AgentsService);
  private readonly fb = inject(NonNullableFormBuilder);

  readonly agent = input.required<Agent>();
  readonly peutGerer = input(false);
  /** La fiche a changé de version. */
  readonly modifie = output<void>();

  protected readonly action = new EtatAction();
  protected readonly edition = signal(false);

  protected readonly lecture = rxResource({
    params: () => this.agent().uuid!,
    stream: ({ params }) => this.service.famille(params),
  });
  protected readonly famille = computed<Famille | undefined>(() => this.lecture.value()?.valeur);
  private readonly referentiels = rxResource({ stream: () => this.service.referentiels$ });
  protected readonly etatsCivils = computed(() => this.referentiels.value()?.etats_civils ?? []);

  protected readonly formulaire = this.fb.group({
    etat_civil_code: ['CELIBATAIRE', Validators.required],
    nom_conjoint: [''],
    contact_famille: [''],
    nombre_enfants: [0, [Validators.required, Validators.min(0), Validators.max(30)]],
    enfants: this.fb.array([this.enfant()]),
  });

  private enfant(nom = '', naissance = '') {
    return this.fb.group({ nom_complet: [nom, Validators.required], date_naissance: [naissance] });
  }

  protected modifier(): void {
    const f = this.famille();
    this.action.effacer();
    this.formulaire.controls.enfants.clear();
    (f?.enfants ?? []).forEach((e) =>
      this.formulaire.controls.enfants.push(this.enfant(e.nom_complet, e.date_naissance ?? '')),
    );
    this.formulaire.patchValue({
      etat_civil_code: f?.etat_civil_code ?? 'CELIBATAIRE',
      nom_conjoint: f?.nom_conjoint ?? '',
      contact_famille: f?.contact_famille ?? '',
      nombre_enfants: f?.nombre_enfants ?? 0,
    });
    this.edition.set(true);
  }

  protected ajouterEnfant(): void {
    this.formulaire.controls.enfants.push(this.enfant());
    const nombre = this.formulaire.controls.nombre_enfants;
    if (nombre.value < this.formulaire.controls.enfants.length) {
      nombre.setValue(this.formulaire.controls.enfants.length);
    }
  }

  protected retirerEnfant(i: number): void {
    this.formulaire.controls.enfants.removeAt(i);
  }

  protected enregistrer(): void {
    const lu = this.lecture.value();
    if (!lu || this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    const v = this.formulaire.getRawValue();
    const famille: Famille = {
      etat_civil_code: v.etat_civil_code as Famille['etat_civil_code'],
      nom_conjoint: v.etat_civil_code === 'MARIE' ? v.nom_conjoint.trim() : null,
      contact_famille: v.contact_famille.trim() || undefined,
      nombre_enfants: Number(v.nombre_enfants),
      enfants: v.enfants.map((e) => ({
        nom_complet: e.nom_complet.trim(),
        date_naissance: e.date_naissance || null,
      })),
    };
    this.action.executer(
      this.service.remplacerFamille(this.agent().uuid!, lu.version, famille),
      'Situation familiale enregistrée.',
      (nouvelle) => {
        this.lecture.set(nouvelle);
        this.edition.set(false);
        this.modifie.emit();
      },
    );
  }

  protected recharger(): void {
    this.action.effacer();
    this.edition.set(false);
    this.lecture.reload();
  }

  protected libelleEtat(code: string | undefined): string {
    return this.etatsCivils().find((e) => e.code === code)?.libelle ?? code ?? '—';
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : 'date inconnue';
  }
}
