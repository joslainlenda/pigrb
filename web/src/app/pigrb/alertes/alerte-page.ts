import { Component, inject, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type { ActionAlerte, Alerte } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { AlerteService } from './alerte.service';
import {
  AIDES_ACTION_ALERTE,
  LIBELLES_ACTION_ALERTE,
  LIBELLES_NIVEAU_ALERTE,
  LIBELLES_STATUT_ALERTE,
  commentaireExige,
  valeurAlerte,
} from './libelles';

const LIBELLES_HISTORIQUE: Record<string, string> = {
  detecter: 'Alerte relevée par le contrôle',
  lever: 'Alerte levée : la situation a disparu',
  prendre_en_charge: 'Prise en charge',
  resoudre: 'Résolue',
  ignorer: 'Ignorée',
  rouvrir: 'Rouverte',
};

/**
 * Alerte : situation relevée, traitement (actions renvoyées par l'API, seule juge des droits)
 * et historique. Chaque action part sous If-Match.
 */
@Component({
  selector: 'pg-alerte-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './alerte-page.html',
  styleUrls: ['../registre/risque-page.scss', './alertes.scss'],
})
export class AlertePage {
  private readonly service = inject(AlerteService);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_ALERTE;
  protected readonly libellesNiveau = LIBELLES_NIVEAU_ALERTE;
  protected readonly libellesAction = LIBELLES_ACTION_ALERTE;
  protected readonly aides = AIDES_ACTION_ALERTE;
  protected readonly exige = commentaireExige;
  protected readonly valeur = valeurAlerte;

  protected readonly alerte = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });

  protected readonly action = signal<ActionAlerte | null>(null);
  protected readonly commentaire = new FormControl('', { nonNullable: true });
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  protected choisir(action: ActionAlerte): void {
    this.action.set(action);
    this.commentaire.reset('');
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }

  protected annuler(): void {
    this.action.set(null);
    this.erreur.set(null);
  }

  protected confirmer(a: Alerte): void {
    const action = this.action();
    const commentaire = this.commentaire.value.trim();
    if (!action) {
      return;
    }
    if (commentaireExige(action) && commentaire.length < 5) {
      this.erreur.set('Le commentaire est obligatoire (5 caractères au moins).');
      return;
    }
    this.envoi.set(true);
    this.erreur.set(null);
    this.service.transition(a, action, commentaire).subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.alerte.set(nouvelle);
        this.action.set(null);
        this.annonce.set(`Alerte ${LIBELLES_STATUT_ALERTE[nouvelle.statut].toLowerCase()}.`);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'L’action n’a pas pu aboutir. Réessayez dans un instant.'),
        );
      },
    });
  }

  protected recharger(): void {
    this.action.set(null);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.alerte.reload();
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected evenement(action: string): string {
    return LIBELLES_HISTORIQUE[action] ?? action;
  }
}
