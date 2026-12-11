import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { Statistiques } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { AuditService } from '../audit/audit.service';
import { DemandesService } from '../demandes/demandes.service';
import { StatistiquesService } from '../statistiques/statistiques.service';
import { StructuresService } from '../structures/structures.service';
import { TableauDeBord } from './tableau-de-bord';

/** Série fictive de 30 jours, du 11/11 au 10/12/2026. */
const serie = (f: (i: number) => number) =>
  Array.from({ length: 30 }, (_, i) => ({
    date: new Date(Date.UTC(2026, 10, 11 + i)).toISOString().slice(0, 10),
    nombre: f(i),
  }));

const STATS: Statistiques = {
  genere_le: '2026-12-10T10:00:00Z',
  demandes: {
    total: 42,
    par_statut: { EN_ATTENTE: 5, EN_VERIFICATION: 3, A_COMPLETER: 1, ACCEPTEE: 30, REJETEE: 3 },
    en_retard: 2,
    recues: { aujourdhui: 1, hier: 4, sept_jours: 9 },
    par_jour: serie((i) => i % 3),
  },
  agents: {
    total: 482,
    par_statut: { ACTIF: 470, INACTIF: 10, PARTI: 1, RETRAITE: 1, DECEDE: 0 },
    sans_compte: 460,
    acceptes: { total: 30, aujourdhui: 0, hier: 2, sept_jours: 5 },
    par_division: [
      { code: 'DIV-RB', libelle: 'Risques Budgétaires', actifs: 80, avec_compte: 6 },
      { code: 'DIV-SR', libelle: 'Sources des Recettes', actifs: 90, avec_compte: 4 },
    ],
  },
  journal: {
    total: 1200,
    aujourdhui: 12,
    hier: 30,
    sept_jours: 90,
    trente_jours: 300,
    par_jour: serie((i) => (i === 29 ? 12 : 10)),
  },
};

function rendre(stats: Statistiques = STATS, permissions = ['noyau.demande.consulter']) {
  const statistiques = { lire: vi.fn(() => of(stats)) };
  TestBed.configureTestingModule({
    imports: [TableauDeBord],
    providers: [
      provideRouter([]),
      { provide: StatistiquesService, useValue: statistiques },
      {
        provide: StructuresService,
        useValue: {
          arbre: () =>
            of({
              uuid: 'deamb',
              code: 'DEAMB',
              libelle: 'Direction',
              enfants: [{ uuid: 'div-rb', code: 'DIV-RB', libelle: 'Risques', enfants: [] }],
            }),
        },
      },
      {
        provide: DemandesService,
        useValue: {
          lister: () =>
            of({
              donnees: [
                {
                  uuid: 'd1',
                  numero_suivi: 'DE-2026-AAAA-BBBB',
                  statut: 'EN_ATTENTE',
                  nom_complet: 'FICTIVE Exemple',
                  bureau: { code: 'BUR-RB-MACRO' },
                  soumise_le: '2026-12-10T08:00:00Z',
                },
              ],
              meta: {},
            }),
        },
      },
      { provide: AuditService, useValue: { evenements: () => of({ donnees: [], meta: {} }) } },
      {
        provide: SessionService,
        useValue: {
          compte: () => ({ agent: { nom_complet: 'FICTIF Admin' } }),
          possede: (p: string) => permissions.includes(p),
        },
      },
    ],
  });
  const fixture = TestBed.createComponent(TableauDeBord);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, statistiques };
}

const textes = (element: HTMLElement, selecteur: string) =>
  Array.from(element.querySelectorAll(selecteur)).map((e) =>
    e.textContent?.replace(/\s+/g, ' ').trim(),
  );

describe('TableauDeBord', () => {
  it('montre les indicateurs des rubriques reçues, avec leur part', () => {
    const { element } = rendre();

    expect(textes(element, '.indicateur__titre')).toEqual([
      "Demandes d'enregistrement",
      'Agents',
      "Actions aujourd'hui",
    ]);
    // 33 demandes traitées (30 acceptées + 3 rejetées) sur 42.
    expect(
      element.querySelector('[data-rubrique="demandes"] .indicateur__pied')?.textContent,
    ).toContain('78,6 %');
    expect(
      element
        .querySelector('[data-rubrique="demandes"] [role="progressbar"]')
        ?.getAttribute('aria-valuenow'),
    ).toBe('78.6');
    expect(element.querySelector('.attention')?.textContent).toContain(
      '2 demandes sans traitement depuis plus de 10 jours',
    );
  });

  it('affiche les taux, les répartitions et la légende lisible par les lecteurs d’écran', () => {
    const { element } = rendre();

    expect(textes(element, '.taux__titre')).toEqual([
      'Demandes en retard',
      'Agents actifs avec un compte',
    ]);
    expect(element.querySelector('[data-taux="couverture"] .taux__valeur')?.textContent).toContain(
      '10',
    );
    expect(textes(element, '.legende li')[0]).toBe('En attente : 5, 11,9 %');
    expect(textes(element, '.repartition h2')).toEqual([
      'Demandes par statut',
      'Agents par statut',
    ]);
    // Chaque répartition s'exporte (données et image du graphique).
    expect(element.querySelectorAll('.repartition pg-exporter').length).toBe(2);
  });

  it('trace les évolutions sur 7 ou 30 jours, avec les données en tableau', () => {
    const { fixture, element } = rendre();
    const lignes = () => element.querySelectorAll('figure table tbody tr').length;

    // 7 jours pour les demandes, 7 pour le journal, 2 divisions.
    expect(lignes()).toBe(16);
    Array.from(element.querySelectorAll<HTMLButtonElement>('.segments button'))[1].click();
    fixture.detectChanges();
    expect(lignes()).toBe(62);
  });

  it('filtre par division et liste les dernières demandes', () => {
    const { fixture, element, statistiques } = rendre();
    const select = element.querySelector<HTMLSelectElement>('.champ-filtre select')!;
    select.value = select.options[1].value;
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();

    expect(statistiques.lire).toHaveBeenLastCalledWith('div-rb');
    expect(element.querySelector('.tableau-mini')?.textContent).toContain('DE-2026-AAAA-BBBB');
    expect(element.textContent).toContain('Le journal des actions reste global');
  });

  it('explique l’absence de rubrique du noyau', () => {
    const { element } = rendre({ genere_le: '2026-12-10T10:00:00Z' }, []);
    expect(element.textContent).toContain('Aucune rubrique du noyau');
  });
});
