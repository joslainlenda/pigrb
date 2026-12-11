import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { StatutJeu } from '../../api/types-pigrb';
import { Observable, map } from 'rxjs';
import type { TableauExport } from '../../ui/export/classeur';
import { toutesLesPages } from '../../ui/export/pages';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DonneesService } from './donnees.service';
import { LIBELLES_STATUT_JEU } from './libelles';

const ONGLETS: { valeur: StatutJeu | ''; libelle: string }[] = [
  { valeur: '', libelle: 'Tous' },
  { valeur: 'BROUILLON', libelle: 'Brouillons' },
  { valeur: 'SOUMIS', libelle: 'Soumis' },
  { valeur: 'VALIDE', libelle: 'Validés' },
  { valeur: 'REJETE', libelle: 'Rejetés' },
];

/** Jeux de données économiques : liste filtrée par statut (l'API ne renvoie que ceux visibles). */
@Component({
  selector: 'pg-jeux-page',
  imports: [DatePipe, RouterLink, Exporter, Icone],
  templateUrl: './jeux-page.html',
  styleUrl: './donnees.scss',
})
export class JeuxPage {
  private readonly service = inject(DonneesService);

  protected readonly onglets = ONGLETS;
  protected readonly libellesStatut = LIBELLES_STATUT_JEU;
  protected readonly statut = signal<StatutJeu | ''>('');
  protected readonly page = signal(1);

  protected readonly jeux = rxResource({
    params: () => ({ statut: this.statut(), page: this.page() }),
    stream: ({ params }) => this.service.jeux(params.statut, params.page),
  });

  protected readonly pages = computed(() => {
    const meta = this.jeux.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  /** Export de tous les jeux du statut choisi (résumé, sans les valeurs). */
  protected readonly exporterJeux = (): Observable<TableauExport> => {
    const statut = this.statut();
    return toutesLesPages((page) => this.service.jeux(statut, page, 100)).pipe(
      map((jeux) => ({
        titre: 'Jeux de données',
        colonnes: [
          'Référence',
          'Libellé',
          'Source',
          'Publication',
          'Mode',
          'Valeurs',
          'Statut',
          'Auteur',
        ],
        lignes: jeux.map((j) => [
          j.reference,
          j.libelle,
          j.source.libelle,
          j.date_publication,
          j.mode === 'IMPORT' ? 'Import' : 'Saisie',
          j.nombre_observations,
          LIBELLES_STATUT_JEU[j.statut],
          j.auteur,
        ]),
      })),
    );
  };

  protected choisir(statut: StatutJeu | ''): void {
    this.statut.set(statut);
    this.page.set(1);
  }
}
