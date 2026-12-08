import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ReferentielsService } from './referentiels.service';

describe('ReferentielsService', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it("interroge l'opération du contrat pour le référentiel demandé", () => {
    let codes: string[] = [];
    TestBed.inject(ReferentielsService).valeurs('grade').subscribe((v) => (codes = v.map((x) => x.code)));

    const requete = http.expectOne('/api/v1/noyau/referentiels/grade');
    expect(requete.request.method).toBe('GET');
    requete.flush([{ code: 'DIRECTEUR', libelle: 'Directeur' }]);

    expect(codes).toEqual(['DIRECTEUR']);
  });
});
