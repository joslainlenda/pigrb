import { Component, computed, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { ListeMesures } from '../../api/types-pigrb';
import { JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { montant, pourcent } from '../evaluation/libelles';
import { LIBELLES_STATUT_MESURE_RISQUE, avancement, taux } from './libelles';

/**
 * Onglet « Mesures » d'une fiche de risque : synthèse (avancement, exécution financière, effet
 * attendu d'après la dernière évaluation validée) et liste des mesures. Toutes les valeurs
 * calculées viennent de l'API ; une valeur non calculable le dit, avec sa raison.
 */
@Component({
  selector: 'pg-mesures-risque',
  imports: [RouterLink, Icone],
  templateUrl: './mesures-risque.html',
  styleUrls: [
    '../registre/risque-page.scss',
    '../evaluation/evaluation-page.scss',
    './mesures.scss',
  ],
})
export class MesuresRisque {
  /** Fiche du risque. */
  readonly fiche = input.required<string>();
  /** Réponse de l'API, chargée par la fiche (le titre de l'onglet en compte les mesures). */
  readonly liste = input<ListeMesures>();
  /** Le compte détient pigrb.mesure.gerer (pour expliquer pourquoi il ne peut pas agir). */
  readonly gestionnaire = input(false);

  protected readonly libellesStatut = LIBELLES_STATUT_MESURE_RISQUE;
  protected readonly montant = montant;
  protected readonly pourcent = pourcent;
  protected readonly taux = taux;
  protected readonly avancement = avancement;

  protected readonly synthese = computed(() => this.liste()?.synthese);

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }
}
