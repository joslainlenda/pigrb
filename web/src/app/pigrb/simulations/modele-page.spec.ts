import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { ModelePage } from './modele-page';
import { SimulationsService } from './simulations.service';
import { catalogueSimulationsFictif, modeleFictif } from './simulations.fictifs';

function rendre(uuid: string | undefined, peut = true) {
  const service = {
    catalogue: vi.fn(() => of(catalogueSimulationsFictif(peut))),
    lireModele: vi.fn(() => of(modeleFictif())),
    modifierModele: vi.fn(() => of({ ...modeleFictif(), version: 2 })),
    creerModele: vi.fn(() => of(modeleFictif())),
  };
  TestBed.configureTestingModule({
    imports: [ModelePage],
    providers: [provideRouter([]), { provide: SimulationsService, useValue: service }],
  });
  const fixture = TestBed.createComponent(ModelePage);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

describe('ModelePage', () => {
  it('présente les coefficients, provisoires, sans valeur par défaut', () => {
    const { element } = rendre('m1');
    expect(element.querySelector('h1')?.textContent).toContain('Modèle fictif');
    expect(element.querySelector('table')?.textContent).toContain('Élasticité');
    expect(element.querySelector('.puce--provisoire')).not.toBeNull();
    expect(element.textContent).toContain('à établir et valider par la DEAMB');
  });

  it('renvoie toute la liste des coefficients sous la version lue', () => {
    const { fixture, element, service } = rendre('m1');
    bouton(element, 'Modifier les coefficients')!.click();
    fixture.detectChanges();
    bouton(element, 'Enregistrer le modèle')!.click();
    fixture.detectChanges();
    expect(service.modifierModele).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'm1', version: 1 }),
      expect.objectContaining({
        coefficients: [expect.objectContaining({ variable_source: 'COURS_CUIVRE', valeur: '0,3' })],
      }),
    );
    expect(element.querySelector('.message--succes')).not.toBeNull();
  });

  it('ouvre la création d’office et refuse une ligne incomplète', () => {
    const { fixture, element, service } = rendre(undefined);
    fixture.detectChanges();
    expect(element.querySelector('#m-code')).not.toBeNull();
    bouton(element, 'Créer le modèle')!.click();
    fixture.detectChanges();
    expect(service.creerModele).not.toHaveBeenCalled();
    expect(element.querySelector('.message--erreur')).not.toBeNull();
  });

  it('n’offre pas la modification sans la permission', () => {
    const { element } = rendre('m1', false);
    expect(bouton(element, 'Modifier les coefficients')).toBeUndefined();
  });
});
