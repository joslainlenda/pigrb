import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { FicheRisqueResume } from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { NOMENCLATURE } from './registre.fictifs';
import { RegistreService } from './registre.service';
import { RisquesPage } from './risques-page';

const FICHE: FicheRisqueResume = {
  uuid: 'f1',
  reference: 'RB-2026-0007',
  intitule: 'Baisse des cours du cuivre',
  famille: { code: 'R2', libelle: 'Risques liés aux recettes' },
  categorie: { code: 'R2_MINIERES', libelle: 'Recettes minières' },
  structure: { uuid: 'b1', code: 'BUR-RB-MACRO', libelle: 'Bureau risques macro-économiques' },
  horizon_temporel: 3,
  date_identification: '2026-11-18',
  statut_risque: 'ACTIF',
  statut_circuit: 'VALIDE_TECHNIQUE',
  auteur: 'FICTIF Analyste',
  cree_le: '2026-11-18T09:12:00Z',
};

function rendre(permissions = ['pigrb.risque.consulter', 'pigrb.risque.saisir']) {
  const service = {
    nomenclature: vi.fn(() => of(NOMENCLATURE)),
    lister: vi.fn(() => of({ donnees: [FICHE], meta: { page: 1, par_page: 25, total: 1 } })),
  };
  TestBed.configureTestingModule({
    imports: [RisquesPage],
    providers: [
      provideRouter([]),
      { provide: RegistreService, useValue: service },
      { provide: SessionService, useValue: { possede: (p: string) => permissions.includes(p) } },
    ],
  });
  const fixture = TestBed.createComponent(RisquesPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function choisir(select: HTMLSelectElement, valeur: string): void {
  select.value = valeur;
  select.dispatchEvent(new Event('change'));
}

describe('RisquesPage', () => {
  it('affiche les fiches avec leur statut dans le circuit', () => {
    const { element } = rendre();
    const lignes = element.querySelectorAll('tbody tr');

    expect(lignes).toHaveLength(1);
    expect(lignes[0].textContent).toContain('RB-2026-0007');
    expect(lignes[0].textContent).toContain('Recettes minières');
    expect(lignes[0].textContent).toContain('3 ans');
    expect(lignes[0].querySelector('.statut')?.textContent?.trim()).toBe('Validée (technique)');
    expect(lignes[0].querySelector('a')?.getAttribute('href')).toBe('/risques/f1');
    expect(element.querySelector('a[href="/risques/nouveau"]')).not.toBeNull();
  });

  it('masque la création sans permission de saisie', () => {
    const { element } = rendre(['pigrb.risque.consulter']);
    expect(element.querySelector('a[href="/risques/nouveau"]')).toBeNull();
  });

  it('filtre par famille, catégorie de cette famille, statut et mes fiches', () => {
    const { fixture, element, service } = rendre();
    element.querySelector<HTMLButtonElement>('[aria-controls="menu-filtres"]')!.click();
    fixture.detectChanges();

    choisir(element.querySelector<HTMLSelectElement>('#menu-filtres select')!, 'R1');
    fixture.detectChanges();
    const selects = element.querySelectorAll<HTMLSelectElement>('#menu-filtres select');
    const categories = Array.from(selects[1].options).map((o) => o.value);
    expect(categories).toEqual(['', 'R1_CROISSANCE', 'R1_INFLATION']);
    choisir(selects[1], 'R1_INFLATION');
    choisir(selects[2], 'SOUMIS');
    const mesFiches = element.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
    mesFiches.click();
    fixture.detectChanges();

    expect(service.lister).toHaveBeenLastCalledWith(
      expect.objectContaining({
        famille: 'R1',
        categorie: 'R1_INFLATION',
        statut_circuit: 'SOUMIS',
        mes_fiches: true,
        page: 1,
      }),
    );
  });

  it('reprend le statut du circuit passé dans l’URL', () => {
    const { fixture, service } = rendre();
    fixture.componentRef.setInput('statut', 'SOUMIS');
    fixture.detectChanges();
    expect(service.lister).toHaveBeenLastCalledWith(
      expect.objectContaining({ statut_circuit: 'SOUMIS' }),
    );
  });
});
