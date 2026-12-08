import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import type { EvenementAudit } from '../../api/types';
import { AuditPage } from './audit-page';
import { AuditService } from './audit.service';

const FIN: EvenementAudit = {
  id: 42,
  horodatage: '2026-12-08T09:30:00Z',
  compte: '1617421',
  action: 'noyau.attribution.fin',
  objet_type: 'attribution',
  objet_uuid: '0b8f2c5e-1111-4222-8333-944455556666',
  avant: { date_fin: null } as never,
  apres: { date_fin: '2026-12-07', motif: 'Mutation' } as never,
  ip: '127.0.0.1',
};
const INITIAL: EvenementAudit = {
  id: 1,
  horodatage: '2026-12-01T08:00:00Z',
  compte: null,
  action: 'noyau.compte.initial',
  objet_type: 'compte',
  avant: null,
  apres: null,
  ip: null,
};

function rendre(integrite = { intacte: true, premier_evenement_rompu: null as number | null }) {
  const service = {
    evenements: vi.fn(() =>
      of({ donnees: [FIN, INITIAL], meta: { page: 1, par_page: 25, total: 2 } }),
    ),
    integrite: vi.fn(() => of(integrite)),
  };
  TestBed.configureTestingModule({
    imports: [AuditPage],
    providers: [{ provide: AuditService, useValue: service }],
  });
  const fixture = TestBed.createComponent(AuditPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

async function stable(fixture: { whenStable(): Promise<unknown>; detectChanges(): void }) {
  await fixture.whenStable();
  fixture.detectChanges();
}

describe('AuditPage', () => {
  it('liste les événements avec libellé, auteur et heure de Kinshasa', async () => {
    const { fixture, element, service } = rendre();
    await stable(fixture);

    const lignes = element.querySelectorAll('tbody tr');
    expect(lignes).toHaveLength(2);
    expect(lignes[0].textContent).toContain('Fin de rôle');
    expect(lignes[0].textContent).toContain('1617421');
    // 09:30 UTC = 10:30 à Kinshasa.
    expect(lignes[0].textContent).toContain('10:30:00');
    expect(lignes[1].textContent).toContain('Système');
    expect(element.querySelector('.pagination')?.textContent).toContain('2 événements');
    expect(service.evenements).toHaveBeenCalledWith(
      expect.objectContaining({ action: '', page: 1, du: expect.stringMatching(/-01-01$/) }),
    );
  });

  it('déplie un événement et montre les champs avant/après', async () => {
    const { fixture, element } = rendre();
    await stable(fixture);

    element.querySelector<HTMLButtonElement>('tbody tr .ouvrir__bouton')!.click();
    fixture.detectChanges();

    const detail = element.querySelector('tr.detail')!;
    const champs = Array.from(detail.querySelectorAll(':scope table tbody tr')).map((tr) =>
      Array.from(tr.querySelectorAll('td')).map((td) => td.textContent?.trim()),
    );
    expect(champs).toEqual([
      ['date_fin', '—', '2026-12-07'],
      ['motif', '—', 'Mutation'],
    ]);
    expect(detail.textContent).toContain('noyau.attribution.fin');
  });

  it('filtre par action en revenant en première page', async () => {
    const { fixture, element, service } = rendre();
    await stable(fixture);

    const select = element.querySelector<HTMLSelectElement>('.filtres select')!;
    select.value = 'noyau.compte.revoquer';
    select.dispatchEvent(new Event('change'));
    await stable(fixture);

    expect(service.evenements).toHaveBeenLastCalledWith(
      expect.objectContaining({ action: 'noyau.compte.revoquer', page: 1 }),
    );
  });

  it("annonce une chaîne d'empreintes intacte", async () => {
    const { fixture, element, service } = rendre();
    await stable(fixture);

    element.querySelector<HTMLButtonElement>('.entete button')!.click();
    fixture.detectChanges();

    expect(service.integrite).toHaveBeenCalled();
    expect(element.querySelector('[role="status"]')?.textContent).toContain('intacte');
  });

  it('signale une chaîne rompue', async () => {
    const { fixture, element } = rendre({ intacte: false, premier_evenement_rompu: 17 });
    await stable(fixture);

    element.querySelector<HTMLButtonElement>('.entete button')!.click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('n° 17');
  });
});
