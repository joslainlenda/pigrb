import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { EvaluationService } from '../evaluation/evaluation.service';
import { carteFictive } from '../evaluation/evaluation.fictifs';
import { NOMENCLATURE } from '../registre/registre.fictifs';
import { RegistreService } from '../registre/registre.service';
import { CartographiePage } from './cartographie-page';

function rendre() {
  const service = { cartographie: vi.fn(() => of(carteFictive())) };
  const registre = {
    nomenclature: vi.fn(() => of(NOMENCLATURE)),
    structures: vi.fn(() =>
      of({ uuid: 'deamb', code: 'DEAMB', libelle: 'Direction', enfants: [] }),
    ),
  };
  TestBed.configureTestingModule({
    imports: [CartographiePage],
    providers: [
      provideRouter([]),
      { provide: EvaluationService, useValue: service },
      { provide: RegistreService, useValue: registre },
    ],
  });
  const fixture = TestBed.createComponent(CartographiePage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function lignes(element: HTMLElement): string[] {
  return Array.from(element.querySelectorAll('.classement tbody tr')).map(
    (tr) => tr.textContent ?? '',
  );
}

describe('CartographiePage', () => {
  it('affiche la méthode provisoire, les indicateurs et la matrice 5 × 5', () => {
    const { element } = rendre();

    expect(element.querySelector('.methode--provisoire')?.textContent).toContain(
      'à valider par la DEAMB',
    );
    expect(
      element.querySelector('[data-indicateur="evalues"] .indicateur__valeur')?.textContent,
    ).toBe('2');
    expect(element.querySelectorAll('.matrice__case')).toHaveLength(25);
    const critique = element.querySelector<HTMLButtonElement>(
      'button[aria-label^="Probabilité 5 (Très forte), impact 4"]',
    )!;
    expect(critique.textContent).toContain('1');
    expect(critique.getAttribute('aria-label')).toContain('classe Critique, 1 risque');
    expect(lignes(element)).toHaveLength(2);
    expect(element.textContent).toContain('RB-2026-0003');
  });

  it('filtre le classement par case, en gardant le rang complet', () => {
    const { fixture, element } = rendre();
    element
      .querySelector<HTMLButtonElement>('button[aria-label^="Probabilité 3 (Moyenne), impact 4"]')!
      .click();
    fixture.detectChanges();

    expect(lignes(element)).toHaveLength(1);
    expect(lignes(element)[0]).toContain('RB-2026-0002');
    expect(element.querySelector('.classement .rang')?.textContent).toBe('2');
    expect(element.querySelector('.selection')?.textContent).toContain('probabilité 3 × impact 4');

    Array.from(element.querySelectorAll('button'))
      .find((b) => b.textContent?.includes('Tout afficher'))!
      .click();
    fixture.detectChanges();
    expect(lignes(element)).toHaveLength(2);
  });

  it('montre la matrice résiduelle sans cases cliquables', () => {
    const { fixture, element } = rendre();
    Array.from(element.querySelectorAll('button'))
      .find((b) => b.textContent?.trim() === 'Résiduelle')!
      .click();
    fixture.detectChanges();

    expect(element.querySelectorAll('button.matrice__case')).toHaveLength(0);
    expect(
      element.querySelector('span.matrice__case[title^="Probabilité 2 (Faible), impact 2"]')
        ?.textContent,
    ).toContain('2');
  });

  it('relit la cartographie avec le filtre choisi', () => {
    const { fixture, element, service } = rendre();
    const famille = element.querySelector<HTMLSelectElement>('.filtres-carte select')!;
    famille.value = famille.options[1].value;
    famille.dispatchEvent(new Event('change'));
    fixture.detectChanges();

    expect(service.cartographie).toHaveBeenLastCalledWith(
      expect.objectContaining({ famille: 'R1' }),
    );
  });
});
