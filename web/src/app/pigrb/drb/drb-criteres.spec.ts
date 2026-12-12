import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { CritereDrb, CritereDrbModification } from '../../api/types-pigrb';
import { EvaluationService } from '../evaluation/evaluation.service';
import { DrbCriteres } from './drb-criteres';
import { DrbService } from './drb.service';
import { criteresDrbFictifs, methodesFictives } from './drb.fictifs';

async function rendre(peut = true) {
  const service = {
    criteres: vi.fn(() => of(criteresDrbFictifs(peut))),
    reglerCritere: vi.fn((c: CritereDrb, m: CritereDrbModification) =>
      of({ ...c, actif: m.actif ?? c.actif, seuil: 500, version: c.version + 1 }),
    ),
  };
  TestBed.configureTestingModule({
    imports: [DrbCriteres],
    providers: [
      provideRouter([]),
      { provide: DrbService, useValue: service },
      { provide: EvaluationService, useValue: { methodes: () => of(methodesFictives()) } },
    ],
  });
  const fixture = TestBed.createComponent(DrbCriteres);
  fixture.detectChanges();
  await fixture.whenStable();
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

describe('DrbCriteres', () => {
  it('règle le seuil et active le critère de perte attendue', async () => {
    const { fixture, element, service } = await rendre();
    const ligne = Array.from(element.querySelectorAll('tbody tr')).find((tr) =>
      tr.textContent?.includes('forte perte attendue'),
    )!;
    const seuil = ligne.querySelector<HTMLInputElement>('input[inputmode="decimal"]')!;
    seuil.value = '500';
    seuil.dispatchEvent(new Event('input'));
    const actif = ligne.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
    actif.click();
    fixture.detectChanges();
    const enregistrer = ligne.querySelector<HTMLButtonElement>('button')!;
    expect(enregistrer.disabled).toBe(false);
    enregistrer.click();
    fixture.detectChanges();
    expect(service.reglerCritere).toHaveBeenCalledWith(
      expect.objectContaining({ code: 'PERTE_ATTENDUE' }),
      { actif: true, seuil: '500' },
    );
    expect(element.querySelector('[role="status"]')?.textContent).toContain('enregistré');
  });

  it('propose les classes de la méthode en vigueur', async () => {
    const { element } = await rendre();
    const options = Array.from(element.querySelectorAll('select option')).map((o) =>
      o.textContent?.trim(),
    );
    expect(options).toContain('Élevée ou plus');
  });

  it('reste en lecture sans la permission de régler', async () => {
    const { element } = await rendre(false);
    expect(element.querySelector('input, select, button')).toBeNull();
    expect(element.textContent).toContain('ELEVEE ou plus');
  });
});
