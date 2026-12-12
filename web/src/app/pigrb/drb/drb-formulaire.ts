import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { Drb } from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DrbService } from './drb.service';

/** Création d'une DRB (exercice, intitulé, synthèse) ou modification de son texte en brouillon. */
@Component({
  selector: 'pg-drb-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './drb-formulaire.html',
  styleUrls: ['../registre/risque-formulaire.scss', './drb.scss'],
})
export class DrbFormulaire {
  private readonly service = inject(DrbService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route, absent en création. */
  readonly uuid = input<string>();

  protected readonly existante = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<Drb | null> => (params ? this.service.lire(params) : of(null)),
  });

  protected readonly formulaire = this.fb.group({
    exercice: [
      new Date().getFullYear() + 1,
      [Validators.required, Validators.min(2000), Validators.max(2100)],
    ],
    intitule: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    synthese: ['', Validators.maxLength(20000)],
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);

  protected readonly titre = computed(() =>
    this.uuid()
      ? `Modifier ${this.existante.value()?.reference ?? 'la DRB'}`
      : 'Nouvelle déclaration',
  );

  constructor() {
    let rempli = false;
    effect(() => {
      const d = this.existante.value();
      if (!d || rempli) {
        return;
      }
      rempli = true;
      this.formulaire.setValue({
        exercice: d.exercice,
        intitule: d.intitule,
        synthese: d.synthese ?? '',
      });
      this.formulaire.controls.exercice.disable();
    });
  }

  protected invalide(champ: 'exercice' | 'intitule'): boolean {
    const c = this.formulaire.controls[champ];
    return c.invalid && (c.touched || c.dirty);
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    const v = this.formulaire.getRawValue();
    const texte = { intitule: v.intitule.trim(), synthese: v.synthese.trim() || null };
    const existante = this.existante.value();
    const requete = existante
      ? this.service.modifier(existante, texte)
      : this.service.creer({ ...texte, exercice: Number(v.exercice) });
    this.envoi.set(true);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    requete.subscribe({
      next: (d) => void this.router.navigate(['/drb', d.uuid]),
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length ? champs.join(' ') : (p?.detail ?? 'La DRB n’a pas pu être enregistrée.'),
        );
      },
    });
  }
}
