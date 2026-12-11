import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { EvaluationSaisie } from '../../api/types-pigrb';
import { ficheFictive } from '../registre/registre.fictifs';
import { MesureService } from '../mesures/mesure.service';
import { listeFictive, mesureFictive } from '../mesures/mesures.fictifs';
import { RegistreService } from '../registre/registre.service';
import { EvaluationFormulaire } from './evaluation-formulaire';
import { apercuFictif, evaluationFictive } from './evaluation.fictifs';
import { EvaluationService } from './evaluation.service';

function rendre(
  entrees: { fiche?: string; uuid?: string },
  actions: ('modifier' | 'soumettre')[] = ['modifier'],
  precedenteValidee = false,
) {
  const service = {
    lire: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
    apercu: vi.fn(() => of(apercuFictif())),
    creer: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
    modifier: vi.fn(() => of(evaluationFictive('BROUILLON', actions))),
    lister: vi.fn(() =>
      of({
        donnees: precedenteValidee ? [evaluationFictive('VALIDEE', []).evaluation] : [],
        peut_evaluer: true,
        obstacle: null,
      }),
    ),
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
      {
        provide: MesureService,
        useValue: {
          lister: vi.fn(() => of(listeFictive())),
          lire: vi.fn(() => of(mesureFictive())),
        },
      },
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

  it('présente les sept rubriques du formulaire', () => {
    const { element } = rendre({ fiche: 'f1' });
    const titres = Array.from(element.querySelectorAll('form .bloc > h2')).map((h) =>
      h.textContent?.trim().slice(0, 2),
    );
    expect(titres).toEqual(['1.', '2.', '3.', '4.', '5.', '6.', '7.']);
    expect(element.querySelector('.resultats')?.textContent).toContain('Perte attendue');
  });

  it('reprend les mesures de la dernière évaluation validée et envoie les mesures saisies', () => {
    const { fixture, element, service } = rendre({ fiche: 'f1' }, ['modifier'], true);
    expect(element.textContent).toContain("Mesures reprises de l'évaluation validée n° 2");
    expect(element.querySelector<HTMLInputElement>('#m-intitule-0')!.value).toBe(
      'Fonds de stabilisation (fictif)',
    );

    element.querySelector<HTMLButtonElement>('.bloc[formarrayname="mesures"] h2 button')!.click();
    fixture.detectChanges();
    saisir(element, '#m-intitule-1', 'Couverture fictive');
    saisir(element, '#m-description-1', 'Achat d’options de vente (fictif).');
    saisir(element, '#e-limites', 'Élasticités provisoires.');
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));

    const [, saisie] = service.creer.mock.calls[0] as unknown as [string, EvaluationSaisie];
    expect(saisie.limites_calcul).toBe('Élasticités provisoires.');
    expect(saisie.mesures).toHaveLength(2);
    expect(saisie.mesures?.[0]).toMatchObject({
      intitule: 'Fonds de stabilisation (fictif)',
      statut: 'EN_COURS',
      cout_estime: 150,
    });
    expect(saisie.mesures?.[1]).toMatchObject({
      intitule: 'Couverture fictive',
      statut: 'PLANIFIEE',
      objectif: null,
    });
  });

  it('reprend une mesure suivie sur le risque et la relie par son uuid', () => {
    const { fixture, element, service } = rendre({ fiche: 'f1' });
    const liste = element.querySelector<HTMLSelectElement>('#m-reprendre')!;
    expect(liste.options).toHaveLength(3);
    liste.value = 'm1';
    liste.dispatchEvent(new Event('change'));
    fixture.detectChanges();

    expect(element.querySelector<HTMLInputElement>('#m-intitule-0')!.value).toBe(
      'Fonds de stabilisation fictif',
    );
    expect(element.querySelector('.bloc[formarrayname="mesures"] legend')?.textContent).toContain(
      'Suivie sur le risque',
    );
    expect(element.querySelector<HTMLSelectElement>('#m-reprendre')!.options).toHaveLength(2);
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));

    const [, saisie] = service.creer.mock.calls[0] as unknown as [string, EvaluationSaisie];
    expect(saisie.mesures?.[0]).toMatchObject({
      mesure_uuid: 'm1',
      statut: 'EN_COURS',
      cout_estime: 250,
      cout_reel: 100,
    });
  });
});
