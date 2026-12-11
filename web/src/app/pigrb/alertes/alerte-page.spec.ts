import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { Alerte } from '../../api/types-pigrb';
import { AlertePage } from './alerte-page';
import { AlerteService } from './alerte.service';
import { alerteFictive } from './alertes.fictifs';

function rendre(actions?: Alerte['actions'], transition?: () => Observable<Alerte>) {
  const service = {
    lire: vi.fn(() => of(alerteFictive(actions))),
    transition: vi.fn(
      transition ??
        (() =>
          of({
            ...alerteFictive(['resoudre', 'ignorer']),
            statut: 'PRISE_EN_CHARGE' as const,
            version: 2,
          })),
    ),
  };
  TestBed.configureTestingModule({
    imports: [AlertePage],
    providers: [provideRouter([]), { provide: AlerteService, useValue: service }],
  });
  const fixture = TestBed.createComponent(AlertePage);
  fixture.componentRef.setInput('uuid', 'a1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

function saisir(element: HTMLElement, texte: string): void {
  const champ = element.querySelector<HTMLTextAreaElement>('#a-commentaire')!;
  champ.value = texte;
  champ.dispatchEvent(new Event('input'));
}

describe('AlertePage', () => {
  it('présente la situation relevée, le risque et l’historique', () => {
    const { element } = rendre();
    expect(element.querySelector('h1')?.textContent).toContain('Risque de criticité critique');
    expect(element.querySelector('h1')?.textContent).toContain('Nouvelle');
    expect(element.textContent).toContain('score 20 sur 25');
    expect(element.querySelector('a[href="/risques/f2"]')).not.toBeNull();
    expect(element.querySelector('a[href="/evaluations/e2"]')).not.toBeNull();
    expect(element.querySelector('.historique')?.textContent).toContain('contrôle automatique');
  });

  it('n’offre aucune action à qui ne traite pas les alertes', () => {
    const { element } = rendre([]);
    expect(bouton(element, 'Prendre en charge')).toBeUndefined();
    expect(bouton(element, 'Résoudre')).toBeUndefined();
  });

  it('prend en charge sans commentaire et exige un motif pour résoudre', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Prendre en charge')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'a1', version: 1 }),
      'prendre_en_charge',
      '',
    );
    expect(element.querySelector('.message--succes')?.textContent).toContain('prise en charge');

    bouton(element, 'Résoudre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledTimes(1);
    expect(element.textContent).toContain('Le commentaire est obligatoire');

    saisir(element, 'Couverture décidée (fictif).');
    bouton(element, 'Confirmer')!.click();
    expect(service.transition).toHaveBeenLastCalledWith(
      expect.objectContaining({ version: 2 }),
      'resoudre',
      'Couverture décidée (fictif).',
    );
  });

  it('propose de recharger quand l’alerte a changé entre-temps', () => {
    const { fixture, element } = rendre(undefined, () =>
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: { title: 'Version dépassée', status: 412, detail: 'L’alerte a été modifiée.' },
          }),
      ),
    );
    bouton(element, 'Ignorer')!.click();
    fixture.detectChanges();
    saisir(element, 'Situation connue (fictif).');
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.message--erreur')?.textContent).toContain('modifiée');
    expect(bouton(element, 'Recharger')).toBeDefined();
  });
});
