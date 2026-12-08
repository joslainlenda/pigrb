import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { SessionService } from './session.service';

const SESSION = {
  compte: { uuid: 'c1', identifiant: '1234567', statut: 'ACTIF' as const },
  permissions: [{ code: 'noyau.agent.consulter', perimetres: ['s1'] }],
};

describe('SessionService', () => {
  let http: HttpTestingController;
  let service: SessionService;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    service = TestBed.inject(SessionService);
  });

  afterEach(() => http.verify());

  it('obtient le cookie XSRF avant de se connecter, puis garde la session', () => {
    service.connecter('1 234 567', 'MonSecret2026').subscribe();

    http.expectOne('/sanctum/csrf-cookie').flush(null, { status: 204, statusText: 'No Content' });
    const connexion = http.expectOne('/api/v1/noyau/auth/connexion');
    expect(connexion.request.method).toBe('POST');
    expect(connexion.request.body).toEqual({
      identifiant: '1 234 567',
      mot_de_passe: 'MonSecret2026',
    });
    connexion.flush(SESSION);

    expect(service.connecte()).toBe(true);
    expect(service.possede('noyau.agent.consulter')).toBe(true);
    expect(service.possede('noyau.compte.gerer')).toBe(false);
  });

  it('considère un 401 sur /auth/moi comme une absence de session, et ne redemande pas', () => {
    let resultat: unknown = 'non défini';
    service.verifier().subscribe((s) => (resultat = s));
    http
      .expectOne('/api/v1/noyau/auth/moi')
      .flush({ status: 401 }, { status: 401, statusText: 'Unauthorized' });

    expect(resultat).toBeNull();
    service.verifier().subscribe();
    http.expectNone('/api/v1/noyau/auth/moi');
  });

  it('oublie la session à la déconnexion, même si le serveur ne répond pas', () => {
    service.connecter('1234567', 'x').subscribe();
    http.expectOne('/sanctum/csrf-cookie').flush(null);
    http.expectOne('/api/v1/noyau/auth/connexion').flush(SESSION);

    service.deconnecter().subscribe();
    http
      .expectOne('/api/v1/noyau/auth/deconnexion')
      .flush(null, { status: 500, statusText: 'Erreur' });

    expect(service.connecte()).toBe(false);
  });

  it('active un compte après avoir obtenu le cookie XSRF', () => {
    let fini = false;
    service.activer('jeton-recu', 'MonSecret2026').subscribe(() => (fini = true));

    http.expectOne('/sanctum/csrf-cookie').flush(null);
    const activation = http.expectOne('/api/v1/noyau/auth/activation');
    expect(activation.request.body).toEqual({ jeton: 'jeton-recu', mot_de_passe: 'MonSecret2026' });
    activation.flush(null, { status: 204, statusText: 'No Content' });

    expect(fini).toBe(true);
  });
});
