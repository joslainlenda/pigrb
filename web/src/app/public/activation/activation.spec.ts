import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import { SessionService } from '../../auth/session.service';
import { Activation } from './activation';

function rendre(
  activer: (jeton: string, motDePasse: string) => Observable<unknown>,
  jeton: string | null = 'jeton-recu',
) {
  TestBed.configureTestingModule({
    imports: [Activation],
    providers: [provideRouter([]), { provide: SessionService, useValue: { activer } }],
  });
  const fixture = TestBed.createComponent(Activation);
  if (jeton) {
    fixture.componentRef.setInput('jeton', jeton);
  }
  fixture.detectChanges();
  return fixture;
}

function saisir(element: HTMLElement, id: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement>(`#${id}`)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

function envoyer(element: HTMLElement, motDePasse: string, confirmation = motDePasse): void {
  saisir(element, 'mot-de-passe', motDePasse);
  saisir(element, 'confirmation', confirmation);
  element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
}

describe('Activation', () => {
  it('prévient quand le lien ne contient pas de jeton', () => {
    const element = rendre(() => of(null), null).nativeElement as HTMLElement;

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('Le lien est incomplet');
    expect(element.querySelector('form')).toBeNull();
  });

  it('coche les règles au fil de la saisie', () => {
    const fixture = rendre(() => of(null));
    const element = fixture.nativeElement as HTMLElement;

    saisir(element, 'mot-de-passe', 'abc1');
    fixture.detectChanges();

    expect(
      Array.from(element.querySelectorAll('.criteres .ok')).map((li) => li.textContent?.trim()),
    ).toEqual(['au moins une lettre', 'au moins un chiffre']);
  });

  it("n'envoie rien tant que les règles ne sont pas respectées ou que la confirmation diffère", () => {
    const activer = vi.fn(() => of(null));
    const fixture = rendre(activer);
    const element = fixture.nativeElement as HTMLElement;

    envoyer(element, 'seulementdeslettres');
    envoyer(element, 'MonSecret2026', 'MonSecret2027');
    fixture.detectChanges();

    expect(activer).not.toHaveBeenCalled();
    expect(element.textContent).toContain('ne sont pas identiques');
  });

  it('active le compte et propose la connexion', () => {
    const activer = vi.fn(() => of(null));
    const fixture = rendre(activer);
    const element = fixture.nativeElement as HTMLElement;

    envoyer(element, 'MonSecret2026');
    fixture.detectChanges();

    expect(activer).toHaveBeenCalledWith('jeton-recu', 'MonSecret2026');
    expect(element.querySelector('[role="status"]')?.textContent).toContain(
      'Votre compte est actif',
    );
    expect(element.querySelector('a[href="/connexion"]')).not.toBeNull();
  });

  it('explique un lien expiré ou déjà utilisé (410)', () => {
    const fixture = rendre(() => throwError(() => new HttpErrorResponse({ status: 410 })));
    const element = fixture.nativeElement as HTMLElement;

    envoyer(element, 'MonSecret2026');
    fixture.detectChanges();

    expect(element.querySelector('h1')?.textContent).toBe('Lien expiré');
  });

  it("affiche le refus de l'API pour le mot de passe (422)", () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: {
        type: 'urn:pigrb:probleme:validation',
        title: 'Données invalides',
        status: 422,
        erreurs: { mot_de_passe: ['Trop courant.'] },
      },
    });
    const fixture = rendre(() => throwError(() => refus));
    const element = fixture.nativeElement as HTMLElement;

    envoyer(element, 'MonSecret2026');
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('Trop courant.');
  });
});
