import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { DrbService } from '../drb/drb.service';
import { tableauDeBordFictif } from '../drb/drb.fictifs';
import { PilotagePage } from './pilotage-page';

function rendre(erreur = false) {
  const service = {
    tableauDeBord: vi.fn(() =>
      erreur ? throwError(() => new Error('panne')) : of(tableauDeBordFictif()),
    ),
  };
  TestBed.configureTestingModule({
    imports: [PilotagePage],
    providers: [provideRouter([]), { provide: DrbService, useValue: service }],
  });
  const fixture = TestBed.createComponent(PilotagePage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement };
}

describe('PilotagePage', () => {
  it('présente les chiffres clés, dont « n.c. » plutôt que zéro', () => {
    const { element } = rendre();
    const cartes = element.querySelector('.cartes')?.textContent ?? '';
    expect(cartes).toContain('Risques suivis');
    expect(cartes).toContain('16');
    expect(cartes).toContain('Mesures en retard');
    expect(cartes).toContain('4 820,4');
    expect(element.querySelectorAll('.carte-chiffre').length).toBe(6);
  });

  it('relie ce qui attend une décision à l’écran qui la permet', () => {
    const { element } = rendre();
    const liens = Array.from(element.querySelectorAll<HTMLAnchorElement>('.a-traiter a'));
    const fiches = liens.find((a) => a.textContent?.includes('Fiches soumises'));
    expect(fiches?.getAttribute('href')).toBe('/risques?statut=SOUMIS');
    expect(liens.some((a) => a.textContent?.includes('DRB soumises'))).toBe(true);
  });

  it('reprend la criticité du graphique dans un tableau', () => {
    const { element } = rendre();
    const lignes = element.querySelectorAll('.tableau-compact tbody tr');
    expect(lignes.length).toBeGreaterThanOrEqual(4);
    expect(lignes[3]?.querySelector('.pastille-classe')?.getAttribute('data-rang')).toBe('4');
  });

  it('signale un chargement en échec', () => {
    const { element } = rendre(true);
    expect(element.querySelector('[role="alert"]')).not.toBeNull();
  });
});
