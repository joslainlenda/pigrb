import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { Agent } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { AgentPage } from './agent-page';
import { AgentsService, Versionnee } from './agents.service';

function fiche(sensible: boolean, nom = 'MBUYI'): Versionnee<Agent> {
  return {
    version: '"4"',
    valeur: {
      uuid: 'a1',
      matricule: '1 234 567',
      nom_complet: `${nom} TSHALA Grâce`,
      grade: 'ATA1',
      bureau: { code: 'BUR-RB-MACRO' },
      statut: 'ACTIF',
      a_un_compte: false,
      identite: {
        nom,
        postnom: 'TSHALA',
        prenom: 'Grâce',
        sexe: 'F',
        date_naissance: '1990-04-12',
        telephone: '+243 812 345 678',
        email: 'grace@agents.pigrb.test',
      },
      administratif: {
        matricule: '1 234 567',
        matricule_statut: 'ATTRIBUE',
        grade_actuel_code: 'ATA1',
      },
      formation: { niveau_etudes_code: 'LICENCE', besoin_formation: false },
      position: { position_administrative_code: 'ACTIVITE' },
      photo_uuid: null,
      compte_utilisateur: null,
      ...(sensible
        ? {
            famille: { etat_civil_code: 'CELIBATAIRE', nombre_enfants: 0, enfants: [] },
            remuneration: [],
            comptes_bancaires: [],
          }
        : {}),
    } as Agent,
  };
}

function rendre(
  options: {
    sensible?: boolean;
    permissions?: string[];
    modifier?: () => Observable<Versionnee<Agent>>;
  } = {},
) {
  const permissions = new Set(
    options.permissions ?? [
      'noyau.agent.consulter',
      'noyau.agent.gerer',
      'noyau.agent.gerer_sensible',
    ],
  );
  const service = {
    referentiels$: of({
      grades: [{ code: 'ATA1', libelle: "Attaché d'administration de 1re classe" }],
      niveaux_etudes: [{ code: 'LICENCE', libelle: 'Licence' }],
      positions_administratives: [{ code: 'ACTIVITE', libelle: 'En activité' }],
      etats_civils: [{ code: 'CELIBATAIRE', libelle: 'Célibataire' }],
      banques: [{ code: 'FBN', libelle: 'FBNBank' }],
    }),
    lire: vi.fn(() => of(fiche(options.sensible ?? true))),
    modifier: vi.fn(options.modifier ?? (() => of(fiche(options.sensible ?? true, 'KABONGO')))),
    lienDocument: vi.fn(),
    affectations: vi.fn(() => of([])),
    transferts: vi.fn(() => of([])),
    famille: vi.fn(() =>
      of({
        version: '"4"',
        valeur: { etat_civil_code: 'CELIBATAIRE', nombre_enfants: 0, enfants: [] },
      }),
    ),
    remuneration: vi.fn(() =>
      of([
        {
          type_code: 'SALAIRE_BASE',
          libelle: 'Salaire de base',
          percu: true,
          depuis: '2020-01-01',
        },
        { type_code: 'FRAP', libelle: 'Enregistrement au FRAP', percu: false, depuis: null },
      ]),
    ),
    majRemuneration: vi.fn(() => of([])),
    comptes: vi.fn(() =>
      of([
        {
          uuid: 'c1',
          banque: 'FBN',
          numero_masque: '•••• 4821',
          principal: true,
          date_debut: '2024-01-01',
          date_fin: null,
        },
      ]),
    ),
    revelerCompte: vi.fn(() => of('9999000011114821')),
  };
  TestBed.configureTestingModule({
    imports: [AgentPage],
    providers: [
      provideRouter([]),
      { provide: AgentsService, useValue: service },
      { provide: SessionService, useValue: { possede: (p: string) => permissions.has(p) } },
    ],
  });
  const fixture = TestBed.createComponent(AgentPage);
  fixture.componentRef.setInput('uuid', 'a1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

function onglet(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((b) =>
    b.textContent?.includes(texte),
  );
}

describe('AgentPage', () => {
  it('affiche la fiche et les onglets sensibles seulement quand l’API les renvoie', () => {
    const { element } = rendre();
    expect(element.querySelector('h1')?.textContent).toContain('MBUYI TSHALA Grâce');
    expect(element.textContent).toContain('Licence');
    expect(element.textContent).toContain('En activité');
    expect(onglet(element, 'Comptes bancaires')).toBeDefined();

    TestBed.resetTestingModule();
    const sans = rendre({ sensible: false, permissions: ['noyau.agent.consulter'] });
    expect(onglet(sans.element, 'Famille')).toBeUndefined();
    expect(bouton(sans.element, 'Modifier')).toBeUndefined();
    expect(bouton(sans.element, 'Changer le statut')).toBeUndefined();
  });

  it('modifie un bloc entier avec la version lue en If-Match', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Modifier')!.click();
    fixture.detectChanges();
    const nom = element.querySelector<HTMLInputElement>('#i-nom')!;
    nom.value = 'KABONGO';
    nom.dispatchEvent(new Event('input'));
    bouton(element, 'Enregistrer')!.click();
    fixture.detectChanges();

    expect(service.modifier).toHaveBeenCalledWith(
      'a1',
      '"4"',
      expect.objectContaining({
        identite: expect.objectContaining({ nom: 'KABONGO', postnom: 'TSHALA' }),
      }),
    );
    expect(element.querySelector('h1')?.textContent).toContain('KABONGO');
    expect(element.textContent).toContain('Modifications enregistrées');
  });

  it('propose de recharger quand la fiche a changé entre-temps (412)', () => {
    const { fixture, element, service } = rendre({
      modifier: () =>
        throwError(
          () =>
            new HttpErrorResponse({
              status: 412,
              error: {
                status: 412,
                detail: 'Ces données ont été modifiées par quelqu’un d’autre.',
              },
            }),
        ),
    });
    bouton(element, 'Modifier')!.click();
    fixture.detectChanges();
    bouton(element, 'Enregistrer')!.click();
    fixture.detectChanges();

    expect(element.textContent).toContain('modifiées par quelqu’un d’autre');
    bouton(element, 'Recharger la fiche')!.click();
    TestBed.tick();
    expect(service.lire).toHaveBeenCalledTimes(2);
  });

  it('n’affiche un numéro de compte en clair que sur demande', () => {
    const { fixture, element, service } = rendre();
    onglet(element, 'Comptes bancaires')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('•••• 4821');
    expect(element.textContent).not.toContain('9999000011114821');

    bouton(element, 'Afficher')!.click();
    fixture.detectChanges();
    expect(service.revelerCompte).toHaveBeenCalledWith('a1', 'c1');
    expect(element.textContent).toContain('9999000011114821');
  });

  it('n’envoie que les éléments de rémunération changés, avec la date d’effet', async () => {
    const { fixture, element, service } = rendre();
    onglet(element, 'Rémunération')!.click();
    fixture.detectChanges();
    bouton(element, 'Modifier')!.click();
    fixture.detectChanges();
    await fixture.whenStable();
    const frap = Array.from(element.querySelectorAll<HTMLLabelElement>('label.case'))
      .find((l) => l.textContent?.includes('FRAP'))!
      .querySelector('input')!;
    frap.click();
    fixture.detectChanges();
    bouton(element, 'Enregistrer')!.click();

    expect(service.majRemuneration).toHaveBeenCalledWith('a1', [
      expect.objectContaining({ type_code: 'FRAP', percu: true }),
    ]);
  });
});
