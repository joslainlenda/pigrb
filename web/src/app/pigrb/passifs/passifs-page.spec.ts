import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { PassifsPage } from './passifs-page';
import { PassifsService } from './passifs.service';
import { listePassifsFictive, synthesePassifsFictive } from './passifs.fictifs';

function rendre(peut = true) {
  const service = {
    lister: vi.fn(() => of(listePassifsFictive(peut))),
    synthese: vi.fn(() => of(synthesePassifsFictive())),
  };
  TestBed.configureTestingModule({
    imports: [PassifsPage],
    providers: [provideRouter([]), { provide: PassifsService, useValue: service }],
  });
  const fixture = TestBed.createComponent(PassifsPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('PassifsPage', () => {
  it('présente la synthèse, la répartition et la liste, sans compter l’inconnu pour zéro', () => {
    const { element } = rendre();
    const synthese = element.querySelector('.synthese-passifs')?.textContent ?? '';
    expect(synthese).toContain('563,5');
    expect(synthese).toContain('Hors 1 passif(s) sans probabilité');
    expect(element.querySelector('.par-nature table')?.textContent).toContain('Contentieux');

    const liste = element.querySelector('.liste table')?.textContent ?? '';
    expect(liste).toContain('PE-2026-0001');
    expect(liste).toContain('317,5');
    expect(liste).toContain('n.c.');
    expect(element.querySelector('a[href="/passifs/nouveau"]')).not.toBeNull();
    expect(element.querySelectorAll('pg-exporter').length).toBe(2);
  });

  it('filtre par statut et par nature', () => {
    const { fixture, element, service } = rendre();
    Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
      .find((b) => b.textContent?.includes('Éteints'))!
      .click();
    fixture.detectChanges();
    expect(service.lister).toHaveBeenLastCalledWith({ nature: '', statut: 'ETEINT', q: '' }, 1);
  });

  it('n’offre pas l’enregistrement sans la permission de gérer', () => {
    const { element } = rendre(false);
    expect(element.querySelector('a[href="/passifs/nouveau"]')).toBeNull();
  });
});
