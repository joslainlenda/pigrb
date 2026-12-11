import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { RegleAlerte, RegleAlerteModification } from '../../api/types-pigrb';
import { EvaluationService } from '../evaluation/evaluation.service';
import { AlerteService } from './alerte.service';
import { reglesFictives } from './alertes.fictifs';
import { ReglesPage } from './regles-page';

function rendre(modifiable = true) {
  const service = {
    regles: vi.fn(() => of(reglesFictives(modifiable))),
    modifierRegle: vi.fn((r: RegleAlerte, m: RegleAlerteModification) =>
      of({ ...r, ...m, version: r.version + 1 } as RegleAlerte),
    ),
  };
  const evaluations = {
    methodes: () =>
      of([
        {
          en_vigueur: true,
          regles: {
            classes: [
              { code: 'ELEVEE', libelle: 'Élevée', min: 10, max: 15 },
              { code: 'CRITIQUE', libelle: 'Critique', min: 16, max: 25 },
            ],
          },
        },
      ]),
  };
  TestBed.configureTestingModule({
    imports: [ReglesPage],
    providers: [
      provideRouter([]),
      { provide: AlerteService, useValue: service },
      { provide: EvaluationService, useValue: evaluations },
    ],
  });
  const fixture = TestBed.createComponent(ReglesPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function boutons(element: HTMLElement, texte: string): HTMLButtonElement[] {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).filter((b) =>
    b.textContent?.includes(texte),
  );
}

describe('ReglesPage', () => {
  it('présente les règles et leur déclenchement en clair', () => {
    const { element } = rendre();
    const lignes = element.querySelectorAll('tbody tr');
    expect(lignes[0].textContent).toContain('Classe « Critique »');
    expect(lignes[1].textContent).toContain("Hausse d'au moins 1 point");
    expect(lignes[2].textContent).toContain('Au-delà de 10 jours');
    expect(lignes[2].textContent).toContain('Inactive');
    expect(boutons(element, 'Régler')).toHaveLength(3);
  });

  it('ne laisse régler que l’administrateur PIGRB', () => {
    const { element } = rendre(false);
    expect(boutons(element, 'Régler')).toHaveLength(0);
  });

  it('n’envoie que les valeurs modifiées, sous la version lue', () => {
    const { fixture, element, service } = rendre();
    boutons(element, 'Régler')[2].click();
    fixture.detectChanges();
    expect(element.querySelector('tr.ouverte')).not.toBeNull();

    const delai = element.querySelector<HTMLInputElement>('#r-delai')!;
    delai.value = '15';
    delai.dispatchEvent(new Event('input'));
    const actif = element.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
    actif.click();
    boutons(element, 'Enregistrer')[0].click();
    fixture.detectChanges();

    const [regle, modification] = service.modifierRegle.mock.calls[0];
    expect(regle.uuid).toBe('r3');
    expect(modification).toEqual({ actif: true, delai_jours: 15 });
    expect(element.querySelector('.message--succes')?.textContent).toContain('prochain contrôle');
    expect(element.querySelectorAll('tbody tr')[2].textContent).toContain('Au-delà de 15 jours');
  });
});
