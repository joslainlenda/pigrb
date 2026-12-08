import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { ReferentielsPage } from './referentiels-page';
import { ReferentielsService } from './referentiels.service';

function rendre(reponse: ReturnType<ReferentielsService['valeurs']>) {
  TestBed.configureTestingModule({
    imports: [ReferentielsPage],
    providers: [provideRouter([]), { provide: ReferentielsService, useValue: { valeurs: () => reponse } }],
  });
  const fixture = TestBed.createComponent(ReferentielsPage);
  fixture.componentRef.setInput('table', 'grade');
  return fixture;
}

describe('ReferentielsPage', () => {
  it('affiche les valeurs, leurs particularités et leur statut', async () => {
    const fixture = rendre(
      of([
        { code: 'DIRECTEUR', libelle: 'Directeur', ordre: 10, actif: true, attributs: { responsable_structure: true } },
        { code: 'ATA1', libelle: "Attaché d'administration de 1ère classe", ordre: 40, actif: false, attributs: { responsable_structure: false } },
      ]),
    );
    await fixture.whenStable();
    fixture.detectChanges();
    const lignes = (fixture.nativeElement as HTMLElement).querySelectorAll('tbody tr');

    expect(lignes.length).toBe(2);
    expect(lignes[0].textContent).toContain('Responsable de structure');
    expect(lignes[0].textContent).toContain('Actif');
    expect(lignes[1].textContent).toContain('Désactivé');
  });

  it("annonce l'échec du chargement", async () => {
    const fixture = rendre(throwError(() => new Error('réseau')));
    await fixture.whenStable();
    fixture.detectChanges();

    expect((fixture.nativeElement as HTMLElement).querySelector('[role="alert"]')).not.toBeNull();
  });
});
