import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme } from '../../api/probleme';
import type { CritereDrb } from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { EvaluationService } from '../evaluation/evaluation.service';
import { DrbService } from './drb.service';

interface Edition {
  actif: boolean;
  classe_code: string;
  seuil: string;
}

/**
 * Critères de sélection des risques pour la DRB. Lecture pour tous ; réglage en ligne par qui
 * détient pigrb.methode.gerer. Un critère de seuil ne s'active pas sans sa valeur.
 */
@Component({
  selector: 'pg-drb-criteres',
  imports: [FormsModule, RouterLink, Icone],
  templateUrl: './drb-criteres.html',
  styleUrls: ['../donnees/donnees.scss', './drb.scss'],
})
export class DrbCriteres {
  private readonly service = inject(DrbService);
  private readonly evaluation = inject(EvaluationService);

  protected readonly criteres = rxResource({ stream: () => this.service.criteres() });
  private readonly methodes = rxResource({ stream: () => this.evaluation.methodes() });
  /** Classes de la méthode en vigueur, pour le critère de classe minimale. */
  protected readonly classes = computed(
    () => this.methodes.value()?.find((m) => m.en_vigueur)?.regles.classes ?? [],
  );

  protected readonly edition = signal<Record<string, Edition>>({});
  protected readonly envoi = signal<string | null>(null);
  protected readonly erreurs = signal<Record<string, string>>({});
  protected readonly annonce = signal<string | null>(null);

  protected valeur(c: CritereDrb): Edition {
    return (
      this.edition()[c.code] ?? {
        actif: c.actif,
        classe_code: c.classe_code ?? '',
        seuil: c.seuil === null ? '' : String(c.seuil).replace('.', ','),
      }
    );
  }

  protected changer(c: CritereDrb, champ: keyof Edition, valeur: string | boolean): void {
    this.edition.update((e) => ({ ...e, [c.code]: { ...this.valeur(c), [champ]: valeur } }));
  }

  protected modifie(c: CritereDrb): boolean {
    const e = this.edition()[c.code];
    if (!e) {
      return false;
    }
    const seuil = c.seuil === null ? '' : String(c.seuil).replace('.', ',');
    return e.actif !== c.actif || e.classe_code !== (c.classe_code ?? '') || e.seuil !== seuil;
  }

  protected enregistrer(c: CritereDrb): void {
    const e = this.valeur(c);
    const modification: Record<string, unknown> = { actif: e.actif };
    if (c.parametre === 'classe_code') {
      modification['classe_code'] = e.classe_code;
    }
    if (c.parametre === 'seuil') {
      modification['seuil'] = e.seuil.trim() || null;
    }
    this.envoi.set(c.code);
    this.erreurs.update((x) => ({ ...x, [c.code]: '' }));
    this.annonce.set(null);
    this.service.reglerCritere(c, modification).subscribe({
      next: (nouveau) => {
        this.envoi.set(null);
        this.criteres.update((liste) =>
          liste
            ? {
                ...liste,
                criteres: liste.criteres.map((x) => (x.code === nouveau.code ? nouveau : x)),
              }
            : liste,
        );
        this.edition.update((x) => {
          const copie = { ...x };
          delete copie[c.code];
          return copie;
        });
        this.annonce.set(`Critère « ${nouveau.libelle} » enregistré.`);
      },
      error: (err: unknown) => {
        this.envoi.set(null);
        const p = probleme(err);
        const message =
          Object.values(p?.erreurs ?? {})
            .flat()
            .join(' ') ||
          p?.detail ||
          'Le critère n’a pas pu être enregistré.';
        this.erreurs.update((x) => ({ ...x, [c.code]: message }));
      },
    });
  }
}
