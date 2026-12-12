import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable, map } from 'rxjs';
import type { StatutSimulation, TypeSimulation } from '../../api/types-pigrb';
import type { TableauExport } from '../../ui/export/classeur';
import { toutesLesPages } from '../../ui/export/pages';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_STATUT_SIMULATION, LIBELLES_TYPE_SIMULATION } from './libelles';
import { FiltresSimulations, SimulationsService } from './simulations.service';

const ONGLETS: { valeur: StatutSimulation | ''; libelle: string }[] = [
  { valeur: '', libelle: 'Toutes' },
  { valeur: 'BROUILLON', libelle: 'Brouillons' },
  { valeur: 'SOUMISE', libelle: 'Soumises' },
  { valeur: 'VALIDEE', libelle: 'Validées' },
  { valeur: 'REJETEE', libelle: 'Rejetées' },
];

/** Simulations et tests de résistance : liste filtrée (l'API ne renvoie que celles visibles). */
@Component({
  selector: 'pg-simulations-page',
  imports: [DatePipe, FormsModule, RouterLink, Exporter, Icone],
  templateUrl: './simulations-page.html',
  styleUrls: ['../donnees/donnees.scss', './simulations.scss'],
})
export class SimulationsPage {
  private readonly service = inject(SimulationsService);

  protected readonly onglets = ONGLETS;
  protected readonly libellesStatut = LIBELLES_STATUT_SIMULATION;
  protected readonly libellesType = LIBELLES_TYPE_SIMULATION;
  protected readonly types = Object.keys(LIBELLES_TYPE_SIMULATION) as TypeSimulation[];
  protected readonly statut = signal<StatutSimulation | ''>('');
  protected readonly type = signal<TypeSimulation | ''>('');
  protected readonly page = signal(1);

  private readonly criteres = computed<FiltresSimulations>(() => ({
    statut: this.statut(),
    type: this.type(),
  }));

  protected readonly simulations = rxResource({
    params: () => ({ filtres: this.criteres(), page: this.page() }),
    stream: ({ params }) => this.service.lister(params.filtres, params.page),
  });

  protected readonly pages = computed(() => {
    const meta = this.simulations.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  /** Export de toutes les simulations du filtre en cours (résumé, sans les résultats). */
  protected readonly exporterSimulations = (): Observable<TableauExport> => {
    const filtres = this.criteres();
    return toutesLesPages((page) => this.service.lister(filtres, page, 100)).pipe(
      map((liste) => ({
        titre: 'Simulations',
        colonnes: [
          'Référence',
          'Intitulé',
          'Type',
          'Modèle',
          'Début',
          'Fin',
          'Versions',
          'Statut',
          'Auteur',
        ],
        lignes: liste.map((s) => [
          s.reference,
          s.intitule,
          LIBELLES_TYPE_SIMULATION[s.type],
          s.modele.libelle,
          s.annee_debut,
          s.annee_fin,
          s.nombre_versions,
          LIBELLES_STATUT_SIMULATION[s.statut],
          s.auteur,
        ]),
      })),
    );
  };

  protected choisir(statut: StatutSimulation | ''): void {
    this.statut.set(statut);
    this.page.set(1);
  }

  protected filtrerType(type: TypeSimulation | ''): void {
    this.type.set(type);
    this.page.set(1);
  }
}
