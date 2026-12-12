import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import type { Drb } from '../../api/types-pigrb';
import { EvaluationService } from '../evaluation/evaluation.service';
import { DrbPage } from './drb-page';
import { DrbService } from './drb.service';
import { criteresDrbFictifs, drbFictive, methodesFictives } from './drb.fictifs';

function rendre(drb: Drb = drbFictive()) {
  const service = {
    lire: vi.fn(() => of(drb)),
    criteres: vi.fn(() => of(criteresDrbFictifs())),
    decider: vi.fn(() => of({ ...drb, a_produire: true, version: drb.version + 1 })),
    produire: vi.fn(() => of({ ...drb, numero_production: 2, version: drb.version + 1 })),
    transition: vi.fn(() =>
      of({ ...drb, statut: 'SOUMISE' as const, actions: [], version: drb.version + 1 }),
    ),
    supprimer: vi.fn(() => of(undefined)),
  };
  TestBed.configureTestingModule({
    imports: [DrbPage],
    providers: [
      provideRouter([]),
      { provide: DrbService, useValue: service },
      { provide: EvaluationService, useValue: { methodes: () => of(methodesFictives()) } },
    ],
  });
  const fixture = TestBed.createComponent(DrbPage);
  fixture.componentRef.setInput('uuid', 'd1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.trim().startsWith(texte),
  );
}

function boutonDe(element: HTMLElement, texte: string, reference: string): HTMLButtonElement {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('.selection button')).find(
    (b) => b.textContent?.includes(texte) && b.textContent.includes(reference),
  )!;
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('DrbPage', () => {
  it('présente la sélection avec les ajouts et exclusions motivés', () => {
    const { element } = rendre();
    const table = element.querySelector('.selection')?.textContent ?? '';
    expect(table).toContain('RB-2026-0001');
    expect(table).toContain('Risques de criticité élevée ou critique');
    expect(table).toContain('Exclusion');
    expect(table).toContain('Ajout');
    expect(table).toContain('Suivi par le cabinet (fictif).');
    expect(element.querySelector('.selection .classe')?.getAttribute('data-rang')).toBe('4');
    expect(bouton(element, 'Produire le document')).toBeDefined();
    expect(bouton(element, 'Soumettre')).toBeDefined();
    expect(bouton(element, 'Valider')).toBeUndefined();
  });

  it('exige un motif pour écarter un risque proposé par les critères', () => {
    const { fixture, element, service } = rendre();
    boutonDe(element, 'Écarter', 'RB-2026-0001').click();
    fixture.detectChanges();
    expect(service.decider).not.toHaveBeenCalled();
    bouton(element.querySelector('.selection__motif')!, 'Écarter')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.selection__motif [role="alert"]')?.textContent).toContain(
      'motif',
    );
    saisir(element, '#m-f1', 'Déjà traité par ailleurs');
    bouton(element.querySelector('.selection__motif')!, 'Écarter')!.click();
    fixture.detectChanges();
    expect(service.decider).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'd1' }),
      'f1',
      false,
      'Déjà traité par ailleurs',
    );
  });

  it('revient à la proposition sans motif', () => {
    const { element, service } = rendre();
    boutonDe(element, 'Écarter', 'RB-2026-0009').click();
    expect(service.decider).toHaveBeenCalledWith(
      expect.objectContaining({ uuid: 'd1' }),
      'f9',
      false,
      null,
    );
  });

  it('refuse un rejet sans motif et propose de recharger sur version dépassée', () => {
    const { fixture, element, service } = rendre(drbFictive('SOUMISE', ['valider', 'rejeter']));
    expect(element.querySelector('.selection button')).toBeNull();
    bouton(element, 'Rejeter')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('motif du rejet');
    expect(service.transition).not.toHaveBeenCalled();

    service.transition.mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 412,
            error: { status: 412, detail: 'Modifiée entre-temps.' },
          }),
      ),
    );
    saisir(element, '#d-motif', 'Synthèse incomplète');
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).toHaveBeenCalledWith(
      expect.anything(),
      'rejeter',
      'Synthèse incomplète',
    );
    expect(bouton(element, 'Recharger la déclaration')).toBeDefined();
  });

  it('demande une mention pour enregistrer la diffusion', () => {
    const { fixture, element, service } = rendre(drbFictive('VALIDEE', ['diffuser', 'reprendre']));
    bouton(element, 'Diffuser')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain("La plateforme n'envoie rien");
    saisir(element, '#d-motif', 'Transmise au Cabinet (fictif)');
    bouton(element, 'Confirmer')!.click();
    expect(service.transition).toHaveBeenCalledWith(
      expect.anything(),
      'diffuser',
      'Transmise au Cabinet (fictif)',
    );
  });

  it('affiche le document figé dans son onglet', () => {
    const { fixture, element } = rendre();
    bouton(element, 'Document')!.click();
    fixture.detectChanges();
    const doc = element.querySelector('pg-document-drb')?.textContent ?? '';
    expect(doc).toContain('Synthèse fictive de la déclaration.');
    expect(doc).toContain('Couvert ailleurs (fictif).');
    expect(doc).toContain('provisoire, à valider par la DEAMB');
  });
});
