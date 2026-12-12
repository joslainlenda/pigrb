import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { RegistreService } from '../registre/registre.service';
import { SimulationFormulaire } from './simulation-formulaire';
import { SimulationsService } from './simulations.service';
import { catalogueSimulationsFictif, simulationFictive } from './simulations.fictifs';

/** Destination des navigations après l'enregistrement. */
@Component({ template: '' })
class Vide {}

function rendre(uuid?: string) {
  const service = {
    catalogue: vi.fn(() => of(catalogueSimulationsFictif())),
    lire: vi.fn(() => of(simulationFictive())),
    creer: vi.fn(() => of(simulationFictive())),
    modifier: vi.fn(() => of(simulationFictive())),
  };
  const registre = {
    lister: vi.fn(() =>
      of({
        donnees: [{ uuid: 'f1', reference: 'RB-2026-0001', intitule: 'Baisse des cours (fictif)' }],
        meta: { page: 1, par_page: 100, total: 1 },
      }),
    ),
  };
  TestBed.configureTestingModule({
    imports: [SimulationFormulaire],
    providers: [
      provideRouter([{ path: '**', component: Vide }]),
      { provide: SimulationsService, useValue: service },
      { provide: RegistreService, useValue: registre },
    ],
  });
  const fixture = TestBed.createComponent(SimulationFormulaire);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

describe('SimulationFormulaire', () => {
  it('reprend la simulation à modifier, puis l’envoie sous la version lue', () => {
    const { fixture, element, service } = rendre('s1');
    expect(element.querySelector<HTMLInputElement>('#s-intitule')?.value).toContain('cuivre');
    expect(element.querySelectorAll('table.edition tbody tr').length).toBe(1);
    expect(element.querySelector<HTMLInputElement>('.choix-risques input')?.checked).toBe(true);

    bouton(element, 'Enregistrer les modifications')!.click();
    fixture.detectChanges();
    expect(service.modifier).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 's1', version: 3 }),
      expect.objectContaining({
        modele_code: 'FICTIF',
        chocs: [
          expect.objectContaining({ variable: 'COURS_CUIVRE', valeur: '-20', annee_fin: null }),
        ],
        risques: ['f1'],
      }),
    );
  }, 20000);

  it('propose d’office le seul modèle actif et refuse un choc incomplet', () => {
    const { fixture, element, service } = rendre();
    expect(element.querySelector<HTMLSelectElement>('#s-modele')?.value).toBe('FICTIF');
    const intitule = element.querySelector<HTMLInputElement>('#s-intitule')!;
    intitule.value = 'Simulation fictive';
    intitule.dispatchEvent(new Event('input'));
    bouton(element, 'Ajouter un choc')!.click();
    fixture.detectChanges();
    bouton(element, 'Créer la simulation')!.click();
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.querySelector('.message--erreur')?.textContent).toContain('choc');
  });
});
