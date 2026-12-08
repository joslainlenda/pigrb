import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { Observable, of, throwError } from 'rxjs';
import { aujourdhuiKinshasa } from '../../api/dates';
import { SessionService } from '../../auth/session.service';
import { AttributionForm, messageAttribution } from './attribution-form';
import { ComptesService } from './comptes.service';

const STRUCTURES = [
  { uuid: 's-deamb', type: 'DIRECTION', code: 'DEAMB', libelle: 'Direction', actif: true },
  { uuid: 's-rb', type: 'DIVISION', code: 'DIV-RB', libelle: 'Risques Budgétaires', actif: true },
  { uuid: 's-macro', type: 'BUREAU', code: 'BUR-RB-MACRO', libelle: 'Risques macro', actif: true },
];

function rendre(
  attribuer: () => Observable<unknown> = () =>
    of({ role_libelle: 'Chef de division', perimetre: { code: 'DIV-RB' } }),
) {
  const service = {
    roles: () => of([{ code: 'CHEF_DIVISION', libelle: 'Chef de division' }]),
    structures: () => of(STRUCTURES),
    attribuer: vi.fn(attribuer),
  };
  TestBed.configureTestingModule({
    imports: [AttributionForm],
    providers: [
      { provide: ComptesService, useValue: service },
      // Le gestionnaire n'attribue que sur DIV-RB et ses bureaux.
      { provide: SessionService, useValue: { perimetres: () => ['s-rb', 's-macro'] } },
    ],
  });
  const fixture = TestBed.createComponent(AttributionForm);
  fixture.componentRef.setInput('compteUuid', 'cible');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function choisir(element: HTMLElement, id: string, valeur: string): void {
  const select = element.querySelector<HTMLSelectElement>(`#${id}`)!;
  select.value = valeur;
  select.dispatchEvent(new Event('change'));
}

describe('AttributionForm', () => {
  it('ne propose que les structures de son propre périmètre', () => {
    const { element } = rendre();
    const options = Array.from(
      element.querySelectorAll<HTMLOptionElement>('#perimetre option'),
    ).map((o) => o.value);

    expect(options).toEqual(['', 's-rb', 's-macro']);
  });

  it("envoie l'attribution avec la date du jour par défaut", () => {
    const { fixture, element, service } = rendre();
    const attribue = vi.fn();
    fixture.componentInstance.attribue.subscribe(attribue);

    choisir(element, 'role', 'CHEF_DIVISION');
    choisir(element, 'perimetre', 's-rb');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();

    expect(service.attribuer).toHaveBeenCalledWith('cible', {
      role_code: 'CHEF_DIVISION',
      perimetre_uuid: 's-rb',
      inclut_sous_structures: true,
      date_debut: aujourdhuiKinshasa(),
    });
    expect(attribue).toHaveBeenCalled();
  });

  it('signale les champs manquants sans appeler l’API', () => {
    const { fixture, element, service } = rendre();
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();

    expect(service.attribuer).not.toHaveBeenCalled();
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('Choisissez un rôle');
  });

  it('affiche la règle de séparation des fonctions opposée par l’API', () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: {
        status: 422,
        erreurs: { role_code: ['Le rôle Auditeur ne se cumule pas avec un rôle de gestion.'] },
      },
    });
    const { fixture, element } = rendre(() => throwError(() => refus));
    choisir(element, 'role', 'CHEF_DIVISION');
    choisir(element, 'perimetre', 's-rb');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('ne se cumule pas');
  });

  it('reprend le détail des refus 403', () => {
    const refus = new HttpErrorResponse({
      status: 403,
      error: { status: 403, detail: 'Ce périmètre est hors du vôtre.' },
    });

    expect(messageAttribution(refus)).toBe('Ce périmètre est hors du vôtre.');
  });
});
