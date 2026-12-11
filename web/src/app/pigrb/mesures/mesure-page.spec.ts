import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { SuiviSaisie } from '../../api/types-pigrb';
import { MesurePage } from './mesure-page';
import { MesureService, MesureVersionnee } from './mesure.service';
import { mesureFictive } from './mesures.fictifs';

function rendre(peutGerer = true, suivre?: () => Observable<MesureVersionnee>) {
  const service = {
    lire: vi.fn(() => of(mesureFictive(peutGerer))),
    suivre: vi.fn(suivre ?? (() => of(mesureFictive(peutGerer)))),
    ajouterJustificatif: vi.fn(() => of(mesureFictive(peutGerer).mesure)),
    retirerJustificatif: vi.fn(() => of(undefined)),
    lienJustificatif: vi.fn(() => of('https://exemple.invalid/fichier')),
  };
  TestBed.configureTestingModule({
    imports: [MesurePage],
    providers: [provideRouter([]), { provide: MesureService, useValue: service }],
  });
  const fixture = TestBed.createComponent(MesurePage);
  fixture.componentRef.setInput('uuid', 'm1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

describe('MesurePage', () => {
  it('présente l’exécution, le suivi et les justificatifs de la mesure', () => {
    const { element } = rendre();

    expect(element.querySelector('h1')?.textContent).toContain('Fonds de stabilisation fictif');
    expect(element.querySelector('.retour')?.textContent).toContain('Fiche RB-2026-0001');
    const cartes = element.querySelectorAll('.synthese__carte');
    expect(cartes[0].textContent).toContain('40 %');
    expect(cartes[1].textContent).toContain('100 Mds CDF exécutés sur 250 Mds CDF');
    expect(cartes[2].textContent).toContain('En retard');
    expect(element.querySelector('.historique')?.textContent).toContain('Premier versement');
    expect(bouton(element, 'Ouvrir')).toBeDefined();
    expect(element.querySelector('a[href="/mesures/m1/modifier"]')).not.toBeNull();
  });

  it('cache les actions à qui ne gère pas les mesures', () => {
    const { element } = rendre(false);
    expect(bouton(element, 'Point de suivi')).toBeUndefined();
    expect(bouton(element, 'Retirer')).toBeUndefined();
    expect(element.querySelector('a[href="/mesures/m1/modifier"]')).toBeNull();
  });

  it('enregistre un point de suivi sous If-Match, commentaire exigé', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Point de suivi')!.click();
    fixture.detectChanges();
    expect(element.querySelector<HTMLInputElement>('#s-avancement')!.value).toBe('40');

    bouton(element, 'Enregistrer le point')!.click();
    fixture.detectChanges();
    expect(service.suivre).not.toHaveBeenCalled();
    expect(element.textContent).toContain('commentaire (3 caractères au moins)');

    const statut = element.querySelector<HTMLSelectElement>('#s-statut')!;
    statut.value = 'REALISEE';
    statut.dispatchEvent(new Event('change'));
    const commentaire = element.querySelector<HTMLTextAreaElement>('#s-commentaire')!;
    commentaire.value = 'Fonds constitué (fictif).';
    commentaire.dispatchEvent(new Event('input'));
    bouton(element, 'Enregistrer le point')!.click();
    fixture.detectChanges();

    const [uuid, version, saisie] = service.suivre.mock.calls[0] as unknown as [
      string,
      string,
      SuiviSaisie,
    ];
    expect(uuid).toBe('m1');
    expect(version).toBe('"2"');
    expect(saisie).toMatchObject({ statut: 'REALISEE', avancement: 40, cout_execute: 100 });
    expect(element.querySelector('[role="status"]')?.textContent).toContain(
      'Point de suivi enregistré',
    );
  });

  it('propose de recharger quand la mesure a changé entre-temps', () => {
    const { fixture, element } = rendre(true, () =>
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: { detail: 'La ressource a été modifiée entre-temps.' },
          }),
      ),
    );
    bouton(element, 'Point de suivi')!.click();
    fixture.detectChanges();
    const commentaire = element.querySelector<HTMLTextAreaElement>('#s-commentaire')!;
    commentaire.value = 'Point fictif.';
    commentaire.dispatchEvent(new Event('input'));
    bouton(element, 'Enregistrer le point')!.click();
    fixture.detectChanges();
    expect(bouton(element, 'Recharger la mesure')).toBeDefined();
  });
});
