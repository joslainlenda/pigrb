import { BandeauStatistiques } from '../statistiques/bandeau-statistiques';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { rxResource } from '../../ui/ressource';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { debounceTime, map } from 'rxjs';
import type { DemandeResume, StatutDemande } from '../../api/types';
import { Avatar } from '../../ui/avatar';
import { Icone } from '../../ui/icone';
import { DemandesService, FiltresDemandes } from './demandes.service';
import {
  HEURE_KINSHASA,
  JOURS_ALERTE,
  LIBELLES_STATUT_DEMANDE_INTERNE,
  joursDepuis,
} from './libelles';

/** Demandes d'enregistrement du périmètre : liste filtrable, accès au détail pour les traiter. */
@Component({
  selector: 'pg-demandes-page',
  imports: [ReactiveFormsModule, FormsModule, RouterLink, Icone, Avatar, BandeauStatistiques],
  templateUrl: './demandes-page.html',
  styleUrl: './demandes-page.scss',
})
export class DemandesPage {
  private readonly service = inject(DemandesService);

  protected readonly libelles = LIBELLES_STATUT_DEMANDE_INTERNE;
  protected readonly statuts = Object.keys(LIBELLES_STATUT_DEMANDE_INTERNE) as StatutDemande[];
  protected readonly joursAlerte = JOURS_ALERTE;

  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly q = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );
  protected readonly statutFiltre = signal<StatutDemande | ''>('');
  protected readonly tri = signal<FiltresDemandes['tri']>('-soumise_le');
  protected readonly page = signal(1);
  protected readonly menuFiltres = signal(false);
  protected readonly nombreFiltres = computed(() => (this.statutFiltre() ? 1 : 0));

  protected readonly demandes = rxResource({
    params: () => ({
      q: this.q(),
      statut: this.statutFiltre(),
      tri: this.tri(),
      page: this.page(),
    }),
    stream: ({ params }) => this.service.lister(params),
  });

  protected readonly pages = computed(() => {
    const meta = this.demandes.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  constructor() {
    this.recherche.valueChanges.subscribe(() => this.page.set(1));
  }

  protected filtrerStatut(valeur: string): void {
    this.statutFiltre.set(valeur as StatutDemande | '');
    this.page.set(1);
  }

  protected trier(valeur: string): void {
    this.tri.set(valeur as FiltresDemandes['tri']);
    this.page.set(1);
  }

  protected effacerFiltres(): void {
    this.statutFiltre.set('');
    this.page.set(1);
  }

  protected soumiseLe(d: DemandeResume): string {
    return d.soumise_le ? HEURE_KINSHASA.format(new Date(d.soumise_le)) : '—';
  }

  /** En attente ou en vérification depuis plus de 10 jours. */
  protected enRetard(d: DemandeResume): boolean {
    return (
      (d.statut === 'EN_ATTENTE' || d.statut === 'EN_VERIFICATION') &&
      joursDepuis(d.soumise_le) > JOURS_ALERTE
    );
  }

  protected anciennete(d: DemandeResume): number {
    return joursDepuis(d.soumise_le);
  }
}
