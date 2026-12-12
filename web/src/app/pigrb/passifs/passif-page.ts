import { Component, computed, inject, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type { ActionPassif, Passif } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import {
  LIBELLES_ACTION_PASSIF,
  LIBELLES_HISTORIQUE_PASSIF,
  LIBELLES_NATURE_PASSIF,
  LIBELLES_STATUT_PASSIF,
  nombre,
} from './libelles';
import { PassifsService } from './passifs.service';

type Transition = Exclude<ActionPassif, 'modifier'>;
const TRANSITIONS: Transition[] = ['appeler', 'eteindre', 'reactiver'];

/**
 * Passif éventuel : montants, exposition attendue et part du PIB retenu (ou la raison qui les
 * rend non calculables), historique. Les actions viennent de l'API, seule juge des droits ;
 * chacune exige un commentaire et part sous If-Match.
 */
@Component({
  selector: 'pg-passif-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './passif-page.html',
  styleUrls: ['../registre/risque-page.scss', './passifs.scss'],
})
export class PassifPage {
  private readonly service = inject(PassifsService);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesNature = LIBELLES_NATURE_PASSIF;
  protected readonly libellesStatut = LIBELLES_STATUT_PASSIF;
  protected readonly libellesAction = LIBELLES_ACTION_PASSIF;
  protected readonly nombre = nombre;

  protected readonly passif = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });

  protected readonly transitions = computed(() =>
    TRANSITIONS.filter((a) => this.passif.value()?.actions.includes(a)),
  );
  protected peut(action: ActionPassif): boolean {
    return this.passif.value()?.actions.includes(action) ?? false;
  }

  protected readonly action = signal<Transition | null>(null);
  protected readonly commentaire = new FormControl('', { nonNullable: true });
  protected readonly montant = new FormControl('', { nonNullable: true });
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  protected choisir(action: Transition): void {
    this.action.set(action);
    this.commentaire.reset('');
    this.montant.reset('');
    this.effacer();
  }

  protected confirmer(p: Passif): void {
    const action = this.action();
    if (!action) {
      return;
    }
    const commentaire = this.commentaire.value.trim();
    if (commentaire.length < 5) {
      this.erreur.set('Le commentaire est obligatoire (5 caractères au moins).');
      return;
    }
    if (action === 'appeler' && !this.montant.value.trim()) {
      this.erreur.set('Indiquez le montant appelé cumulé, en milliards de CDF.');
      return;
    }
    this.envoi.set(true);
    this.effacer();
    this.service.transition(p, action, commentaire, this.montant.value.trim()).subscribe({
      next: (nouveau) => {
        this.envoi.set(false);
        this.passif.set(nouveau);
        this.action.set(null);
        this.annonce.set(
          action === 'appeler'
            ? `Appel enregistré : ${nombre(nouveau.montant_appele)} Mds CDF appelés au total.`
            : `Passif ${LIBELLES_STATUT_PASSIF[nouveau.statut].toLowerCase()}.`,
        );
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const pb = probleme(e);
        const champs = Object.values(pb?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (pb?.detail ?? 'L’opération n’a pas pu aboutir. Réessayez dans un instant.'),
        );
      },
    });
  }

  private effacer(): void {
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }

  protected recharger(): void {
    this.action.set(null);
    this.effacer();
    this.passif.reload();
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected date(iso: string | null): string {
    return iso ? iso.split('-').reverse().join('/') : '—';
  }

  protected evenement(action: string): string {
    return LIBELLES_HISTORIQUE_PASSIF[action] ?? action;
  }
}
