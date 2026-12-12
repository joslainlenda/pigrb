import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { Observable, of, throwError } from 'rxjs';
import type { Compte } from '../../api/types';
import { veilleKinshasa } from '../../api/dates';
import { SessionService } from '../../auth/session.service';
import { ComptesPage } from './comptes-page';
import { ComptesService } from './comptes.service';

const MOI: Compte = {
  uuid: 'moi',
  identifiant: '1111111',
  statut: 'ACTIF',
  agent: { nom_complet: 'MUKENDI Jean' },
  attributions_en_cours: [],
};
const AUTRE: Compte = {
  uuid: 'autre',
  identifiant: '2222222',
  statut: 'ACTIF',
  derniere_connexion_le: '2026-12-08T09:30:00Z',
  derniere_activite_le: '2026-12-08T10:15:00Z',
  en_ligne: true,
  agent: { nom_complet: 'KABONGO Marie', bureau: { code: 'BUR-RB-MACRO' } },
  attributions_en_cours: [
    {
      uuid: 'a1',
      role: 'GEST_AGENTS',
      role_libelle: 'Gestionnaire des agents',
      perimetre: { code: 'DIV-RB' },
      date_debut: '2026-01-01',
      inclut_sous_structures: true,
    },
  ],
};
const REVOQUE: Compte = {
  uuid: 'revoque',
  identifiant: '3333333',
  statut: 'REVOQUE',
  agent: { nom_complet: 'ILUNGA Paul' },
};

