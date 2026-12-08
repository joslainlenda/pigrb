import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { sessionExpireeInterceptor } from './session-expiree.interceptor';
import { SessionService } from './session.service';

describe('sessionExpireeInterceptor', () => {
  let http: HttpTestingController;
  let client: HttpClient;
  let navigation: ReturnType<typeof vi.spyOn>;
  const oublier = vi.fn();

  beforeEach(() => {
    oublier.mockReset();
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([sessionExpireeInterceptor])),
        provideHttpClientTesting(),
        { provide: SessionService, useValue: { oublier } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    client = TestBed.inject(HttpClient);
    navigation = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
  });

  it('ramène à la connexion quand la session a été fermée côté serveur', () => {
    client.get('/api/v1/noyau/referentiels/grade').subscribe({ error: () => undefined });
    http
      .expectOne('/api/v1/noyau/referentiels/grade')
      .flush({ status: 401 }, { status: 401, statusText: 'Unauthorized' });

    expect(oublier).toHaveBeenCalled();
    expect(navigation).toHaveBeenCalledWith(['/connexion'], { queryParams: { retour: '/' } });
  });

  it('laisse la connexion gérer ses propres refus', () => {
    client.post('/api/v1/noyau/auth/connexion', {}).subscribe({ error: () => undefined });
    http
      .expectOne('/api/v1/noyau/auth/connexion')
      .flush({ status: 401 }, { status: 401, statusText: 'Unauthorized' });

    expect(oublier).not.toHaveBeenCalled();
    expect(navigation).not.toHaveBeenCalled();
  });
});
