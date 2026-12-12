import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { of, throwError } from 'rxjs';
import { SessionService } from '../auth/session.service';
import { MessagerieService } from './messagerie.service';
import { conversationFictive, correspondantFictif } from './messagerie.fictifs';
import { NouveauMessage, messageEnvoi } from './nouveau-message';

function rendre(ecrire = vi.fn(() => of(conversationFictive()))) {
  const service = {
    destinataires: vi.fn(() => of([correspondantFictif(2), correspondantFictif(3)])),
    ecrire,
  };
  TestBed.configureTestingModule({
    imports: [NouveauMessage],
    providers: [
      { provide: MessagerieService, useValue: service },
      {
        provide: SessionService,
        useValue: { compte: () => ({ agent: { nom_complet: 'FICTIF Moi' } }), photo: () => null },
      },
    ],
  });
  const fixture = TestBed.createComponent(NouveauMessage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('NouveauMessage', () => {
  it('cherche des destinataires, les ajoute en puces et envoie le message', async () => {
    vi.useFakeTimers();
    const { fixture, element, service } = rendre();
    const envoye = vi.fn();
    fixture.componentInstance.envoye.subscribe(envoye);

    saisir(element, '#destinataire', 'fic');
    vi.advanceTimersByTime(300);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
    expect(service.destinataires).toHaveBeenCalledWith('fic');
    element.querySelector<HTMLButtonElement>('.suggestions button')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.destinataires .puce-personne')?.textContent).toContain(
      'FICTIF Superviseur',
    );
    vi.useRealTimers();

    saisir(element, '#sujet', 'Réunion');
    saisir(element, '#corps', 'Rendez-vous à 10 heures.');
    Array.from(element.querySelectorAll<HTMLButtonElement>('button'))
      .find((b) => b.textContent?.includes('Envoyer'))!
      .click();
    fixture.detectChanges();

    expect(service.ecrire).toHaveBeenCalledWith(
      ['compte-2'],
      'Réunion',
      'Rendez-vous à 10 heures.',
      [],
    );
    expect(envoye).toHaveBeenCalled();
  });

  it('refuse d’envoyer sans destinataire', () => {
    const { fixture, element, service } = rendre();
    Array.from(element.querySelectorAll<HTMLButtonElement>('button'))
      .find((b) => b.textContent?.includes('Envoyer'))!
      .click();
    fixture.detectChanges();

    expect(service.ecrire).not.toHaveBeenCalled();
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('destinataire');
  });

  it('réunit les erreurs de validation de l’API', () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: { status: 422, title: 'x', type: 'x', erreurs: { corps: ['Écrivez le message.'] } },
    });
    expect(messageEnvoi(refus)).toBe('Écrivez le message.');
    expect(messageEnvoi(new HttpErrorResponse({ status: 429 }))).toContain('une minute');
    const { service } = rendre(vi.fn(() => throwError(() => refus)));
    expect(service.ecrire).not.toHaveBeenCalled();
  });
});
