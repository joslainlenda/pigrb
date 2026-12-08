import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { of } from 'rxjs';
import { ComptesService } from './comptes.service';
import { CreationCompte, messageCreation } from './creation-compte';

describe('CreationCompte', () => {
  it('cherche les agents actifs sans compte et crée le compte choisi', async () => {
    vi.useFakeTimers();
    const service = {
      agentsSansCompte: vi.fn(() =>
        of({
          donnees: [
            {
              uuid: 'ag1',
              nom_complet: 'NGOY Ruth',
              matricule: '765 432',
              grade: 'ATA1',
              bureau: { code: 'BUR-SR-SEC' },
            },
          ],
          meta: {},
        }),
      ),
      creer: vi.fn(() => of({ uuid: 'c1', identifiant: '765432' })),
    };
    TestBed.configureTestingModule({
      imports: [CreationCompte],
      providers: [{ provide: ComptesService, useValue: service }],
    });
    const fixture = TestBed.createComponent(CreationCompte);
    const cree = vi.fn();
    fixture.componentInstance.cree.subscribe(cree);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    const champ = element.querySelector<HTMLInputElement>('#recherche-agent')!;
    champ.value = 'ngoy';
    champ.dispatchEvent(new Event('input'));
    vi.advanceTimersByTime(300);
    vi.useRealTimers();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(service.agentsSansCompte).toHaveBeenCalledWith('ngoy');
    expect(element.textContent).toContain('NGOY Ruth');

    element.querySelector<HTMLButtonElement>('.candidats button')!.click();

    expect(service.creer).toHaveBeenCalledWith('ag1');
    expect(cree).toHaveBeenCalledWith({ uuid: 'c1', identifiant: '765432' });
  });

  it("explique les refus de l'API", () => {
    const refus = (status: number, error: object = {}) =>
      messageCreation(new HttpErrorResponse({ status, error }));

    expect(refus(409, { status: 409, detail: "L'agent a déjà un compte." })).toBe(
      "L'agent a déjà un compte.",
    );
    expect(
      refus(422, {
        status: 422,
        erreurs: { agent_uuid: ["L'agent n'a pas d'adresse électronique."] },
      }),
    ).toContain('adresse électronique');
    expect(refus(404)).toContain('périmètre');
  });
});
