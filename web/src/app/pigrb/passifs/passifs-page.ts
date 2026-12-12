import { Component, ElementRef, computed, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable, map } from 'rxjs';
import type { NaturePassif, PassifResume, StatutPassif } from '../../api/types-pigrb';
import type { TableauExport } from '../../ui/export/classeur';
import { toutesLesPages } from '../../ui/export/pages';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_NATURE_PASSIF, LIBELLES_STATUT_PASSIF, nombre } from './libelles';
import { FiltresPassifs, PassifsService } from './passifs.service';

const ONGLETS: { valeur: StatutPassif | ''; libelle: string }[] = [
  { valeur: '', libelle: 'Tous' },
  { valeur: 'ACTIF', libelle: 'Actifs' },
  { valeur: 'APPELE', libelle: 'Appelés' },
  { valeur: 'ETEINT', libelle: 'Éteints' },
];

/**
 * Passifs éventuels : synthèse des passifs non éteints (encours, exposition attendue, échéances
 * proches, répartition par nature) et liste filtrée. L'exposition totale ne somme que les valeurs
 * calculables ; le nombre de passifs sans probabilité est affiché à côté.
 */
@Component({
  selector: 'pg-passifs-page',
  imports: [FormsModule, RouterLink, Exporter, Icone],
  templateUrl: './passifs-page.html',
  styleUrls: ['../donnees/donnees.scss', './passifs.scss'],
})
export class PassifsPage {
  private readonly service = inject(PassifsService);

  protected readonly onglets = ONGLETS;
  protected readonly libellesNature = LIBELLES_NATURE_PASSIF;
  protected readonly libellesStatut = LIBELLES_STATUT_PASSIF;
  protected readonly natures = Object.keys(LIBELLES_NATURE_PASSIF) as NaturePassif[];
  protected readonly nombre = nombre;

  protected readonly statut = signal<StatutPassif | ''>('');
  protected readonly nature = signal<NaturePassif | ''>('');
  protected readonly recherche = signal('');
  protected readonly page = signal(1);

  private readonly criteres = computed<FiltresPassifs>(() => ({
    nature: this.nature(),
    statut: this.statut(),
    q: this.recherche(),
  }));

  protected readonly passifs = rxResource({
    params: () => ({ filtres: this.criteres(), page: this.page() }),
    stream: ({ params }) => this.service.lister(params.filtres, params.page),
  });
  protected readonly synthese = rxResource({
    params: () => this.recherche(),
    stream: ({ params }) => this.service.synthese(params),
  });

  protected readonly refTNatures = viewChild<ElementRef<HTMLTableElement>>('tNatures');

  protected readonly pages = computed(() => {
    const meta = this.passifs.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  /** Export de tous les passifs du filtre en cours. */
  protected readonly exporterPassifs = (): Observable<TableauExport> => {
    const filtres = this.criteres();
    return toutesLesPages((page) => this.service.lister(filtres, page, 100)).pipe(
      map((liste) => ({
        titre: 'Passifs éventuels',
        colonnes: [
          'Référence',
          'Intitulé',
          'Nature',
          'Bénéficiaire',
          'Échéance',
          'Montant maximal (Mds CDF)',
          'Montant appelé (Mds CDF)',
          'Encours (Mds CDF)',
          'Probabilité d’appel (%)',
          'Exposition attendue (Mds CDF)',
          'Statut',
        ],
        lignes: liste.map((p) => [
          p.reference,
          p.intitule,
          LIBELLES_NATURE_PASSIF[p.nature],
          p.beneficiaire,
          p.date_echeance ?? '',
          p.montant_maximal,
          p.montant_appele,
          p.encours,
          p.probabilite_appel ?? '',
          p.exposition.statut === 'CALCULE' ? Number(p.exposition.valeur) : 'non calculable',
          LIBELLES_STATUT_PASSIF[p.statut],
        ]),
      })),
    );
  };

  protected choisir(statut: StatutPassif | ''): void {
    this.statut.set(statut);
    this.page.set(1);
  }

  protected filtrerNature(nature: NaturePassif | ''): void {
    this.nature.set(nature);
    this.page.set(1);
  }

  protected chercher(texte: string): void {
    this.recherche.set(texte);
    this.page.set(1);
  }

  protected date(iso: string | null): string {
    return iso ? iso.split('-').reverse().join('/') : '—';
  }

  protected exposition(p: PassifResume): string {
    return p.exposition.statut === 'CALCULE' ? nombre(p.exposition.valeur) : 'n.c.';
  }
}
