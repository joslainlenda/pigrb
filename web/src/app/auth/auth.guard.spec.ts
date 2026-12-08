import { TestBed } from '@angular/core/testing';
import { Router, UrlTree, provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import { authGuard, retourSur } from './auth.guard';
import { SessionService } from './session.service';

function garder(
  verifier: () => Observable<unknown>,
  url = '/referentiels/banque',
): Promise<boolean | UrlTree> {
  TestBed.configureTestingModule({
    providers: [provideRouter([]), { provide: SessionService, useValue: { verifier } }],
  });

  return new Promise((resoudre) => {
    const resultat = TestBed.runInInjectionContext(() =>
      authGuard({} as never, { url } as never),
    ) as Observable<boolean | UrlTree>;
    resultat.subscribe(resoudre);
  });
}

describe('authGuard', () => {
  it('laisse passer quand une session existe', async () => {
    expect(await garder(() => of({ compte: {} }))).toBe(true);
  });

  it("renvoie vers la connexion en gardant l'adresse demandée", async () => {
    const resultat = await garder(() => of(null));

    expect(TestBed.inject(Router).serializeUrl(resultat as UrlTree)).toBe(
      '/connexion?retour=%2Freferentiels%2Fbanque',
    );
  });

  it("renvoie aussi vers la connexion si l'API ne répond pas", async () => {
    expect(await garder(() => throwError(() => new Error('réseau')))).toBeInstanceOf(UrlTree);
  });
});

describe('retourSur', () => {
  it("n'accepte que des adresses internes", () => {
    expect(retourSur('/referentiels/grade')).toBe('/referentiels/grade');
    expect(retourSur('//site-externe.example')).toBe('/');
    expect(retourSur('https://site-externe.example')).toBe('/');
    expect(retourSur('/connexion')).toBe('/');
    expect(retourSur(undefined)).toBe('/');
  });
});
