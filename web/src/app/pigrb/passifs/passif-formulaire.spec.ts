import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { RegistreService } from '../registre/registre.service';
import { PassifFormulaire } from './passif-formulaire';
import { PassifsService } from './passifs.service';
import { cataloguePassifsFictif, passifFictif } from './passifs.fictifs';

function rendre(uuid?: string) {
  const service = {
    catalogue: vi.fn(() => of(cataloguePassifsFictif())),
    lire: vi.fn(() => of(passifFictif())),
    creer: vi.fn(() => of(passifFictif())),
    modifier: vi.fn(() => of(passifFictif())),
  };
  const registre = {
    lister: vi.fn(() => of({ donnees: [], meta: { page: 1, par_page: 100, total: 0 } })),
  };
  TestBed.configureTestingModule({
    imports: [PassifFormulaire],
    providers: [
      provideRouter([]),
      { provide: PassifsService, useValue: service },
      { provide: RegistreService, useValue: registre },
    ],
  });
  const router = TestBed.inject(Router);
  vi.spyOn(router, 'navigate').mockResolvedValue(true);
  const fixture = TestBed.createComponent(PassifFormulaire);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service, router };
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('PassifFormulaire', () => {
  it('exige les champs obligatoires puis envoie la saisie, montants en texte', () => {
    const { fixture, element, service, router } = rendre();
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();
    expect(element.querySelectorAll('.champ__erreur').length).toBeGreaterThanOrEqual(4);
    expect(service.creer).not.toHaveBeenCalled();

    saisir(element, '#p-intitule', 'Garantie fictive d’un emprunt');
    saisir(element, '#p-beneficiaire', 'Société fictive');
    saisir(element, '#p-description', 'Garantie souveraine fictive.');
    saisir(element, '#p-maximal', '1 000,5');
    saisir(element, '#p-probabilite', '20');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();
    expect(service.creer).toHaveBeenCalledWith(
      expect.objectContaining({
        intitule: 'Garantie fictive d’un emprunt',
        nature: 'GARANTIE',
        montant_maximal: '1 000,5',
        probabilite_appel: '20',
        montant_appele: null,
        fiche_uuid: null,
      }),
    );
    expect(router.navigate).toHaveBeenCalledWith(['/passifs', 'p1']);
  });

  it('préremplit en modification, sans montant appelé modifiable, et affiche les erreurs de l’API', () => {
    const { fixture, element, service } = rendre('p1');
    expect(element.querySelector<HTMLInputElement>('#p-maximal')!.value).toBe('1450');
    expect(element.querySelector<HTMLInputElement>('#p-appele')!.disabled).toBe(true);

    service.modifier.mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 422,
            error: {
              status: 422,
              erreurs: {
                montant_maximal: [
                  'Le montant maximal ne peut pas être inférieur au montant déjà appelé.',
                ],
              },
            },
          }),
      ),
    );
    saisir(element, '#p-maximal', '100');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();
    expect(service.modifier).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'p1' }),
      expect.not.objectContaining({ montant_appele: expect.anything() }),
    );
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('déjà appelé');
  });
});
