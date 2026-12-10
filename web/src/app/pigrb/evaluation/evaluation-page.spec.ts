import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { Evaluation } from '../../api/types-pigrb';
import { EvaluationPage } from './evaluation-page';
import { evaluationFictive } from './evaluation.fictifs';
import { EvaluationService } from './evaluation.service';

function rendre(statut: Evaluation['statut'], actions: Evaluation['actions'], estAuteur = true) {
  const service = {
    lire: vi.fn(() => of(evaluationFictive(statut, actions, estAuteur))),
    historique: vi.fn(() => of([])),
    transition: vi.fn(() => of(evaluationFictive('VALIDEE', [], estAuteur))),
  };
  TestBed.configureTestingModule({
    imports: [EvaluationPage],
    providers: [provideRouter([]), { provide: EvaluationService, useValue: service }],
  });
  const fixture = TestBed.createComponent(EvaluationPage);
  fixture.componentRef.setInput('uuid', 'e2');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

describe('EvaluationPage', () => {
  it('présente la criticité, la comparaison et l’impact retenu', () => {
    const { element } = rendre('BROUILLON', ['modifier', 'soumettre']);

    expect(element.querySelector('h1')?.textContent).toContain('Évaluation n° 2 · 2026');
    const brute = element.querySelector('.synthese__carte')!;
    expect(brute.getAttribute('data-rang')).toBe('3');
    expect(brute.textContent).toContain('12');
    expect(brute.textContent).toContain('Élevée');
    expect(element.textContent).toContain("Comparaison avec l'évaluation n° 1 (2025)");
    expect(element.textContent).toContain('+240 Mds CDF');
    expect(element.querySelector('.retenu')?.textContent).toContain('Retenu');
    expect(element.querySelector('a[href="/evaluations/e2/modifier"]')).not.toBeNull();
  });

  it('exige un motif pour demander une correction, puis valide avec la version lue', () => {
    const { fixture, element, service } = rendre(
      'SOUMISE',
      ['demander_correction', 'valider'],
      false,
    );
    bouton(element, 'Demander une correction')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Le motif est obligatoire');

    bouton(element, 'Annuler')!.click();
    fixture.detectChanges();
    bouton(element, 'Valider')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledWith('e2', '"3"', 'valider', undefined);
    expect(element.querySelector('[role="status"]')?.textContent).toContain('Évaluation validée');
  });
});
