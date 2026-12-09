import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { SessionService } from '../../auth/session.service';
import { DemandePubliqueService } from '../../public/enregistrement/demande-publique.service';
import { AgentsPage } from './agents-page';
import { AgentsService } from './agents.service';

function rendre(
  permissions = ['noyau.agent.consulter', 'noyau.agent.gerer', 'noyau.agent.exporter'],
) {
  const possedees = new Set(permissions);
  const service = {
    lister: vi.fn(() =>
      of({
        donnees: [
          {
            uuid: 'a1',
            matricule: '1 234 567',
            nom_complet: 'MBUYI TSHALA Grâce',
            grade: 'ATA1',
            bureau: { code: 'BUR-RB-MACRO', libelle: 'Bureau risques macro-économiques' },
            statut: 'RETRAITE',
            a_un_compte: true,
          },
        ],
        meta: { page: 1, par_page: 25, total: 1 },
      }),
    ),
    exporter: vi.fn(() => of(new Blob(['x']))),
    creer: vi.fn(() => of({ uuid: 'nouveau' })),
  };
  TestBed.configureTestingModule({
    imports: [AgentsPage],
    providers: [
      provideRouter([]),
      { provide: AgentsService, useValue: service },
      {
        provide: DemandePubliqueService,
        useValue: {
          referentiels: () =>
            of({
              grades: [{ code: 'ATA1', libelle: 'ATA1' }],
              positions_administratives: [{ code: 'ACTIVITE', libelle: 'En activité' }],
              structures: {
                uuid: 'deamb',
                code: 'DEAMB',
                enfants: [
                  {
                    uuid: 'div',
                    code: 'DIV-RB',
                    libelle: 'Risques Budgétaires',
                    enfants: [{ uuid: 'bur', code: 'BUR-RB-MACRO', libelle: 'Macro' }],
                  },
                ],
              },
            }),
        },
      },
      { provide: SessionService, useValue: { possede: (p: string) => possedees.has(p) } },
    ],
  });
  const fixture = TestBed.createComponent(AgentsPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLSelectElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event(champ instanceof HTMLSelectElement ? 'change' : 'input'));
}

describe('AgentsPage', () => {
  it('liste les agents avec leur statut et le lien vers la fiche', () => {
    const { element } = rendre();
    const ligne = element.querySelector('tbody tr')!;
    expect(ligne.textContent).toContain('MBUYI TSHALA Grâce');
    expect(ligne.textContent).toContain('Retraité');
    expect(ligne.querySelector('a')?.getAttribute('href')).toBe('/agents/a1');
  });

  it('masque la saisie et l’export sans les permissions', () => {
    const { element } = rendre(['noyau.agent.consulter']);
    expect(bouton(element, 'Nouvel agent')).toBeUndefined();
    expect(bouton(element, 'Exporter')).toBeUndefined();
  });

  it('exporte aux filtres de la liste', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Exporter')!.click();
    fixture.detectChanges();
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
    bouton(element, 'Texte CSV')!.click();

    expect(service.exporter).toHaveBeenCalledWith(
      expect.objectContaining({ q: '', page: 1 }),
      'csv',
    );
  });

  it('enregistre un nouvel agent puis ouvre sa fiche', () => {
    const { fixture, element, service } = rendre();
    const naviguer = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    bouton(element, 'Nouvel agent')!.click();
    fixture.detectChanges();

    bouton(element, 'Enregistrer l’agent')!.click();
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.textContent).toContain('astérisque');

    saisir(element, '#nom', 'KALALA');
    saisir(element, '#postnom', 'NGOY');
    saisir(element, '#prenom', 'Jean');
    saisir(element, '#date_naissance', '1985-02-03');
    saisir(element, '#matricule', 'N.U');
    saisir(element, '#bureau', 'bur');
    bouton(element, 'Enregistrer l’agent')!.click();

    expect(service.creer).toHaveBeenCalledWith(
      expect.objectContaining({
        identite: expect.objectContaining({ nom: 'KALALA', telephone: undefined }),
        administratif: expect.objectContaining({ matricule: 'N.U', bureau_uuid: 'bur' }),
        position: { position_administrative_code: 'ACTIVITE' },
      }),
    );
    expect(naviguer).toHaveBeenCalledWith(['/agents', 'nouveau']);
  });
});
