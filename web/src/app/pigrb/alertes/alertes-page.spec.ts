import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { AlerteService, FiltresAlertes } from './alerte.service';
import { AlertesPage } from './alertes-page';
import { listeAlertesFictive, reglesFictives } from './alertes.fictifs';

function rendre(peutControler = false, entrees: Record<string, string> = {}) {
  const service = {
    lister: vi.fn((_f: FiltresAlertes) => of(listeAlertesFictive(peutControler))),
    regles: vi.fn(() => of(reglesFictives())),
    controler: vi.fn(() => of({ regles: 7, detectees: 3, nouvelles: 1, critiques: 1, levees: 0 })),
  };
  TestBed.configureTestingModule({
    imports: [AlertesPage],
    providers: [provideRouter([]), { provide: AlerteService, useValue: service }],
  });
  const fixture = TestBed.createComponent(AlertesPage);
  for (const [cle, valeur] of Object.entries(entrees)) {
    fixture.componentRef.setInput(cle, valeur);
  }
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

function dernierFiltre(service: ReturnType<typeof rendre>['service']): FiltresAlertes {
  return service.lister.mock.calls.at(-1)![0];
}

describe('AlertesPage', () => {
  it('liste les alertes ouvertes avec leur niveau, leur risque et leur statut', () => {
    const { element, service } = rendre();

    expect(dernierFiltre(service).statut).toBe('OUVERTES');
    const lignes = element.querySelectorAll('tbody tr');
    expect(lignes).toHaveLength(2);
    expect(lignes[0].textContent).toContain('Critique');
    expect(lignes[0].textContent).toContain('RB-2026-0002');
    expect(lignes[0].textContent).toContain('20 points');
    expect(lignes[1].textContent).not.toContain('seuil');
    expect(lignes[1].textContent).toContain('Suivie par KABONGO Marie (fictif)');
    expect(element.querySelector('a[href="/alertes/a1"]')).not.toBeNull();
    // Compteurs : ouvertes = nouvelles + prises en charge ; toutes = somme.
    expect(bouton(element, 'Ouvertes')!.textContent).toContain('2');
    expect(bouton(element, 'Toutes')!.textContent).toContain('7');
    expect(bouton(element, 'Lancer un contrôle')).toBeUndefined();
  });

  it('reprend le statut et la fiche de l’adresse, et change d’onglet', () => {
    const { fixture, element, service } = rendre(false, { statut: 'NOUVELLE', fiche: 'f2' });
    expect(dernierFiltre(service)).toMatchObject({ statut: 'NOUVELLE', fiche: 'f2' });
    expect(element.querySelector('.puce--filtre')?.textContent).toContain('RB-2026-0002');

    bouton(element, 'Résolues')!.click();
    fixture.detectChanges();
    expect(dernierFiltre(service).statut).toBe('RESOLUE');
  });

  it('lance un contrôle pour l’administrateur et en annonce le bilan', () => {
    const { fixture, element, service } = rendre(true);
    bouton(element, 'Lancer un contrôle')!.click();
    fixture.detectChanges();

    expect(service.controler).toHaveBeenCalled();
    expect(element.querySelector('.message--succes')?.textContent).toContain(
      '7 règles actives, 3 situations relevées, 1 nouvelle alerte dont 1 critique, 0 levée.',
    );
  });
});
