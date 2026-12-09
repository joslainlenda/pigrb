import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { Demande, DemandeSaisie } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { DemandePubliqueService } from '../../public/enregistrement/demande-publique.service';
import { DemandePage } from './demande-page';
import { DemandeVersionnee, DemandesService } from './demandes.service';

const SAISIE = {
  identite: {
    nom: 'MBUYI',
    postnom: 'TSHALA',
    prenom: 'Grâce',
    sexe: 'F',
    date_naissance: '1990-04-12',
    telephone: '+243812345678',
    email: 'grace@example.cd',
  },
  administratif: { matricule: '1 234 567', bureau_uuid: 'b1', grade_actuel_code: 'ATA1' },
  formation: { besoin_formation: false },
  remuneration: [{ type_code: 'SALAIRE_BASE', percu: true }],
  comptes_bancaires: [{ banque_code: 'FBN', numero: '•••• 4821', principal: true }],
  famille: { etat_civil_code: 'CELIBATAIRE', nombre_enfants: 0, enfants: [] },
  position: { position_administrative_code: 'ACTIVITE' },
  confirmation_exactitude: true,
} as unknown as DemandeSaisie;

function demande(statut: Demande['statut']): DemandeVersionnee {
  return {
    version: '"3"',
    demande: {
      uuid: 'd1',
      numero_suivi: 'DE-2026-AAAA-BBBB',
      statut,
      nom_complet: 'MBUYI TSHALA Grâce',
      bureau: { code: 'BUR-RB-MACRO' },
      soumise_le: '2026-12-01T08:00:00Z',
      donnees: SAISIE,
      photo_uuid: null,
      motif_decision: statut === 'REJETEE' ? 'Agent inconnu.' : null,
    },
  };
}

function rendre(
  options: {
    statut?: Demande['statut'];
    permissions?: string[];
    transition?: () => Observable<DemandeVersionnee>;
  } = {},
) {
  const permissions = new Set(
    options.permissions ?? ['noyau.demande.consulter', 'noyau.demande.traiter'],
  );
  const service = {
    lire: vi.fn(() => of(demande(options.statut ?? 'EN_ATTENTE'))),
    historique: vi.fn(() =>
      of([
        {
          horodatage: '2026-12-02T08:00:00Z',
          acteur: 'KABONGO Marie',
          statut_avant: 'EN_VERIFICATION',
          statut_apres: 'EN_VERIFICATION',
          commentaire: 'Prénom complet',
          corrections: { 'identite.prenom': { avant: 'Grace', apres: 'Grâce' } },
        },
        {
          horodatage: '2026-12-01T08:00:00Z',
          acteur: null,
          statut_avant: null,
          statut_apres: 'EN_ATTENTE',
        },
      ]),
    ),
    doublons: vi.fn(() =>
      of([
        {
          type: 'AGENT',
          uuid: 'a1',
          nom_complet: 'MBUYI TSHALA Grace',
          matricule: '1 234 567',
          score: 0.75,
          criteres: ['MATRICULE', 'NOM_PROCHE'],
        },
      ]),
    ),
    lienDocument: vi.fn(),
    transition: vi.fn(options.transition ?? (() => of(demande('EN_VERIFICATION')))),
    corriger: vi.fn(() => of(demande('EN_VERIFICATION'))),
  };
  TestBed.configureTestingModule({
    imports: [DemandePage],
    providers: [
      provideRouter([]),
      { provide: DemandesService, useValue: service },
      {
        provide: DemandePubliqueService,
        useValue: {
          referentiels: () =>
            of({
              grades: [{ code: 'ATA1', libelle: 'ATA1' }],
              banques: [{ code: 'FBN', libelle: 'FirstBank' }],
            }),
        },
      },
      { provide: SessionService, useValue: { possede: (p: string) => permissions.has(p) } },
    ],
  });
  const fixture = TestBed.createComponent(DemandePage);
  fixture.componentRef.setInput('uuid', 'd1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

describe('DemandePage', () => {
  it('affiche les données, le numéro masqué, les doublons et l’historique des corrections', () => {
    const { element } = rendre();

    expect(element.querySelector('h1')?.textContent).toContain('MBUYI TSHALA Grâce');
    expect(element.textContent).toContain('FirstBank · •••• 4821');
    expect(element.textContent).toContain('Même matricule');
    expect(element.querySelector('.ecart')?.textContent).toContain('Prénom : Grace → Grâce');
    expect(element.textContent).toContain('Demandeur');
  });

  it('prend en charge avec la version lue en If-Match', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Prendre en charge')!.click();
    fixture.detectChanges();

    expect(service.transition).toHaveBeenCalledWith('d1', '"3"', { action: 'prendre_en_charge' });
    expect(element.querySelector('[role="status"]')?.textContent).toContain('prise en charge');
    expect(bouton(element, 'Prendre en charge')).toBeUndefined();
    expect(bouton(element, 'Demander un complément')).toBeDefined();
  });

  it('exige un motif pour le complément', () => {
    const { fixture, element, service } = rendre({ statut: 'EN_VERIFICATION' });
    bouton(element, 'Demander un complément')!.click();
    fixture.detectChanges();
    bouton(element, 'Envoyer la demande de complément')!.click();
    fixture.detectChanges();
    expect(service.transition).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Le motif est obligatoire');

    const champ = element.querySelector<HTMLTextAreaElement>('#motif')!;
    champ.value = 'Photo floue, merci de la reprendre.';
    champ.dispatchEvent(new Event('input'));
    bouton(element, 'Envoyer la demande de complément')!.click();
    expect(service.transition).toHaveBeenCalledWith('d1', '"3"', {
      action: 'demander_complement',
      motif: 'Photo floue, merci de la reprendre.',
    });
  });

  it('accepte par fusion avec la fiche agent ressemblante', () => {
    const { fixture, element, service } = rendre({
      statut: 'EN_VERIFICATION',
      permissions: ['noyau.demande.consulter', 'noyau.demande.decider', 'noyau.demande.traiter'],
    });
    bouton(element, 'Accepter')!.click();
    fixture.detectChanges();
    element.querySelector<HTMLInputElement>('input[value="FUSION"]')!.click();
    fixture.detectChanges();
    bouton(element, "Confirmer l'acceptation")!.click();

    expect(service.transition).toHaveBeenCalledWith('d1', '"3"', {
      action: 'accepter',
      decision: 'FUSION',
      agent_uuid: 'a1',
    });
  });

  it('propose de recharger quand la demande a changé entre-temps', () => {
    const conflit = new HttpErrorResponse({
      status: 412,
      error: {
        status: 412,
        title: 'Modifiée',
        detail: 'Ces données ont été modifiées par quelqu’un d’autre entre-temps.',
      },
    });
    const { fixture, element, service } = rendre({ transition: () => throwError(() => conflit) });
    bouton(element, 'Prendre en charge')!.click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('modifiées');
    bouton(element, 'Recharger la demande')!.click();
    TestBed.tick();
    expect(service.lire).toHaveBeenCalledTimes(2);
  });

  it('montre le motif d’un rejet et aucune action sans permission', () => {
    const { element } = rendre({ statut: 'REJETEE', permissions: ['noyau.demande.consulter'] });

    expect(element.textContent).toContain('Motif du rejet');
    expect(element.textContent).toContain('Agent inconnu.');
    expect(element.querySelectorAll('.entete__actions button')).toHaveLength(0);
    expect(element.textContent).not.toContain('Doublons possibles');
  });
});
