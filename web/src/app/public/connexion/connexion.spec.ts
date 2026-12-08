import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { Router, provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import { SessionService } from '../../auth/session.service';
import { Connexion, messageConnexion } from './connexion';

function rendre(connecter: () => Observable<unknown>, retour?: string) {
  TestBed.configureTestingModule({
    imports: [Connexion],
    providers: [provideRouter([]), { provide: SessionService, useValue: { connecter } }],
  });
  const fixture = TestBed.createComponent(Connexion);
  if (retour) {
    fixture.componentRef.setInput('retour', retour);
  }
  fixture.detectChanges();
  return fixture;
}

function remplirEtEnvoyer(element: HTMLElement, identifiant: string, motDePasse: string): void {
  const saisir = (id: string, valeur: string) => {
    const champ = element.querySelector<HTMLInputElement>(`#${id}`)!;
    champ.value = valeur;
    champ.dispatchEvent(new Event('input'));
  };
  saisir('identifiant', identifiant);
  saisir('mot-de-passe', motDePasse);
  element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
}

const erreur = (status: number) => throwError(() => new HttpErrorResponse({ status }));

describe('Connexion', () => {
  it("signale les champs vides sans appeler l'API", () => {
    const connecter = vi.fn();
    const fixture = rendre(connecter);
    const element = fixture.nativeElement as HTMLElement;

    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();

    expect(connecter).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Saisissez votre identifiant.');
  });

  it('ouvre la page demandée avant la connexion', () => {
    const fixture = rendre(() => of({}), '/referentiels/banque');
    const navigation = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);

    remplirEtEnvoyer(fixture.nativeElement, '1 234 567', 'MonSecret2026');

    expect(navigation).toHaveBeenCalledWith('/referentiels/banque');
  });

  it('affiche le refus et efface le mot de passe', () => {
    const fixture = rendre(() => erreur(401));
    const element = fixture.nativeElement as HTMLElement;

    remplirEtEnvoyer(element, '1234567', 'mauvais');
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'Identifiant ou mot de passe incorrect.',
    );
    expect(element.querySelector<HTMLInputElement>('#mot-de-passe')!.value).toBe('');
  });

  it('traduit chaque réponse de l’API en message compréhensible', () => {
    const message = (status: number) => messageConnexion(new HttpErrorResponse({ status }));

    expect(message(423)).toContain('15 minutes');
    expect(message(429)).toContain('Patientez');
    expect(message(0)).toContain('indisponible');
  });
});
