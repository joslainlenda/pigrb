import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { DemandeResume } from '../../api/types';
import { DemandesPage } from './demandes-page';
import { DemandesService } from './demandes.service';

const ANCIENNE: DemandeResume = {
  uuid: 'd1',
  numero_suivi: 'DE-2026-AAAA-BBBB',
  statut: 'EN_ATTENTE',
  nom_complet: 'MBUYI TSHALA Grâce',
  matricule: '1 234 567',
  bureau: { code: 'BUR-RB-MACRO' },
  soumise_le: new Date(Date.now() - 12 * 86_400_000).toISOString(),
  doublons_potentiels: 2,
};
const RECENTE: DemandeResume = {
  uuid: 'd2',
  numero_suivi: 'DE-2026-CCCC-DDDD',
  statut: 'ACCEPTEE',
  nom_complet: 'ILUNGA KASONGO Paul',
  matricule: null,
  bureau: { code: 'BUR-SR-PRIM' },
  soumise_le: new Date().toISOString(),
  doublons_potentiels: 0,
};

function rendre() {
  const service = {
    lister: vi.fn(() =>
      of({ donnees: [ANCIENNE, RECENTE], meta: { page: 1, par_page: 25, total: 2 } }),
    ),
  };
  TestBed.configureTestingModule({
    imports: [DemandesPage],
    providers: [provideRouter([]), { provide: DemandesService, useValue: service }],
  });
  const fixture = TestBed.createComponent(DemandesPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('DemandesPage', () => {
  it('affiche les demandes, le retard au-delà de 10 jours et les doublons', () => {
    const { element } = rendre();
    const lignes = element.querySelectorAll('tbody tr');

    expect(lignes).toHaveLength(2);
    expect(lignes[0].textContent).toContain('MBUYI TSHALA Grâce');
    expect(lignes[0].querySelector('.retard')?.textContent?.trim()).toBe('12 j');
    expect(lignes[0].querySelector('.doublons')?.textContent).toContain('2');
    expect(lignes[0].querySelector('.statut')?.textContent?.trim()).toBe('En attente');
    expect(lignes[1].querySelector('.retard')).toBeNull();
    expect(lignes[1].textContent).toContain('N.U');
    expect(lignes[1].querySelector('a')?.getAttribute('href')).toBe('/demandes/d2');
  });

  it('filtre par statut et trie', () => {
    const { fixture, element, service } = rendre();
    element.querySelector<HTMLButtonElement>('[aria-controls="menu-filtres"]')!.click();
    fixture.detectChanges();

    const statut = element.querySelector<HTMLSelectElement>('#menu-filtres select')!;
    statut.value = 'A_COMPLETER';
    statut.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    const tri = element.querySelector<HTMLSelectElement>('select.tri')!;
    tri.value = 'nom';
    tri.dispatchEvent(new Event('change'));
    fixture.detectChanges();

    expect(service.lister).toHaveBeenLastCalledWith(
      expect.objectContaining({ statut: 'A_COMPLETER', tri: 'nom', page: 1 }),
    );
  });
});
