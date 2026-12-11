import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { probleme } from '../../api/probleme';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DonneesService } from './donnees.service';

/**
 * Nouveau jeu de données : source et identification. Les valeurs se saisissent ou s'importent
 * ensuite sur la page du jeu, qui reste un brouillon tant qu'il n'est pas soumis.
 */
@Component({
  selector: 'pg-jeu-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './jeu-formulaire.html',
  styleUrls: ['../registre/risque-formulaire.scss', './donnees.scss'],
})
export class JeuFormulaire {
  private readonly service = inject(DonneesService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });

  protected readonly formulaire = this.fb.group({
    source_code: ['', Validators.required],
    libelle: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(255)]],
    date_publication: [''],
    description: ['', Validators.maxLength(5000)],
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected invalide(champ: 'source_code' | 'libelle'): boolean {
    const c = this.formulaire.controls[champ];
    return c.invalid && (c.touched || c.dirty);
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    const v = this.formulaire.getRawValue();
    this.envoi.set(true);
    this.erreur.set(null);
    this.service
      .creerJeu({
        source_code: v.source_code,
        libelle: v.libelle.trim(),
        date_publication: v.date_publication || null,
        description: v.description.trim() || null,
      })
      .subscribe({
        next: (jeu) => void this.router.navigate(['/donnees/jeux', jeu.uuid]),
        error: (e: unknown) => {
          this.envoi.set(false);
          const p = probleme(e);
          const champs = Object.values(p?.erreurs ?? {}).flat();
          this.erreur.set(
            champs.length ? champs.join(' ') : (p?.detail ?? 'Le jeu n’a pas pu être créé.'),
          );
        },
      });
  }
}
