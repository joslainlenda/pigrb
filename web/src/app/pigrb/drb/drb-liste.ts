import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import type { StatutDrb } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { FiltresDrb, DrbService } from './drb.service';
import { LIBELLES_STATUT_DRB } from './libelles';

const ONGLETS: { valeur: StatutDrb | ''; libelle: string }[] = [
  { valeur: '', libelle: 'Toutes' },
  { valeur: 'BROUILLON', libelle: 'Brouillons' },
  { valeur: 'SOUMISE', libelle: 'Soumises' },
  { valeur: 'VALIDEE', libelle: 'Validées' },
  { valeur: 'DIFFUSEE', libelle: 'Diffusées' },
  { valeur: 'REJETEE', libelle: 'Rejetées' },
];

/** Déclarations sur les risques budgétaires : liste par exercice et par statut. */
@Component({
  selector: 'pg-drb-liste',
  imports: [FormsModule, RouterLink, Icone],
  templateUrl: './drb-liste.html',
  styleUrls: ['../donnees/donnees.scss', './drb.scss'],
})
export class DrbListe {
  private readonly service = inject(DrbService);

  protected readonly onglets = ONGLETS;
  protected readonly libellesStatut = LIBELLES_STATUT_DRB;
  protected readonly statut = signal<StatutDrb | ''>('');
  protected readonly exercice = signal('');
  protected readonly page = signal(1);

  private readonly criteres = computed<FiltresDrb>(() => ({
    statut: this.statut(),
    exercice: this.exercice(),
  }));

  protected readonly liste = rxResource({
    params: () => ({ filtres: this.criteres(), page: this.page() }),
    stream: ({ params }) => this.service.lister(params.filtres, params.page),
  });

  protected readonly pages = computed(() => {
    const meta = this.liste.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  protected choisir(statut: StatutDrb | ''): void {
    this.statut.set(statut);
    this.page.set(1);
  }

  protected filtrerExercice(exercice: string): void {
    this.exercice.set(exercice.trim());
    this.page.set(1);
  }

  protected heure(iso: string | null): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }
}
