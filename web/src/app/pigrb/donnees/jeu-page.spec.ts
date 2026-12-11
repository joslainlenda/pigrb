import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import type { JeuDonnees } from '../../api/types-pigrb';
import { JeuPage } from './jeu-page';
import { DonneesService } from './donnees.service';
import { catalogueFictif, jeuFictif } from './donnees.fictifs';

function rendre(jeu: JeuDonnees = jeuFictif()) {
  const service = {
    lireJeu: vi.fn(() => of(jeu)),
    catalogue: vi.fn(() => of(catalogueFictif())),
    transition: vi.fn(() => of({ ...jeuFictif('SOUMIS', []), version: 2 })),
    modifierJeu: vi.fn(() => of({ ...jeuFictif(), nombre_observations: 3, version: 2 })),
    importer: vi.fn(() => of(jeuFictif())),
    supprimerJeu: vi.fn(() => of(undefined)),
  };
  TestBed.configureTestingModule({
    imports: [JeuPage],
    providers: [provideRouter([]), { provide: DonneesService, useValue: service }],
  });
  const fixture = TestBed.createComponent(JeuPage);
  fixture.componentRef.setInput('uuid', 'j1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

describe('JeuPage', () => {
  it('présente les valeurs, le rapport d’import et l’historique', () => {
    const { element } = rendre();
    expect(element.querySelector('h1')?.textContent).toContain('JD-2026-0001');
    expect(element.textContent).toContain('PIB nominal (Mds CDF)');
    expect(element.querySelector('.rapport')?.textContent).toContain('TAUX_INCONNU');
    expect(element.querySelector('.historique')).not.toBeNull();
  });

  it('soumet le brouillon sous la version lue', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Soumettre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'j1' }),
      'soumettre',
      '',
    );
    expect(element.querySelector('.message--succes')?.textContent).toContain('soumis');
    expect(bouton(element, 'Soumettre')).toBeUndefined();
  });

  it('exige un motif pour rejeter', () => {
    const { fixture, element, service } = rendre(jeuFictif('SOUMIS', ['valider', 'rejeter']));
    expect(bouton(element, 'Modifier les valeurs')).toBeUndefined();
    bouton(element, 'Rejeter')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Le motif du rejet est obligatoire');
  });

  it('modifie les valeurs en renvoyant la liste complète', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Modifier les valeurs')!.click();
    fixture.detectChanges();
    const avant = element.querySelectorAll('.observations tbody tr').length;
    bouton(element, 'Ajouter une ligne')!.click();
    fixture.detectChanges();
    expect(element.querySelectorAll('.observations tbody tr').length).toBe(avant + 1);

    // La nouvelle ligne n'a pas de valeur : l'envoi est refusé.
    bouton(element, 'Enregistrer les valeurs')!.click();
    fixture.detectChanges();
    expect(service.modifierJeu).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Chaque ligne doit indiquer');

    const valeurs = element.querySelectorAll<HTMLInputElement>('.observations td.nombre input');
    const derniere = valeurs[valeurs.length - 1];
    derniere.value = '1 234,5';
    derniere.dispatchEvent(new Event('input'));
    bouton(element, 'Enregistrer les valeurs')!.click();
    fixture.detectChanges();
    const [, modification] = service.modifierJeu.mock.calls[0] as unknown as [
      JeuDonnees,
      { observations: { valeur: string }[] },
    ];
    expect(modification.observations).toHaveLength(avant + 1);
    expect(modification.observations.at(-1)?.valeur).toBe('1 234,5');
    expect(element.querySelector('.message--succes')?.textContent).toContain('3 valeur(s)');
  });

  it('signale un conflit de version et propose de recharger', () => {
    const { fixture, element, service } = rendre();
    service.transition.mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: { status: 412, title: 'Conflit', detail: 'Le jeu a été modifié entre-temps.' },
          }),
      ),
    );
    bouton(element, 'Soumettre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('modifié entre-temps');
    expect(bouton(element, 'Recharger le jeu')).toBeDefined();
  });
});
