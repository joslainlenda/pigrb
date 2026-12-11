import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import type { Structure } from '../../api/types';
import { StructuresPage } from './structures-page';
import { StructuresService } from './structures.service';

const ARBRE: Structure = {
  uuid: 'deamb',
  code: 'DEAMB',
  libelle: 'Direction',
  actif: true,
  effectif: 2,
  enfants: [
    {
      uuid: 'div-rb',
      code: 'DIV-RB',
      libelle: 'Risques Budgétaires',
      actif: true,
      effectif: 1,
      responsable: { uuid: 'a1', nom_complet: 'FICTIF Chef' },
      apercu_agents: [{ uuid: 'a1', nom_complet: 'FICTIF Chef', photo_url: null }],
      enfants: [
        {
          uuid: 'b1',
          code: 'BUR-RB-MACRO',
          libelle: 'Bureau macro',
          actif: true,
          effectif: 5,
          apercu_agents: [
            { uuid: 'a2', nom_complet: 'FICTIVE Analyste', photo_url: '/photo-a2' },
            { uuid: 'a3', nom_complet: 'FICTIF Attaché', photo_url: null },
          ],
          enfants: [],
        },
        {
          uuid: 'b2',
          code: 'BUR-RB-SPEC',
          libelle: 'Bureau spécifique',
          actif: true,
          effectif: 3,
          enfants: [],
        },
      ],
    },
    {
      uuid: 'div-sr',
      code: 'DIV-SR',
      libelle: 'Sources des Recettes',
      actif: true,
      effectif: 0,
      enfants: [
        {
          uuid: 'b3',
          code: 'BUR-SR-PRIM',
          libelle: 'Secteur primaire',
          actif: true,
          effectif: 4,
          apercu_agents: Array.from({ length: 7 }, (_, i) => ({
            uuid: `p${i}`,
            nom_complet: `FICTIF Agent ${i + 1}`,
            photo_url: null,
          })),
          enfants: [],
        },
      ],
    },
  ],
};

function rendre() {
  const service = { arbre: vi.fn(() => of(ARBRE)) };
  TestBed.configureTestingModule({
    imports: [StructuresPage],
    providers: [{ provide: StructuresService, useValue: service }],
  });
  const fixture = TestBed.createComponent(StructuresPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('StructuresPage', () => {
  it('liste les divisions avec leurs bureaux, la pile des agents et les effectifs', () => {
    const { element } = rendre();
    const codes = Array.from(element.querySelectorAll('tbody tr td:first-child')).map((c) =>
      c.textContent?.trim(),
    );

    expect(codes).toEqual([
      'DEAMB',
      'DIV-RB',
      'BUR-RB-MACRO',
      'BUR-RB-SPEC',
      'DIV-SR',
      'BUR-SR-PRIM',
    ]);
    const division = element.querySelectorAll('tr.ligne-division')[0];
    // Agents de la division puis de ses bureaux, et le reste de l'effectif (9 - 3).
    const photos = Array.from(division.querySelectorAll<HTMLImageElement>('.pile__photo'));
    expect(photos.map((p) => p.title)).toEqual([
      'FICTIF Chef',
      'FICTIVE Analyste',
      'FICTIF Attaché',
    ]);
    expect(photos[1].getAttribute('src')).toBe('/photo-a2');
    expect(photos[0].getAttribute('src')).toBe('/images/avatar-defaut.png');
    expect(division.querySelector('.pile__reste')?.textContent?.trim()).toBe('+6');
    expect(division.querySelector('.nombre')?.textContent?.trim()).toBe('9');
    expect(element.querySelector('pg-chiffres')?.textContent).toContain('15');
  });

  it('limite la pile à 5 photos sur les lignes de bureau, pas sur celles des divisions', () => {
    const { element } = rendre();
    const ligne = (code: string) =>
      Array.from(element.querySelectorAll('tbody tr')).find(
        (tr) => tr.querySelector('td')?.textContent?.trim() === code,
      )!;

    expect(ligne('BUR-SR-PRIM').querySelectorAll('.pile__photo')).toHaveLength(5);
    expect(ligne('DIV-SR').querySelectorAll('.pile__photo')).toHaveLength(7);
  });

  it('replie une division et filtre par recherche', () => {
    const { fixture, element, service } = rendre();
    element.querySelector<HTMLButtonElement>('.deplier')!.click();
    fixture.detectChanges();
    expect(element.textContent).not.toContain('BUR-RB-MACRO');

    const recherche = element.querySelector<HTMLInputElement>('input[type="search"]')!;
    recherche.value = 'primaire';
    recherche.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    expect(element.querySelectorAll('tr.ligne-bureau')).toHaveLength(1);

    const fermees = element.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
    fermees.click();
    fixture.detectChanges();
    expect(service.arbre).toHaveBeenLastCalledWith(true);
  });
});
