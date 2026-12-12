import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { SessionService } from '../auth/session.service';
import { MessageriePage, dateCourte } from './messagerie-page';
import { MessagerieService } from './messagerie.service';
import { conversationFictive, listeConversationsFictive } from './messagerie.fictifs';

function rendre(uuid?: string) {
  const service = {
    nonLues: signal(1),
    lister: vi.fn(() =>
      of({ donnees: listeConversationsFictive(), meta: { page: 1, par_page: 30, total: 2 } }),
    ),
    lire: vi.fn(() => of(conversationFictive())),
    repondre: vi.fn(() => of(conversationFictive())),
    archiver: vi.fn(() => of({ ...conversationFictive(), archivee: true })),
    lienPieceJointe: vi.fn(() => of({ url: '/fichier', expire_le: '' })),
    actualiserNonLues: vi.fn(),
    destinataires: vi.fn(() => of([])),
  };
  TestBed.configureTestingModule({
    imports: [MessageriePage],
    providers: [
      provideRouter([]),
      { provide: MessagerieService, useValue: service },
      { provide: SessionService, useValue: { compte: () => null, photo: () => null } },
    ],
  });
  const fixture = TestBed.createComponent(MessageriePage);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('MessageriePage', () => {
  it('liste les conversations, en gras celles qui ont des messages non lus', () => {
    const { element } = rendre();
    const apercus = element.querySelectorAll('.apercu');

    expect(apercus.length).toBe(2);
    expect(apercus[0].classList).toContain('apercu--non-lu');
    expect(apercus[0].querySelector('.apercu__pastille')?.textContent?.trim()).toBe('2');
    expect(apercus[1].textContent).toContain('FICTIF Saisie, FICTIF Gestionnaire');
    expect(apercus[1].textContent).toContain('Vous : La réunion est déplacée');
    expect(element.querySelector('.fil__vide')?.textContent).toContain(
      'Choisissez une conversation',
    );
  });

  it('change de boîte', () => {
    const { fixture, element, service } = rendre();
    Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]'))
      .find((b) => b.textContent?.includes('Archivées'))!
      .click();
    fixture.detectChanges();

    expect(service.lister).toHaveBeenLastCalledWith('archivees', '', 1);
  });

  it('ouvre le fil, avec les pièces jointes en quarantaine non ouvrables', () => {
    const { element, service } = rendre('conv-1');

    expect(service.lire).toHaveBeenCalledWith('conv-1');
    const bulles = element.querySelectorAll('.bulle');
    expect(bulles.length).toBe(2);
    expect(bulles[0].classList).toContain('bulle--moi');
    expect(bulles[0].querySelector('.bulle__texte')?.textContent).toContain(
      'Bonjour,\nPouvez-vous',
    );
    const pieces = bulles[1].querySelectorAll<HTMLButtonElement>('.piece-recue');
    expect(pieces[0].disabled).toBe(false);
    expect(pieces[1].disabled).toBe(true);
    expect(pieces[1].textContent).toContain('Analyse antivirus');
  });

  it('exige un texte avant de répondre, puis envoie la réponse', () => {
    const { fixture, element, service } = rendre('conv-1');
    const bouton = element.querySelector<HTMLButtonElement>('.fil__reponse button[type="submit"]')!;

    bouton.click();
    fixture.detectChanges();
    expect(service.repondre).not.toHaveBeenCalled();
    expect(element.querySelector('.fil__reponse [role="alert"]')?.textContent).toContain('Écrivez');

    const champ = element.querySelector<HTMLTextAreaElement>('#reponse')!;
    champ.value = 'Bien reçu, je regarde.';
    champ.dispatchEvent(new Event('input'));
    bouton.click();
    fixture.detectChanges();
    expect(service.repondre).toHaveBeenCalledWith('conv-1', 'Bien reçu, je regarde.', []);
  });

  it("donne l'heure pour aujourd'hui et le jour sinon", () => {
    const maintenant = new Date('2026-12-12T12:00:00Z');
    expect(dateCourte('2026-12-12T08:15:00Z', maintenant)).toBe('09:15');
    expect(dateCourte('2026-12-10T08:15:00Z', maintenant)).toBe('10 déc.');
  });
});
