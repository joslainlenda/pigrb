import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { EvaluationSaisie } from '../../api/types-pigrb';
import { ficheFictive } from '../registre/registre.fictifs';
import { RegistreService } from '../registre/registre.service';
import { EvaluationFormulaire } from './evaluation-formulaire';
import { apercuFictif, evaluationFictive } from './evaluation.fictifs';
import { EvaluationService } from './evaluation.service';

function rendre(
  entrees: { fiche?: string; uuid?: string },
  actions: ('modifier' | 'soumettre')[] = ['modifier'],
) {
  const service = {
    lire: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
    apercu: vi.fn(() => of(apercuFictif())),
    creer: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
    modifier: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
  };
  const registre = {
    lire: vi.fn(() => of(ficheFictive('VALIDE', []))),
    sources: vi.fn(() =>
      of([
        { uuid: 's1', type: 'EN_LIGNE', institution: 'Banque centrale (fictive)', fichier: null },
      ]),
    ),
  };
  TestBed.configureTestingModule({
    imports: [EvaluationFormulaire],
    providers: [
      provideRouter([]),
      { provide: EvaluationService, useValue: service },
      { provide: RegistreService, useValue: registre },
    ],
  });
  const naviguer = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
  const fixture = TestBed.createComponent(EvaluationFormulaire);
  for (const [cle, valeur] of Object.entries(entrees)) {
    fixture.componentRef.setInput(cle, valeur);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service, naviguer };
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('EvaluationFormulaire', () => {
  it('affiche l’aperçu calculé par l’API, avec la classe de la méthode', () => {
    const { element, service } = rendre({ fiche: 'f1' });

    expect(service.apercu).toHaveBeenCalled();
    const score = element.querySelector('.apercu__score')!;
    expect(score.getAttribute('data-rang')).toBe('3');
    expect(score.textContent).toContain('12');
    expect(score.textContent).toContain('Élevée');
    expect(element.textContent).toContain('Méthode PROVISOIRE_2026 (provisoire)');
  });

  it('crée l’évaluation de la fiche avec les impacts et les sources cochées', () => {
    const { fixture, element, service, naviguer } = rendre({ fiche: 'f1' });
    saisir(element, '#e-probabilite', '45');
    saisir(element, '#e-justification', 'Justification fictive.');
    saisir(element, '#i-montant-0', '1200');
    saisir(element, '#i-pib-0', '100000');
    element.querySelector<HTMLInputElement>('.source-choix input')!.click();
    fixture.detectChanges();
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));

    const [fiche, saisie] = service.creer.mock.calls[0] as unknown as [string, EvaluationSaisie];
    expect(fiche).toBe('f1');
    expect(saisie).toMatchObject({
      type: 'INITIALE',
      probabilite: 45,
      justification: 'Justification fictive.',
      evenement_declencheur: null,
      sources: ['s1'],
    });
    expect(saisie.impacts[0]).toMatchObject({
      nature: 'RECETTES',
      sens: 'DEFAVORABLE',
      montant: 1200,
      pib: 100000,
    });
    expect(naviguer).toHaveBeenCalledWith(['/evaluations', 'e2']);
  });

  it('préremplit une modification et l’envoie sous If-Match', () => {
    const { element, service } = rendre({ uuid: 'e2' });

    expect(element.querySelector<HTMLInputElement>('#e-probabilite')!.value).toBe('45');
    expect(element.querySelector<HTMLInputElement>('#i-montant-0')!.value).toBe('1200');
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
    expect(service.modifier).toHaveBeenCalledWith(
      'e2',
      '"3"',
      expect.objectContaining({ probabilite: 45 }),
    );
  });

  it('refuse de modifier une évaluation qui n’est plus modifiable', () => {
    const { element } = rendre({ uuid: 'e2' }, []);
    expect(element.textContent).toContain("n'est plus modifiable");
    expect(element.querySelector('form')).toBeNull();
  });
});
