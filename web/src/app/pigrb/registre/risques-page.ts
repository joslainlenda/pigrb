import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable, debounceTime, map } from 'rxjs';
import type { FicheRisqueResume, StatutCircuit } from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import type { TableauExport } from '../../ui/export/classeur';
import { toutesLesPages } from '../../ui/export/pages';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_CIRCUIT, LIBELLES_HORIZON, LIBELLES_RISQUE } from './libelles';
import { FiltresFiches, RegistreService } from './registre.service';

/** Registre des risques budgétaires : fiches de toute la DEAMB, filtrables, accès à la fiche. */
@Component({
  selector: 'pg-risques-page',
  imports: [ReactiveFormsModule, FormsModule, RouterLink, Exporter, Icone],
  templateUrl: './risques-page.html',
  styleUrl: './risques-page.scss',
})
export class RisquesPage {
  private readonly service = inject(RegistreService);
  private readonly session = inject(SessionService);

  protected readonly libellesCircuit = LIBELLES_CIRCUIT;
  protected readonly libellesHorizon = LIBELLES_HORIZON;
  protected readonly statuts = Object.keys(LIBELLES_CIRCUIT) as StatutCircuit[];
  protected readonly peutSaisir = computed(() => this.session.possede('pigrb.risque.saisir'));

  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly q = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );
  protected readonly famille = signal('');
  protected readonly categorie = signal('');
  protected readonly statutCircuit = signal<StatutCircuit | ''>('');

  /** Paramètre d'URL « statut » (liens du tableau de bord des risques) : filtre de départ. */
  readonly statut = input<string>();
  private readonly statutDepart = effect(() => {
    const statut = this.statut();
    if (statut && statut in LIBELLES_CIRCUIT) {
      untracked(() => {
        this.statutCircuit.set(statut as StatutCircuit);
        this.page.set(1);
      });
    }
  });
  protected readonly horizon = signal<FiltresFiches['horizon']>('');
  protected readonly mesFiches = signal(false);
  protected readonly tri = signal<FiltresFiches['tri']>('-reference');
  protected readonly page = signal(1);
  protected readonly menuFiltres = signal(false);

  protected readonly nombreFiltres = computed(
    () =>
      [this.famille(), this.categorie(), this.statutCircuit(), this.horizon()].filter(Boolean)
        .length + (this.mesFiches() ? 1 : 0),
  );

  protected readonly nomenclature = rxResource({ stream: () => this.service.nomenclature() });
  protected readonly categories = computed(
    () =>
      this.nomenclature.value()?.familles.find((f) => f.code === this.famille())?.categories ?? [],
  );

  private readonly criteres = computed<FiltresFiches>(() => ({
    q: this.q(),
    famille: this.famille(),
    categorie: this.categorie(),
    statut_circuit: this.statutCircuit(),
    horizon: this.horizon(),
    mes_fiches: this.mesFiches(),
    tri: this.tri(),
    page: this.page(),
  }));

  protected readonly fiches = rxResource({
    params: () => this.criteres(),
    stream: ({ params }) => this.service.lister(params),
  });

  /** Export de toute la liste filtrée (toutes les pages), dans l'ordre de tri affiché. */
  protected readonly exporterFiches = (): Observable<TableauExport> => {
    const filtres = this.criteres();
    return toutesLesPages((page) => this.service.lister({ ...filtres, page }, 100)).pipe(
      map((fiches) => ({
        titre: 'Registre des risques',
        colonnes: [
          'Référence',
          'Intitulé',
          'Famille',
          'Catégorie',
          'Structure',
          'Horizon',
          "Date d'identification",
          'Statut du risque',
          'Circuit',
          'Auteur',
        ],
        lignes: fiches.map((f) => [
          f.reference,
          f.intitule,
          `${f.famille.code} · ${f.famille.libelle}`,
          f.categorie.libelle,
          f.structure.libelle,
          LIBELLES_HORIZON[f.horizon_temporel] ?? String(f.horizon_temporel),
          f.date_identification,
          LIBELLES_RISQUE[f.statut_risque],
          LIBELLES_CIRCUIT[f.statut_circuit],
          f.auteur,
        ]),
      })),
    );
  };

  protected readonly pages = computed(() => {
    const meta = this.fiches.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  constructor() {
    this.recherche.valueChanges.subscribe(() => this.page.set(1));
  }

  protected filtrer(
    cle: 'famille' | 'categorie' | 'statutCircuit' | 'horizon',
    valeur: string,
  ): void {
    if (cle === 'famille') {
      this.famille.set(valeur);
      this.categorie.set('');
    } else if (cle === 'categorie') {
      this.categorie.set(valeur);
    } else if (cle === 'statutCircuit') {
      this.statutCircuit.set(valeur as StatutCircuit | '');
    } else {
      this.horizon.set(valeur as FiltresFiches['horizon']);
    }
    this.page.set(1);
  }

  protected basculerMesFiches(valeur: boolean): void {
    this.mesFiches.set(valeur);
    this.page.set(1);
  }

  protected trier(valeur: string): void {
    this.tri.set(valeur as FiltresFiches['tri']);
    this.page.set(1);
  }

  protected effacerFiltres(): void {
    this.famille.set('');
    this.categorie.set('');
    this.statutCircuit.set('');
    this.horizon.set('');
    this.mesFiches.set(false);
    this.page.set(1);
  }

  protected jour(f: FicheRisqueResume): string {
    return JOUR_KINSHASA.format(new Date(f.date_identification + 'T12:00:00Z'));
  }
}
