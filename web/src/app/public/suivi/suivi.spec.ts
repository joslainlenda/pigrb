import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import { DemandePubliqueService } from '../enregistrement/demande-publique.service';
import { Suivi } from './suivi';

function rendre(reponse: () => Observable<unknown>) {
  const service = { suivre: vi.fn(reponse) };
  TestBed.configureTestingModule({
    imports: [Suivi],
    providers: [provideRouter([]), { provide: DemandePubliqueService, useValue: service }],
  });
  const fixture = TestBed.createComponent(Suivi);
  fixture.detectChanges();
  const element = fixture.nativeElement as HTMLElement;
  const saisir = (id: string, valeur: string) => {
    const champ = element.querySelector<HTMLInputElement>(`#${id}`)!;
    champ.value = valeur;
    champ.dispatchEvent(new Event('input'));
  };
  saisir('numero', 'DE-2026-AB2C-3DEF');
  saisir('naissance', '1990-04-12');
  element.querySelector('form')!.dispatchEvent(new Event('submit'));
  fixture.detectChanges();
  return { element, service };
}

describe('Suivi', () => {
  it('affiche le statut et le motif', () => {
    const { element, service } = rendre(() =>
      of({
        statut: 'A_COMPLETER',
        motif: 'Référence illisible.',
        mis_a_jour_le: '2026-12-08T09:30:00Z',
      }),
    );

    expect(service.suivre).toHaveBeenCalledWith('DE-2026-AB2C-3DEF', '1990-04-12');
    const resultat = element.querySelector('[role="status"]')!.textContent;
    expect(resultat).toContain('À compléter');
    expect(resultat).toContain('Référence illisible.');
    expect(resultat).toContain('10:30');
  });

  it('dit simplement que rien ne correspond', () => {
    const { element } = rendre(() => throwError(() => new HttpErrorResponse({ status: 404 })));

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'Aucune demande ne correspond',
    );
  });
});
