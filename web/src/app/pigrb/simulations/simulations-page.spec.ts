import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { SimulationsPage } from './simulations-page';
import { SimulationsService } from './simulations.service';
import { listeSimulationsFictive } from './simulations.fictifs';

function rendre(peut = true) {
  const service = { lister: vi.fn(() => of(listeSimulationsFictive(peut))) };
  TestBed.configureTestingModule({
    imports: [SimulationsPage],
    providers: [provideRouter([]), { provide: SimulationsService, useValue: service }],
  });
  const fixture = TestBed.createComponent(SimulationsPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('SimulationsPage', () => {
  it('liste les simulations et filtre par statut', () => {
    const { fixture, element, service } = rendre();
    expect(element.querySelector('table')?.textContent).toContain('SIM-2026-0001');
    expect(element.querySelector('a[href="/simulations/nouvelle"]')).not.toBeNull();
    expect(element.querySelector('pg-exporter')).not.toBeNull();

    Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
      .find((b) => b.textContent?.includes('Validées'))!
      .click();
    fixture.detectChanges();
    expect(service.lister).toHaveBeenLastCalledWith({ statut: 'VALIDEE', type: '' }, 1);
  });

  it('n’offre pas la création sans la permission d’exécuter', () => {
    const { element } = rendre(false);
    expect(element.querySelector('a[href="/simulations/nouvelle"]')).toBeNull();
  });
});
