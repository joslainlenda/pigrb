import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import type { Simulation } from '../../api/types-pigrb';
import { SimulationPage } from './simulation-page';
import { SimulationsService } from './simulations.service';
import {
  catalogueSimulationsFictif,
  simulationFictive,
  versionFictive,
} from './simulations.fictifs';

function rendre(simulation: Simulation = simulationFictive()) {
  const service = {
    lire: vi.fn(() => of(simulation)),
    catalogue: vi.fn(() => of(catalogueSimulationsFictif())),
    executer: vi.fn(() => of({ ...simulationFictive(), version: 4 })),
    transition: vi.fn(() => of(simulationFictive('SOUMISE', []))),
    supprimer: vi.fn(() => of(undefined)),
    version: vi.fn(() => of(versionFictive(1))),
  };
  TestBed.configureTestingModule({
    imports: [SimulationPage],
    providers: [provideRouter([]), { provide: SimulationsService, useValue: service }],
  });
  const fixture = TestBed.createComponent(SimulationPage);
  fixture.componentRef.setInput('uuid', 's1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

describe('SimulationPage', () => {
  it('présente les résultats, les ratios et les valeurs non calculables, jamais à zéro', () => {
    const { element } = rendre();
    expect(element.querySelector('h1')?.textContent).toContain('SIM-2026-0001');
    const resultats = element.querySelectorAll('table.resultats')[0];
    expect(resultats.textContent).toMatch(/18\s800/);
    expect(resultats.textContent).toMatch(/[-−]6 %/);
    expect(resultats.querySelectorAll('.non-calculable').length).toBeGreaterThan(0);
    expect(element.querySelectorAll('table.resultats')[1].textContent).toContain('9,4');
    expect(element.querySelectorAll('pg-exporter').length).toBeGreaterThanOrEqual(3);
    expect(element.querySelector('.liens-risques')?.textContent).toContain('RB-2026-0001');
  }, 20000);

  it('exécute sous la version lue et annonce la nouvelle version', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Exécuter')!.click();
    fixture.detectChanges();
    expect(service.executer).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 's1', version: 3 }),
    );
    expect(element.querySelector('.message--succes')?.textContent).toContain('Version 1');
  });

  it('exige un motif pour rejeter', () => {
    const { fixture, element, service } = rendre(
      simulationFictive('SOUMISE', ['valider', 'rejeter']),
    );
    bouton(element, 'Rejeter')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).not.toHaveBeenCalled();
    expect(element.querySelector('.message--erreur')?.textContent).toContain('motif');
  });

  it('invite à exécuter une simulation jamais exécutée', () => {
    const { element } = rendre(simulationFictive('BROUILLON', ['modifier', 'executer'], false));
    expect(element.textContent).toContain('jamais exécutée');
    expect(element.querySelector('table.resultats')).toBeNull();
  });

  it('affiche le refus de l’API (version dépassée)', () => {
    const { fixture, element, service } = rendre();
    service.executer.mockReturnValueOnce(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: {
              status: 412,
              title: 'Version dépassée',
              detail: 'La simulation a été modifiée.',
            },
          }),
      ),
    );
    bouton(element, 'Exécuter')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.message--erreur')?.textContent).toContain('modifiée');
    expect(bouton(element, 'Recharger')).toBeDefined();
  });
});
