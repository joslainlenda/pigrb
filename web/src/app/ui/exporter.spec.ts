import { Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { Exporter } from './exporter';

@Component({
  imports: [Exporter],
  template: `
    <table #t>
      <thead>
        <tr>
          <th>Nom</th>
          <th>Valeur</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>A</td>
          <td>1</td>
        </tr>
      </tbody>
    </table>
    @if (avecCharger()) {
      <pg-exporter titre="Liste" [charger]="charger" />
    } @else {
      <pg-exporter titre="Tableau d'essai" [tableau]="t" />
    }
  `,
})
class Hote {
  readonly avecCharger = signal(false);
  readonly charger = vi.fn(() => of({ titre: 'Liste', colonnes: ['X'], lignes: [[1]] }));
}

function rendre(avecCharger = false) {
  TestBed.configureTestingModule({ imports: [Hote] });
  const fixture = TestBed.createComponent(Hote);
  fixture.componentInstance.avecCharger.set(avecCharger);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement };
}

function ouvrir(fixture: ReturnType<typeof rendre>['fixture'], element: HTMLElement): string[] {
  element.querySelector<HTMLButtonElement>('.exporter__bouton')!.click();
  fixture.detectChanges();
  return Array.from(element.querySelectorAll('.exporter__menu button')).map(
    (b) => b.textContent?.trim() ?? '',
  );
}

/** Intercepte l'enregistrement du fichier : contenu (URL d'objet) et nom (lien téléchargé). */
function intercepter() {
  const fichiers: Blob[] = [];
  const noms: string[] = [];
  vi.spyOn(URL, 'createObjectURL').mockImplementation((b) => {
    fichiers.push(b as Blob);
    return 'blob:essai';
  });
  vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
    this: HTMLAnchorElement,
  ) {
    noms.push(this.download);
  });
  return { fichiers, noms };
}

describe('Exporter', () => {
  afterEach(() => vi.restoreAllMocks());

  it('propose Excel et CSV pour un tableau, sans format image', () => {
    const { fixture, element } = rendre();
    expect(ouvrir(fixture, element)).toEqual(['Classeur Excel (.xlsx)', 'Texte CSV (.csv)']);
  });

  it('exporte le tableau affiché en CSV sous un nom daté', async () => {
    const { fichiers, noms } = intercepter();
    const { fixture, element } = rendre();
    ouvrir(fixture, element);
    element.querySelectorAll<HTMLButtonElement>('.exporter__menu button')[1].click();
    await fixture.whenStable();
    expect(noms).toHaveLength(1);
    const [fichier, nom] = [fichiers[0], noms[0]];
    expect(nom).toMatch(/^tableau-d-essai-\d{4}-\d{2}-\d{2}\.csv$/);
    expect(await fichier.text()).toContain('Nom;Valeur\r\nA;1');
    expect(element.querySelector('.exporter__menu')).toBeNull();
  });

  it('charge toute la liste quand une fonction de chargement est fournie', async () => {
    const { noms } = intercepter();
    const { fixture, element } = rendre(true);
    ouvrir(fixture, element);
    element.querySelectorAll<HTMLButtonElement>('.exporter__menu button')[0].click();
    await fixture.whenStable();
    expect(fixture.componentInstance.charger).toHaveBeenCalled();
    expect(noms[0]).toMatch(/\.xlsx$/);
  });
});
