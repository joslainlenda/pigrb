import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { Observable, of, throwError } from 'rxjs';
import { SessionService } from '../../auth/session.service';
import { MotDePassePage } from './mot-de-passe-page';

function rendre(reponse: () => Observable<void> = () => of(undefined)) {
  const session = { changerMotDePasse: vi.fn(reponse) };
  TestBed.configureTestingModule({
    imports: [MotDePassePage],
    providers: [{ provide: SessionService, useValue: session }],
  });
  const fixture = TestBed.createComponent(MotDePassePage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, session };
}

function saisir(element: HTMLElement, id: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement>(`#${id}`)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

function envoyer(element: HTMLElement): void {
  element.querySelector('form')!.dispatchEvent(new Event('submit'));
}

describe('MotDePassePage', () => {
  it("n'envoie rien tant que les règles ne sont pas respectées", () => {
    const { fixture, element, session } = rendre();
    saisir(element, 'actuel', 'Ancien-secret-2026');
    saisir(element, 'nouveau', 'court1');
    saisir(element, 'confirmation', 'court1');
    envoyer(element);
    fixture.detectChanges();
    expect(session.changerMotDePasse).not.toHaveBeenCalled();

    saisir(element, 'nouveau', 'Nouveau-secret-2027');
    saisir(element, 'confirmation', 'Autre-secret-2027');
    envoyer(element);
    fixture.detectChanges();
    expect(session.changerMotDePasse).not.toHaveBeenCalled();
    expect(element.textContent).toContain('ne sont pas identiques');
  });

  it('change le mot de passe et le confirme', () => {
    const { fixture, element, session } = rendre();
    saisir(element, 'actuel', 'Ancien-secret-2026');
    saisir(element, 'nouveau', 'Nouveau-secret-2027');
    saisir(element, 'confirmation', 'Nouveau-secret-2027');
    fixture.detectChanges();
    expect(element.querySelectorAll('.criteres .ok')).toHaveLength(4);

    envoyer(element);
    fixture.detectChanges();

    expect(session.changerMotDePasse).toHaveBeenCalledWith(
      'Ancien-secret-2026',
      'Nouveau-secret-2027',
    );
    expect(element.querySelector('[role="status"]')?.textContent).toContain('Mot de passe changé');
    expect(element.querySelector<HTMLInputElement>('#actuel')!.value).toBe('');
  });

  it("affiche le refus de l'API sous le mot de passe actuel", () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: {
        status: 422,
        title: 'Données invalides',
        type: 'x',
        erreurs: { mot_de_passe_actuel: ['Le mot de passe actuel est incorrect.'] },
      },
    });
    const { fixture, element } = rendre(() => throwError(() => refus));
    saisir(element, 'actuel', 'Faux-secret-2026');
    saisir(element, 'nouveau', 'Nouveau-secret-2027');
    saisir(element, 'confirmation', 'Nouveau-secret-2027');
    envoyer(element);
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'Le mot de passe actuel est incorrect.',
    );
  });
});
