import { Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { SessionService } from '../../auth/session.service';
import { Chiffres } from '../../ui/chiffres';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { chiffresRubrique } from '../statistiques/rubriques';
import { StatistiquesService } from '../statistiques/statistiques.service';

const JOUR_COURT = new Intl.DateTimeFormat('fr-FR', {
  weekday: 'short',
  day: 'numeric',
  timeZone: 'UTC',
});
const JOUR_LONG = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });

/**
 * Tableau de bord : nombre de données enregistrées par rubrique (demandes, agents, comptes,
 * journal), selon les permissions du compte et dans son périmètre.
 */
@Component({
  selector: 'pg-tableau-de-bord',
  imports: [RouterLink, Chiffres, Icone],
  templateUrl: './tableau-de-bord.html',
  styleUrl: './tableau-de-bord.scss',
})
export class TableauDeBord {
  private readonly service = inject(StatistiquesService);
  private readonly session = inject(SessionService);

  protected readonly stats = rxResource({ stream: () => this.service.lire() });
  protected readonly nom = computed(() => this.session.compte()?.agent?.nom_complet ?? '');

  protected readonly demandes = computed(() => chiffresRubrique(this.stats.value(), 'demandes'));
  protected readonly agents = computed(() => chiffresRubrique(this.stats.value(), 'agents'));
  protected readonly comptes = computed(() => chiffresRubrique(this.stats.value(), 'comptes'));
  protected readonly journal = computed(() => chiffresRubrique(this.stats.value(), 'journal'));

  /** Histogramme des 7 derniers jours : hauteur relative au plus grand jour. */
  protected readonly barres = computed(() => {
    const serie = this.stats.value()?.journal?.par_jour ?? [];
    const max = Math.max(1, ...serie.map((p) => p.nombre));
    return serie.map((p) => {
      const date = new Date(p.date + 'T12:00:00Z');
      return {
        date: p.date,
        court: JOUR_COURT.format(date),
        long: JOUR_LONG.format(date),
        nombre: p.nombre,
        hauteur: p.nombre ? Math.max(4, Math.round((p.nombre / max) * 85)) : 0,
      };
    });
  });

  protected readonly vide = computed(
    () =>
      this.stats.hasValue() &&
      !this.demandes() &&
      !this.agents() &&
      !this.comptes() &&
      !this.journal(),
  );
}
