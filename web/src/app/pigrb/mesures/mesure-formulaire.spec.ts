import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { MesureSaisie } from '../../api/types-pigrb';
import { ficheFictive } from '../registre/registre.fictifs';
import { RegistreService } from '../registre/registre.service';
import { MesureFormulaire } from './mesure-formulaire';
import { MesureService } from './mesure.service';
import { mesureFictive } from './mesures.fictifs';

function rendre(entrees: { fiche?: string; uuid?: string }) {
  const service = {
    lire: vi.fn(() => of(mesureFictive())),
    creer: vi.fn(() => of(mesureFictive())),
    modifier: vi.fn(() => of(mesureFictive())),
  };
  TestBed.configureTestingModule({
    imports: [MesureFormulaire],
    providers: [
      provideRouter([]),
      { provide: MesureService, useValue: service },
      { provide: RegistreService, useValue: { lire: vi.fn(() => of(ficheFictive('VALIDE', []))) } },
    ],
  });
  const naviguer = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
  const fixture = TestBed.createComponent(MesureFormulaire);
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

describe('MesureFormulaire', () => {
  it('crée une mesure sur la fiche et ouvre sa page', () => {
    const { fixture, element, service, naviguer } = rendre({ fiche: 'f1' });
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.textContent).toContain("L'intitulé est obligatoire.");

    saisir(element, '#m-intitule', 'Couverture fictive');
    saisir(element, '#m-description', 'Achat d’options de vente (fictif).');
    saisir(element, '#m-cout', '80');
    saisir(element, '#m-debut', '2026-07-01');
    saisir(element, '#m-fin', '2026-06-01');
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
    expect(element.textContent).toContain('La fin prévue ne peut pas précéder le début.');

    saisir(element, '#m-fin', '2026-12-31');
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
    const [fiche, saisie] = service.creer.mock.calls[0] as unknown as [string, MesureSaisie];
    expect(fiche).toBe('f1');
    expect(saisie).toMatchObject({
      intitule: 'Couverture fictive',
      statut: 'PLANIFIEE',
      cout_estime: 80,
      objectif: null,
    });
    expect(naviguer).toHaveBeenCalledWith(['/mesures', 'm1']);
  });

  it('préremplit une modification, sans statut, et l’envoie sous If-Match', () => {
    const { element, service } = rendre({ uuid: 'm1' });
    expect(element.querySelector('#m-statut')).toBeNull();
    expect(element.querySelector<HTMLInputElement>('#m-intitule')!.value).toBe(
      'Fonds de stabilisation fictif',
    );
    element.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
    expect(service.modifier).toHaveBeenCalledWith(
      'm1',
      '"2"',
      expect.not.objectContaining({ statut: expect.anything() }),
    );
  });
});
