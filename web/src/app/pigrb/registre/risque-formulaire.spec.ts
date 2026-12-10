import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { HttpErrorResponse } from '@angular/common/http';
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

function rendre(
  options: {
    uuid?: string;
    actions?: ('modifier' | 'soumettre')[];
    ajouterSource?: () => ReturnType<RegistreService['ajouterSource']>;
  } = {},
) {
  const actions = options.actions ?? ['modifier'];
  const service = {
    nomenclature: vi.fn(() => of(NOMENCLATURE)),
    structures: vi.fn(() => of(STRUCTURES)),
    lister: vi.fn(() => of({ donnees: [], meta: { page: 1, par_page: 5, total: 0 } })),
    lire: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
    creer: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
    modifier: vi.fn(() => of(ficheFictive('BROUILLON', actions))),
    ajouterSource: vi.fn(options.ajouterSource ?? (() => of({}))),
    transition: vi.fn(() => of(ficheFictive('SOUMIS', []))),
  };
  TestBed.configureTestingModule({
    imports: [RisqueFormulaire],
    providers: [
      provideRouter([]),
      { provide: RegistreService, useValue: service },
      {
        provide: SessionService,
        useValue: {
          perimetres: () => ['div', 'b1'],
          possede: () => true,
          compte: () => ({ agent: { bureau: { uuid: 'b1' } } }),
        },
      },
    ],
  });
  const naviguer = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
  const fixture = TestBed.createComponent(RisqueFormulaire);
  if (options.uuid) {
    fixture.componentRef.setInput('uuid', options.uuid);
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

function bouton(element: HTMLElement, texte: string): HTMLButtonElement {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  )!;
}

/** Sections 1 et 2 complètes, et une source en ligne. */
function remplirTout(fixture: { detectChanges(): void }, element: HTMLElement): void {
  remplir(element, '#f-intitule', 'Baisse des cours du cuivre');
  remplir(element, '#f-description', 'Description fictive du risque.');
  remplir(element, '#f-famille', 'R2');
  fixture.detectChanges();
  remplir(element, '#f-categorie', 'R2_MINIERES');
  remplir(element, '#f-nature-origine', 'EXOGENE');
  remplir(element, '#f-horizon', '3');
  remplir(element, '#f-facteurs', 'Ralentissement de la demande mondiale.');
  remplir(element, '#f-canaux', 'Redevances minières.');
  element.querySelector<HTMLInputElement>('input[type="radio"][value="EN_LIGNE"]')!.click();
  fixture.detectChanges();
  remplir(element, '#s-url', 'https://exemple.test/conjoncture');
  remplir(element, '#s-institution', 'Banque centrale (fictive)');
  fixture.detectChanges();
}

describe('RisqueFormulaire', () => {
  it('suit le modèle de la DEAMB : sections, cascade, sans champ de structure', () => {
    const { fixture, element } = rendre();
    const titres = Array.from(element.querySelectorAll('h2, summary')).map((t) =>
      t.textContent?.trim(),
    );
    expect(titres.slice(0, 4)).toEqual([
      '1. Identification du risque',
      '2. Analyse initiale',
      '3. Traçabilité et source',
      '4. Compléments (facultatif)',
    ]);
    // La structure est celle de l'affectation de l'auteur, déduite par l'API.
    expect(element.querySelector('#f-structure')).toBeNull();

    remplir(element, '#f-famille', 'R1');
    fixture.detectChanges();
    expect(options(element, '#f-categorie')).toEqual(['', 'R1_CROISSANCE', 'R1_INFLATION']);
    expect(element.querySelector('#f-sous-categorie')).toBeNull();
    remplir(element, '#f-categorie', 'R1_INFLATION');
    fixture.detectChanges();
    expect(options(element, '#f-sous-categorie')).toEqual(['', 'R1_INFLATION_IMPORT']);

    remplir(element, '#f-intitule', 'Inflation');
    fixture.detectChanges();
    expect(element.querySelector('.compteur')?.textContent).toContain('9 caractères');
  });

  it('exige l’analyse initiale et la source avant tout envoi', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Enregistrer le brouillon').click();
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Les facteurs déclencheurs sont obligatoires');
    expect(element.textContent).toContain('Choisissez le mode de collecte');
  });

  it('crée le brouillon puis sa source, et ouvre la fiche', () => {
    const { fixture, element, service, naviguer } = rendre();
    remplirTout(fixture, element);
    bouton(element, 'Enregistrer le brouillon').click();

    expect((service.creer.mock.calls as unknown[][])[0][0]).not.toHaveProperty('structure_uuid');
    expect(service.creer).toHaveBeenCalledWith(
      expect.objectContaining({
        intitule: 'Baisse des cours du cuivre',
        famille_code: 'R2',
        categorie_code: 'R2_MINIERES',
        horizon_temporel: 3,
        facteurs_declencheurs: 'Ralentissement de la demande mondiale.',
      }),
    );
    expect(service.ajouterSource).toHaveBeenCalledWith(
      'f1',
      expect.objectContaining({
        type: 'EN_LIGNE',
        url: 'https://exemple.test/conjoncture',
        institution: 'Banque centrale (fictive)',
      }),
      null,
    );
    expect(service.transition).not.toHaveBeenCalled();
    expect(naviguer).toHaveBeenCalledWith(['/risques', 'f1']);
  });

  it('soumet pour vérification avec la version relue', () => {
    const { fixture, element, service, naviguer } = rendre();
    remplirTout(fixture, element);
    bouton(element, 'Soumettre pour vérification').click();

    expect(service.transition).toHaveBeenCalledWith('f1', '"4"', 'soumettre');
    expect(naviguer).toHaveBeenCalledWith(['/risques', 'f1']);
  });

  it('signale une fiche créée dont la source a échoué', () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: { status: 422, title: 'Invalide', detail: 'Fichier refusé.' },
    });
    const { fixture, element, naviguer } = rendre({ ajouterSource: () => throwError(() => refus) });
    remplirTout(fixture, element);
    bouton(element, 'Enregistrer le brouillon').click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'RB-2026-0007 a été créée en brouillon',
    );
    expect(element.querySelector('a[href="/risques/f1"]')).not.toBeNull();
    expect(naviguer).not.toHaveBeenCalled();
  });

  it('préremplit la fiche et la modifie avec la version lue en If-Match', () => {
    const { fixture, element, service } = rendre({ uuid: 'f1' });
    fixture.detectChanges();
    expect(element.querySelector<HTMLInputElement>('#f-intitule')!.value).toBe(
      'Baisse des cours du cuivre',
    );
    expect(element.querySelector<HTMLSelectElement>('#f-categorie')!.value).toBe('R2_MINIERES');
    expect(element.querySelector('#s-institution')).toBeNull();

    remplir(element, '#f-facteurs', 'Facteur fictif.');
    remplir(element, '#f-canaux', 'Canal fictif.');
    remplir(element, '#f-periode', '2027-T1');
    bouton(element, 'Enregistrer les modifications').click();
    expect(service.modifier).toHaveBeenCalledWith(
      'f1',
      '"4"',
      expect.objectContaining({ periode_reference: '2027-T1', categorie_code: 'R2_MINIERES' }),
    );
  });

  it('refuse l’édition d’une fiche qui n’est plus modifiable', () => {
    const { element } = rendre({ uuid: 'f1', actions: [] });
    expect(element.textContent).toContain("n'est plus modifiable");
    expect(element.querySelector('form')).toBeNull();
  });
});
