import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import type { Passif } from '../../api/types-pigrb';
import { PassifPage } from './passif-page';
import { PassifsService } from './passifs.service';
import { passifFictif } from './passifs.fictifs';

function rendre(passif: Passif = passifFictif()) {
  const service = {
    lire: vi.fn(() => of(passif)),
    transition: vi.fn(() => of({ ...passifFictif(), montant_appele: 400, version: 4 })),
  };
  TestBed.configureTestingModule({
    imports: [PassifPage],
    providers: [provideRouter([]), { provide: PassifsService, useValue: service }],
  });
  const fixture = TestBed.createComponent(PassifPage);
  fixture.componentRef.setInput('uuid', 'p1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('PassifPage', () => {
  it('présente l’exposition et la raison d’un ratio non calculable', () => {
    const { element } = rendre();
    const chiffres = element.querySelector('.chiffres')?.textContent ?? '';
    expect(chiffres).toContain('1\u202f270');
    expect(chiffres).toContain('317,5');
    expect(chiffres).toContain('n.c.');
    expect(element.textContent).toContain('Aucune donnée retenue pour PIB_NOMINAL en 2026.');
    expect(element.querySelector('.historique')?.textContent).toContain('Appel enregistré');
    expect(bouton(element, 'Enregistrer un appel')).toBeDefined();
    expect(bouton(element, 'Réactiver')).toBeUndefined();
  });

  it('enregistre un appel avec montant et commentaire obligatoires', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Enregistrer un appel')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('commentaire');
    expect(service.transition).not.toHaveBeenCalled();

    saisir(element, '#p-montant', '400');
    saisir(element, '#p-commentaire', 'Deuxième appel fictif');
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'p1' }),
      'appeler',
      'Deuxième appel fictif',
      '400',
    );
    expect(element.querySelector('[role="status"]')?.textContent).toContain('400');
  });

  it('propose de recharger quand la version est dépassée', () => {
    const { fixture, element, service } = rendre();
    service.transition.mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: { status: 412, detail: 'La ressource a été modifiée entre-temps.' },
          }),
      ),
    );
    bouton(element, 'Éteindre')!.click();
    fixture.detectChanges();
    saisir(element, '#p-commentaire', 'Emprunt remboursé');
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('modifiée entre-temps');
    expect(bouton(element, 'Recharger le passif')).toBeDefined();
  });
});
