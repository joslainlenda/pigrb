import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { JeuxPage } from './jeux-page';
import { DonneesService } from './donnees.service';
import { listeJeuxFictive } from './donnees.fictifs';

function rendre(peutSaisir = true) {
  const service = { jeux: vi.fn(() => of(listeJeuxFictive(peutSaisir))) };
  TestBed.configureTestingModule({
    imports: [JeuxPage],
    providers: [provideRouter([]), { provide: DonneesService, useValue: service }],
  });
  const fixture = TestBed.createComponent(JeuxPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('JeuxPage', () => {
  it('liste les jeux et filtre par statut', () => {
    const { fixture, element, service } = rendre();
    expect(element.querySelector('table')?.textContent).toContain('JD-2026-0001');
    expect(element.querySelector('a[href="/donnees/jeux/nouveau"]')).not.toBeNull();

    Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
      .find((b) => b.textContent?.includes('Validés'))!
      .click();
    fixture.detectChanges();
    expect(service.jeux).toHaveBeenLastCalledWith('VALIDE', 1);
  });

  it('n’offre pas la création sans la permission de saisir', () => {
    const { element } = rendre(false);
    expect(element.querySelector('a[href="/donnees/jeux/nouveau"]')).toBeNull();
  });
});
