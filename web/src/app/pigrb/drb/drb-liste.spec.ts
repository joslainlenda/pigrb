import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { DrbListe } from './drb-liste';
import { DrbService } from './drb.service';
import { listeDrbFictive } from './drb.fictifs';

function rendre(peut = true) {
  const service = { lister: vi.fn(() => of(listeDrbFictive(peut))) };
  TestBed.configureTestingModule({
    imports: [DrbListe],
    providers: [provideRouter([]), { provide: DrbService, useValue: service }],
  });
  const fixture = TestBed.createComponent(DrbListe);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('DrbListe', () => {
  it('liste les déclarations et filtre par statut', () => {
    const { fixture, element, service } = rendre();
    expect(element.querySelector('tbody')?.textContent).toContain('DRB-2027-01');
    expect(element.querySelector('tbody')?.textContent).toContain('Validée');
    expect(element.textContent).toContain('Nouvelle DRB');
    Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
      .find((b) => b.textContent?.includes('Diffusées'))!
      .click();
    fixture.detectChanges();
    expect(service.lister).toHaveBeenLastCalledWith({ statut: 'DIFFUSEE', exercice: '' }, 1);
  });

  it('masque la création sans la permission de préparer', () => {
    const { element } = rendre(false);
    expect(element.textContent).not.toContain('Nouvelle DRB');
  });
});
