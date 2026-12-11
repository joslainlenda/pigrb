import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { DonneesPage, valeurNumerique } from './donnees-page';
import { DonneesService } from './donnees.service';
import {
  celluleArbitree,
  celluleFictive,
  indicateursFictifs,
  tableauFictif,
} from './donnees.fictifs';

function rendre(peutArbitrer = true) {
  const service = {
    tableau: vi.fn(() => of(tableauFictif(peutArbitrer))),
    cellule: vi.fn(() => of(celluleFictive(peutArbitrer))),
    arbitrer: vi.fn(() => of(celluleArbitree())),
    indicateurs: vi.fn(() => of(indicateursFictifs())),
  };
  TestBed.configureTestingModule({
    imports: [DonneesPage],
    providers: [provideRouter([]), { provide: DonneesService, useValue: service }],
  });
  const fixture = TestBed.createComponent(DonneesPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

describe('DonneesPage', () => {
  it('affiche le tableau des données retenues et signale les cellules à arbitrer', () => {
    const { element } = rendre();
    const texte = element.querySelector('.tableau-donnees')?.textContent ?? '';
    expect(texte).toContain('PIB nominal');
    expect(texte).toContain('168');
    expect(texte).toContain('À arbitrer');
    expect(element.querySelector('.onglets-statut__compte--alerte')?.textContent).toContain(
      '1 à arbitrer',
    );
    // Une donnée absente reste un tiret, jamais un zéro.
    expect(element.querySelector('.vide')?.textContent).toBe('—');
  });

  it('exige un choix et une justification avant d’arbitrer', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'À arbitrer')!.click();
    fixture.detectChanges();
    expect(service.cellule).toHaveBeenCalledWith('PIB_NOMINAL', '2025');
    expect(element.querySelector('.candidates')?.textContent).toContain(
      'Fonds monétaire international',
    );

    bouton(element, 'Retenir cette valeur')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('Choisissez la valeur à retenir');

    element.querySelectorAll<HTMLInputElement>('input[type="radio"]')[1].click();
    const champ = element.querySelector<HTMLTextAreaElement>('#d-justification')!;
    champ.value = 'Série la plus récente.';
    champ.dispatchEvent(new Event('input'));
    bouton(element, 'Retenir cette valeur')!.click();
    fixture.detectChanges();
    expect(service.arbitrer).toHaveBeenCalledWith(
      'PIB_NOMINAL',
      '2025',
      'o2',
      'Série la plus récente.',
    );
    expect(element.querySelector('.message--succes')?.textContent).toContain('Valeur retenue');
    expect(service.tableau).toHaveBeenCalledTimes(2);
  });

  it('montre les sources sans arbitrage à qui ne valide pas', () => {
    const { fixture, element } = rendre(false);
    bouton(element, 'À arbitrer')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.candidates')).not.toBeNull();
    expect(element.querySelector('input[type="radio"]')).toBeNull();
    expect(bouton(element, 'Retenir cette valeur')).toBeUndefined();
  });

  it('présente les indicateurs, « n.c. » avec la raison quand ils ne sont pas calculables', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Indicateurs dérivés')!.click();
    fixture.detectChanges();
    expect(service.indicateurs).toHaveBeenCalled();
    const texte = element.querySelector('.tableau-donnees')?.textContent ?? '';
    expect(texte).toContain('Croissance du PIB réel');
    expect(texte).toContain('5,69');
    expect(element.querySelector('.non-calculable')?.getAttribute('title')).toContain('à arbitrer');
  });

  it('ne convertit jamais un indicateur non calculable en zéro', () => {
    expect(valeurNumerique(undefined)).toBeNull();
    expect(
      valeurNumerique({ valeur: null, statut: 'NON_CALCULABLE', raison: 'x', formule: 'f' }),
    ).toBeNull();
    expect(valeurNumerique({ valeur: '5.69', statut: 'CALCULE', raison: null, formule: 'f' })).toBe(
      5.69,
    );
  });
});
