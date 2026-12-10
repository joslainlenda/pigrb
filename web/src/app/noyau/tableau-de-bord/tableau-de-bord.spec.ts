import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { Statistiques } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { StatistiquesService } from '../statistiques/statistiques.service';
import { TableauDeBord } from './tableau-de-bord';

const STATS: Statistiques = {
  genere_le: '2026-12-10T10:00:00Z',
  demandes: {
    total: 42,
    par_statut: { EN_ATTENTE: 5, EN_VERIFICATION: 3, A_COMPLETER: 1, ACCEPTEE: 30, REJETEE: 3 },
    en_retard: 2,
    recues: { aujourdhui: 1, hier: 4, sept_jours: 9 },
  },
  agents: {
    total: 482,
    par_statut: { ACTIF: 470, INACTIF: 10, PARTI: 1, RETRAITE: 1, DECEDE: 0 },
    sans_compte: 460,
    acceptes: { total: 30, aujourdhui: 0, hier: 2, sept_jours: 5 },
  },
  journal: {
    total: 1200,
    aujourdhui: 12,
    hier: 30,
    sept_jours: 90,
    trente_jours: 300,
    par_jour: [
      { date: '2026-12-04', nombre: 0 },
      { date: '2026-12-05', nombre: 10 },
      { date: '2026-12-06', nombre: 5 },
      { date: '2026-12-07', nombre: 8 },
      { date: '2026-12-08', nombre: 25 },
      { date: '2026-12-09', nombre: 30 },
      { date: '2026-12-10', nombre: 12 },
    ],
  },
};

function rendre(stats: Statistiques = STATS) {
  TestBed.configureTestingModule({
    imports: [TableauDeBord],
    providers: [
      provideRouter([]),
      { provide: StatistiquesService, useValue: { lire: () => of(stats) } },
      {
        provide: SessionService,
        useValue: { compte: () => ({ agent: { nom_complet: 'FICTIF Admin' } }) },
      },
    ],
  });
  const fixture = TestBed.createComponent(TableauDeBord);
  fixture.detectChanges();
  return fixture.nativeElement as HTMLElement;
}

describe('TableauDeBord', () => {
  it('montre les rubriques reçues en cartes et répartitions, pas les autres', () => {
    const element = rendre();
    const cartes = Array.from(element.querySelectorAll('.carte__titre')).map((t) =>
      t.textContent?.trim(),
    );
    expect(cartes).toEqual(["Demandes d'enregistrement", 'Agents', "Actions aujourd'hui"]);
    expect(element.querySelector('[data-rubrique="agents"] .carte__valeur')?.textContent).toContain(
      '482',
    );
    expect(
      element.querySelector('[data-rubrique="demandes"] .carte__variation')?.textContent,
    ).toContain("+1 aujourd'hui");

    const repartitions = Array.from(element.querySelectorAll('.repartition h2')).map((t) =>
      t.textContent?.trim(),
    );
    expect(repartitions).toEqual(['Demandes par statut', 'Agents par statut']);
    expect(element.querySelector('.repartition')?.textContent).toContain('En vérification');
  });

  it('signale les points d’attention', () => {
    const element = rendre();
    expect(element.querySelector('.attention')?.textContent).toContain(
      '2 demandes sans traitement depuis plus de 10 jours',
    );
  });

  it('trace les 7 jours du journal et les anneaux, avec les données en texte', () => {
    const element = rendre();

    expect(element.querySelectorAll('pg-graphique')).toHaveLength(4);
    expect(element.querySelectorAll('figure table tbody tr')).toHaveLength(7);
    const legende = Array.from(
      element.querySelectorAll('.repartition')[0].querySelectorAll('.legende li'),
    ).map((l) => l.textContent?.replace(/\s+/g, ' ').replace(' :', ' :').trim());
    expect(legende[0]).toBe('En attente : 5, 11.9 %');
    expect(element.querySelector('.couverture__texte')?.textContent).toContain('10');
  });

  it('explique l’absence de rubrique du noyau', () => {
    const element = rendre({ genere_le: '2026-12-10T10:00:00Z' });
    expect(element.textContent).toContain('Aucune rubrique du noyau');
  });
});
