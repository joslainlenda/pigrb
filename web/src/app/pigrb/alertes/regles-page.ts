import { Component, computed, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type { NiveauAlerte, RegleAlerte, RegleAlerteModification } from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { EvaluationService } from '../evaluation/evaluation.service';
import { AlerteService } from './alerte.service';
import { LIBELLES_NIVEAU_ALERTE, NIVEAUX_ALERTE, parametreRegle } from './libelles';

/**
 * Règles d'alerte : valeurs provisoires, lisibles de tous, réglables par qui détient
 * `pigrb.alerte.parametrer` (l'API renvoie `modifiable`). Une règle à la fois, sous If-Match.
 */
@Component({
  selector: 'pg-regles-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './regles-page.html',
  styleUrl: './alertes.scss',
})
export class ReglesPage {
  private readonly service = inject(AlerteService);
  private readonly evaluations = inject(EvaluationService);
  private readonly fb = inject(NonNullableFormBuilder);

  protected readonly libellesNiveau = LIBELLES_NIVEAU_ALERTE;
  protected readonly niveaux = NIVEAUX_ALERTE;

  protected readonly regles = rxResource({ stream: () => this.service.regles() });
  private readonly methodes = rxResource({ stream: () => this.evaluations.methodes() });

  /** Classes de la méthode en vigueur : seules valeurs admises pour une règle de classe. */
  protected readonly classes = computed(
    () => this.methodes.value()?.find((m) => m.en_vigueur)?.regles.classes ?? [],
  );
  private readonly libellesClasses = computed(() =>
    Object.fromEntries(this.classes().map((c) => [c.code, c.libelle])),
  );

  protected readonly enEdition = signal<string | null>(null);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  protected readonly formulaire = this.fb.group({
    libelle: [''],
    niveau: this.fb.control<NiveauAlerte>('ATTENTION'),
    actif: [true],
    classe_code: [''],
    seuil: this.fb.control<number | null>(null),
    delai_jours: this.fb.control<number | null>(null),
  });

  protected parametre(r: RegleAlerte): string {
    return parametreRegle(r, this.libellesClasses());
  }

  protected modifier(r: RegleAlerte): void {
    this.formulaire.reset({
      libelle: r.libelle,
      niveau: r.niveau,
      actif: r.actif,
      classe_code: r.classe_code ?? '',
      seuil: r.seuil,
      delai_jours: r.delai_jours,
    });
    this.enEdition.set(r.uuid);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }

  protected annuler(): void {
    this.enEdition.set(null);
    this.erreur.set(null);
  }

  /** N'envoie que ce qui a changé ; le paramètre seulement s'il appartient au type. */
  protected enregistrer(r: RegleAlerte): void {
    const v = this.formulaire.getRawValue();
    const modification: RegleAlerteModification = {};
    if (v.libelle.trim() !== r.libelle) {
      modification.libelle = v.libelle.trim();
    }
    if (v.niveau !== r.niveau) {
      modification.niveau = v.niveau;
    }
    if (v.actif !== r.actif) {
      modification.actif = v.actif;
    }
    if (r.parametre === 'classe_code' && v.classe_code !== (r.classe_code ?? '')) {
      modification.classe_code = v.classe_code;
    }
    if (r.parametre === 'seuil' && v.seuil !== r.seuil && v.seuil !== null) {
      modification.seuil = v.seuil;
    }
    if (
      r.parametre === 'delai_jours' &&
      v.delai_jours !== r.delai_jours &&
      v.delai_jours !== null
    ) {
      modification.delai_jours = v.delai_jours;
    }
    if (!Object.keys(modification).length) {
      this.erreur.set('Aucune valeur n’a été modifiée.');
      return;
    }
    this.envoi.set(true);
    this.erreur.set(null);
    this.service.modifierRegle(r, modification).subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.regles.update((liste) => liste?.map((x) => (x.uuid === nouvelle.uuid ? nouvelle : x)));
        this.enEdition.set(null);
        this.annonce.set(
          `Règle « ${nouvelle.libelle} » enregistrée ; elle s'applique dès le prochain contrôle.`,
        );
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'La règle n’a pas pu être enregistrée. Réessayez dans un instant.'),
        );
      },
    });
  }

  protected recharger(): void {
    this.enEdition.set(null);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.regles.reload();
  }
}