function rendre(options: { permissions?: string[]; agir?: () => Observable<unknown> } = {}) {
  const permissions = new Set(
    options.permissions ?? ['noyau.compte.consulter', 'noyau.compte.gerer', 'noyau.role.attribuer'],
  );
  const service = {
    lister: vi.fn(() =>
      of({ donnees: [MOI, AUTRE, REVOQUE], meta: { page: 1, par_page: 25, total: 3 } }),
    ),
    roles: vi.fn(() => of([{ code: 'GEST_AGENTS', libelle: 'Gestionnaire des agents' }])),
    agir: vi.fn(options.agir ?? (() => of(AUTRE))),
    terminer: vi.fn(() => of({})),
    creer: vi.fn(),
    agentsSansCompte: vi.fn(),
  };
  TestBed.configureTestingModule({
    imports: [ComptesPage],
    providers: [
      { provide: ComptesService, useValue: service },
      {
        provide: SessionService,
        useValue: { possede: (p: string) => permissions.has(p), compte: () => MOI },
      },
    ],
  });
  const fixture = TestBed.createComponent(ComptesPage);
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function lignes(element: HTMLElement): HTMLTableRowElement[] {
  return Array.from(element.querySelectorAll<HTMLTableRowElement>('tbody tr'));
}

function deplier(element: HTMLElement, index: number): void {
  lignes(element)[index].querySelector<HTMLButtonElement>('.ouvrir__bouton')!.click();
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find(
    (b) => b.textContent?.trim() === texte,
  )!;
}

describe('ComptesPage', () => {
  it('liste les comptes avec rôles, statut lisible et pagination', async () => {
    const { fixture, element } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(lignes(element)).toHaveLength(3);
    expect(lignes(element)[1].textContent).toContain('GEST_AGENTS');
    expect(lignes(element)[1].textContent).toContain('BUR-RB-MACRO');
    expect(lignes(element)[2].textContent).toContain('Révoqué');
    expect(lignes(element)[0].textContent).toContain('(vous)');
    expect(element.querySelector('.pagination')?.textContent).toContain('Page 1 sur 1 · 3 comptes');
  });

  it('transmet le filtre de statut et revient en première page', async () => {
    const { fixture, element, service } = rendre();
    await fixture.whenStable();

    Array.from(element.querySelectorAll<HTMLButtonElement>('.filtres button'))
      .find((b) => b.textContent?.includes('Filtrer'))!
      .click();
    fixture.detectChanges();
    const select = element.querySelectorAll<HTMLSelectElement>('.menu-filtres select')[0];
    select.value = select.options[3].value;
    select.dispatchEvent(new Event('change'));
    await fixture.whenStable();

    expect(service.lister).toHaveBeenLastCalledWith({
      q: '',
      statut: 'DESACTIVE',
      role: '',
      page: 1,
      enLigne: false,
    });
  });

  it('déplie une ligne avec ses rôles et les actions permises par son statut', async () => {
    const { fixture, element } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();

    deplier(element, 1);
    fixture.detectChanges();

    const detail = element.querySelector('tr.detail')!;
    expect(detail.textContent).toContain('Gestionnaire des agents sur DIV-RB');
    expect(
      Array.from(detail.querySelectorAll('.detail__actions button')).map((b) =>
        b.textContent?.trim(),
      ),
    ).toEqual(['Désactiver', 'Envoyer un nouveau lien', 'Révoquer']);
  });

  it('ne propose aucune action sur son propre compte, ni sans noyau.compte.gerer', async () => {
    let rendu = rendre();
    await rendu.fixture.whenStable();
    rendu.fixture.detectChanges();
    deplier(rendu.element, 0);
    rendu.fixture.detectChanges();
    expect(rendu.element.querySelector('tr.detail')?.textContent).toContain('Aucune action');

    TestBed.resetTestingModule();
    rendu = rendre({ permissions: ['noyau.compte.consulter'] });
    await rendu.fixture.whenStable();
    rendu.fixture.detectChanges();
    expect(bouton(rendu.element, 'Créer un compte')).toBeUndefined();
    deplier(rendu.element, 1);
    rendu.fixture.detectChanges();
    expect(rendu.element.querySelector('tr.detail button')).toBeNull();
  });

  it('exige un motif, puis envoie l’action et l’annonce', async () => {
    const { fixture, element, service } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    deplier(element, 1);
    fixture.detectChanges();

    bouton(element, 'Désactiver').click();
    fixture.detectChanges();
    bouton(element, 'Désactiver le compte').click();
    fixture.detectChanges();
    expect(service.agir).not.toHaveBeenCalled();
    expect(element.querySelector('[role="alert"]')?.textContent).toContain('motif');

    const motif = element.querySelector<HTMLInputElement>('#motif-autre')!;
    motif.value = 'Congé de longue durée';
    motif.dispatchEvent(new Event('input'));
    bouton(element, 'Désactiver le compte').click();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(service.agir).toHaveBeenCalledWith('autre', 'desactiver', 'Congé de longue durée');
    expect(element.querySelector('[role="status"]')?.textContent).toContain('Compte désactivé');
  });

  it('montre le nouveau lien en code QR après une réinitialisation', async () => {
    const lien = {
      url: 'http://localhost:4200/activation?jeton=fictif',
      qr_code: 'data:image/svg+xml;base64,PHN2Zy8+',
      expire_le: '2026-12-13T10:00:00Z',
      envoye_par_courriel: false,
    };
    const { fixture, element } = rendre({ agir: () => of({ ...AUTRE, lien_activation: lien }) });
    await fixture.whenStable();
    fixture.detectChanges();
    deplier(element, 1);
    fixture.detectChanges();

    bouton(element, 'Envoyer un nouveau lien').click();
    fixture.detectChanges();
    const motif = element.querySelector<HTMLInputElement>('#motif-autre')!;
    motif.value = 'Mot de passe oublié';
    motif.dispatchEvent(new Event('input'));
    bouton(element, 'Envoyer le lien').click();
    await fixture.whenStable();
    fixture.detectChanges();

    const fenetre = element.querySelector('pg-lien-qr dialog')!;
    expect(fenetre.querySelector('img')?.getAttribute('src')).toBe(lien.qr_code);
    expect(fenetre.textContent).toContain('seul moyen');
    expect(fenetre.textContent).toContain(lien.url);

    bouton(element, 'Terminé').click();
    fixture.detectChanges();
    expect(element.querySelector('pg-lien-qr')).toBeNull();
  });

  it("affiche le refus de l'API (409)", async () => {
    const refus = new HttpErrorResponse({
      status: 409,
      error: {
        status: 409,
        title: 'Conflit',
        type: 'x',
        detail: 'Action impossible sur un compte au statut ACTIF.',
      },
    });
    const { fixture, element } = rendre({ agir: () => throwError(() => refus) });
    await fixture.whenStable();
    fixture.detectChanges();
    deplier(element, 1);
    fixture.detectChanges();
    bouton(element, 'Révoquer').click();
    fixture.detectChanges();

    const motif = element.querySelector<HTMLInputElement>('#motif-autre')!;
    motif.value = 'Départ';
    motif.dispatchEvent(new Event('input'));
    bouton(element, 'Révoquer définitivement').click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain(
      'Action impossible sur un compte au statut ACTIF.',
    );
  });

  it('met fin à un rôle à la veille, avec un motif', async () => {
    const { fixture, element, service } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    deplier(element, 1);
    fixture.detectChanges();

    bouton(element, 'Mettre fin à ce rôle').click();
    fixture.detectChanges();
    const motif = element.querySelector<HTMLInputElement>('#motif-fin-a1')!;
    motif.value = 'Mutation';
    motif.dispatchEvent(new Event('input'));
    bouton(element, 'Mettre fin maintenant').click();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(service.terminer).toHaveBeenCalledWith('a1', veilleKinshasa(), 'Mutation');
    expect(element.querySelector('[role="status"]')?.textContent).toContain(
      'Fin du rôle Gestionnaire des agents',
    );
  });

  it("propose d'attribuer un rôle seulement avec noyau.role.attribuer", async () => {
    let rendu = rendre();
    await rendu.fixture.whenStable();
    rendu.fixture.detectChanges();
    deplier(rendu.element, 1);
    rendu.fixture.detectChanges();
    expect(bouton(rendu.element, 'Attribuer un rôle')).toBeDefined();

    TestBed.resetTestingModule();
    rendu = rendre({ permissions: ['noyau.compte.consulter', 'noyau.compte.gerer'] });
    await rendu.fixture.whenStable();
    rendu.fixture.detectChanges();
    deplier(rendu.element, 1);
    rendu.fixture.detectChanges();
    expect(bouton(rendu.element, 'Attribuer un rôle')).toBeUndefined();
    expect(bouton(rendu.element, 'Mettre fin à ce rôle')).toBeUndefined();
  });

  it('montre qui est en ligne et filtre les utilisateurs connectés', async () => {
    const { fixture, element, service } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(lignes(element)[1].textContent).toContain('En ligne');
    expect(lignes(element)[0].textContent).not.toContain('En ligne');
    expect(service.lister).toHaveBeenCalledWith(expect.objectContaining({ enLigne: true }), 1);
    const bascule = Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
      b.textContent?.includes('Connectés maintenant'),
    )!;
    expect(bascule.textContent).toContain('3');

    bascule.click();
    await fixture.whenStable();
    fixture.detectChanges();
    expect(bascule.getAttribute('aria-pressed')).toBe('true');
    expect(service.lister).toHaveBeenLastCalledWith(
      expect.objectContaining({ enLigne: true, page: 1 }),
    );
    expect(element.querySelector('thead')?.textContent).toContain('Dernière activité');
  });
});
