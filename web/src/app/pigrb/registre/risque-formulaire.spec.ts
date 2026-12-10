import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { SessionService } from '../../auth/session.service';
import { NOMENCLATURE, ficheFictive } from './registre.fictifs';
import { RegistreService } from './registre.service';
import { RisqueFormulaire } from './risque-formulaire';

const STRUCTURES = {
  uuid: 'deamb',
  code: 'DEAMB',
  libelle: 'Direction',
  enfants: [
    {
      uuid: 'div',
      code: 'DIV-RB',
      libelle: 'Risques Budgétaires',
      enfants: [{ uuid: 'b1', code: 'BUR-RB-MACRO', libelle: 'Bureau macro', enfants: [] }],
    },
    { uuid: 'div2', code: 'DIV-SR', libelle: 'Sources des Recettes', enfants: [] },
  ],
};

function rendre(uuid?: string, actions: ('modifier' | 'soumettre')[] = ['modifier']) {
  const service = {
    nomenclature: vi.fn(() => of(NOMENCLATURE)),
    structures: vi.fn(() => of(STRUCTURES)),
    lire: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
    creer: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
    modifier: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
  };
  TestBed.configureTestingModule({
    imports: [RisqueFormulaire],
    providers: [
      provideRouter([]),
      { provide: RegistreService, useValue: service },
      {
        provide: SessionService,
        useValue: { perimetres: () => ['div', 'b1'], possede: () => true },
      },
    ],
  });
  const naviguer = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
  const fixture = TestBed.createComponent(RisqueFormulaire);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service, naviguer };
}

function remplir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(
    selecteur,
  )!;
  champ.value = valeur;
  champ.dispatchEvent(new Event(champ instanceof HTMLSelectElement ? 'change' : 'input'));
}

function options(element: HTMLElement, selecteur: string): string[] {
  return Array.from(element.querySelector<HTMLSelectElement>(selecteur)!.options).map(
    (o) => o.value,
  );
}

describe('RisqueFormulaire', () => {
  it('limite les structures au périmètre de saisie et enchaîne famille, catégorie, sous-catégorie', () => {
    const { fixture, element } = rendre();
    expect(options(element, '#f-structure')).toEqual(['', 'div', 'b1']);

    remplir(element, '#f-famille', 'R1');
    fixture.detectChanges();
    expect(options(element, '#f-categorie')).toEqual(['', 'R1_CROISSANCE', 'R1_INFLATION']);
    remplir(element, '#f-categorie', 'R1_INFLATION');
    fixture.detectChanges();
    expect(options(element, '#f-sous-categorie')).toEqual(['', 'R1_INFLATION_IMPORT']);

    remplir(element, '#f-famille', 'R2');
    fixture.detectChanges();
    expect(element.querySelector<HTMLSelectElement>('#f-categorie')!.value).toBe('');
  });

  it('crée un brouillon puis ouvre la fiche', () => {
    const { fixture, element, service, naviguer } = rendre();
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.textContent).toContain("L'intitulé est obligatoire");

    remplir(element, '#f-intitule', 'Baisse des cours du cuivre');
    remplir(element, '#f-description', 'Description fictive du risque.');
    remplir(element, '#f-structure', 'b1');
    remplir(element, '#f-famille', 'R2');
    fixture.detectChanges();
    remplir(element, '#f-categorie', 'R2_MINIERES');
    remplir(element, '#f-nature-origine', 'EXOGENE');
    // Deuxième horizon proposé : moyen terme (3 ans).
    element.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1].click();
    fixture.detectChanges();
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();

    expect(service.creer).toHaveBeenCalledWith(
      expect.objectContaining({
        intitule: 'Baisse des cours du cuivre',
        structure_uuid: 'b1',
        famille_code: 'R2',
        categorie_code: 'R2_MINIERES',
        sous_categorie_code: null,
        nature_origine_code: 'EXOGENE',
        horizon_temporel: 3,
        statut_risque: 'ACTIF',
      }),
    );
    expect(naviguer).toHaveBeenCalledWith(['/risques', 'f1']);
  });

  it('préremplit la fiche et la modifie avec la version lue en If-Match', () => {
    const { fixture, element, service } = rendre('f1');
    fixture.detectChanges();
    expect(element.querySelector<HTMLInputElement>('#f-intitule')!.value).toBe(
      'Baisse des cours du cuivre',
    );
    expect(element.querySelector<HTMLSelectElement>('#f-categorie')!.value).toBe('R2_MINIERES');

    remplir(element, '#f-periode', '2027-T1');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    expect(service.modifier).toHaveBeenCalledWith(
      'f1',
      '"4"',
      expect.objectContaining({ periode_reference: '2027-T1', categorie_code: 'R2_MINIERES' }),
    );
  });

  it('refuse l’édition d’une fiche qui n’est plus modifiable', () => {
    const { element } = rendre('f1', []);
    expect(element.textContent).toContain("n'est plus modifiable");
    expect(element.querySelector('form')).toBeNull();
  });
});
