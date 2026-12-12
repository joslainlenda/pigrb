import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { FicheRisque } from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { evaluationFictive } from '../evaluation/evaluation.fictifs';
import { EvaluationService, ListeEvaluations } from '../evaluation/evaluation.service';
import { MesureService } from '../mesures/mesure.service';
import { listeFictive } from '../mesures/mesures.fictifs';
import type { ListeMesures } from '../../api/types-pigrb';
import { ficheFictive } from './registre.fictifs';
import { FicheVersionnee, RegistreService } from './registre.service';
import { RisquePage } from './risque-page';

function rendre(
  options: {
    statut?: FicheRisque['statut_circuit'];
    actions?: FicheRisque['actions'];
    estAuteur?: boolean;
    permissions?: string[];
    transition?: () => Observable<FicheVersionnee>;
    evaluations?: ListeEvaluations;
    mesures?: ListeMesures;
  } = {},
) {
  const permissions = options.permissions ?? ['pigrb.risque.consulter', 'pigrb.risque.saisir'];
  const lu = ficheFictive(
    options.statut ?? 'BROUILLON',
    options.actions ?? ['modifier', 'soumettre'],
    options.estAuteur ?? true,
  );
  const service = {
    lire: vi.fn(() => of(lu)),
    historique: vi.fn(() =>
      of([
        {
          horodatage: '2026-11-18T09:30:00Z',
          acteur: 'FICTIF Analyste',
          action: 'modifier',
          statut_avant: 'BROUILLON',
          statut_apres: 'BROUILLON',
          commentaire: null,
          modifications: { tendance: { avant: 'STABLE', apres: 'HAUSSE' } },
        },
      ]),
    ),
    commentaires: vi.fn(() =>
      of([
        {
          uuid: 'k1',
          type: 'DEMANDE_CORRECTION',
          texte: 'Préciser la période.',
          auteur: 'FICTIVE Validatrice',
          cree_le: '2026-11-19T10:00:00Z',
        },
      ]),
    ),
    sources: vi.fn(() =>
      of([
        {
          uuid: 's1',
          type: 'DOCUMENT',
          institution: 'Ministère (fictif)',
          url: null,
          date_consultation: null,
          date_document: '2026-10-30',
          version_document: null,
          fichier: { nom: 'note.pdf', taille: 482113, statut_analyse: 'EN_ATTENTE' },
          lignes_lues: null,
          lignes_acceptees: null,
          lignes_rejetees: null,
          rapport_erreurs: null,
          commentaire: null,
          auteur: 'FICTIF Analyste',
          cree_le: '2026-11-18T09:25:00Z',
        },
      ]),
    ),
    transition: vi.fn(options.transition ?? (() => of(ficheFictive('SOUMIS', [])))),
    commenter: vi.fn(() => of({})),
    ajouterSource: vi.fn(() => of({})),
    retirerSource: vi.fn(() => of(undefined)),
    lienSource: vi.fn(),
  };
  TestBed.configureTestingModule({
    imports: [RisquePage],
    providers: [
      provideRouter([]),
      { provide: RegistreService, useValue: service },
      {
        provide: EvaluationService,
        useValue: {
          lister: vi.fn(() =>
            of(options.evaluations ?? { donnees: [], peut_evaluer: false, obstacle: null }),
          ),
        },
      },
      {
        provide: MesureService,
        useValue: {
          lister: vi.fn(() =>
            of(
              options.mesures ?? {
                ...listeFictive(false),
                donnees: [],
                synthese: { ...listeFictive().synthese, nombre: 0 },
              },
            ),
          ),
        },
      },
      { provide: SessionService, useValue: { possede: (p: string) => permissions.includes(p) } },
    ],
  });
  const fixture = TestBed.createComponent(RisquePage);
  fixture.componentRef.setInput('uuid', 'f1');
  fixture.detectChanges();
  return { fixture, element: fixture.nativeElement as HTMLElement, service };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find((b) =>
    b.textContent?.includes(texte),
  );
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLTextAreaElement | HTMLInputElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('RisquePage', () => {
  it('affiche la fiche, la frise du circuit et les boutons de l’auteur', () => {
    const { element } = rendre();

    expect(element.querySelector('h1')?.textContent).toContain('Baisse des cours du cuivre');
    expect(element.textContent).toContain('RB-2026-0007');
    expect(element.textContent).toContain('Court terme (1 an)');
    const identification = Array.from(element.querySelectorAll('.bloc')).find((b) =>
      b.textContent?.includes('Identification'),
    );
    expect(identification?.textContent).toContain('Auteur de la saisie');
    expect(element.querySelector('a[href="/risques/f1/modifier"]')).not.toBeNull();
    expect(bouton(element, 'Soumettre')).toBeDefined();
    expect(element.querySelector('.frise [data-etat="courant"]')?.textContent).toContain(
      'Brouillon',
    );
  });

  it('soumet avec la version lue en If-Match, sans motif depuis le brouillon', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Soumettre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();

    expect(service.transition).toHaveBeenCalledWith('f1', '"4"', 'soumettre', undefined);
    expect(element.querySelector('[role="status"]')?.textContent).toContain('soumise');
    expect(bouton(element, 'Soumettre')).toBeUndefined();
  });

  it('exige une réponse pour soumettre de nouveau une fiche à corriger', () => {
    const { fixture, element, service } = rendre({ statut: 'A_CORRIGER' });
    bouton(element, 'Soumettre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();
    expect(service.transition).not.toHaveBeenCalled();
    expect(element.textContent).toContain('Le motif est obligatoire');

    saisir(element, '#motif', 'Période de référence ajoutée.');
    bouton(element, 'Confirmer')!.click();
    expect(service.transition).toHaveBeenCalledWith(
      'f1',
      '"4"',
      'soumettre',
      'Période de référence ajoutée.',
    );
  });

  it('propose au validateur la validation et la correction motivée, pas la modification', () => {
    const { fixture, element, service } = rendre({
      statut: 'SOUMIS',
      actions: ['demander_correction', 'valider_technique'],
      estAuteur: false,
      permissions: ['pigrb.risque.consulter', 'pigrb.risque.valider_technique'],
    });
    expect(element.querySelector('a[href="/risques/f1/modifier"]')).toBeNull();
    expect(bouton(element, 'Valider (technique)')).toBeDefined();

    bouton(element, 'Demander une correction')!.click();
    fixture.detectChanges();
    saisir(element, '#motif', 'Ajouter une source en ligne.');
    bouton(element, 'Confirmer')!.click();
    expect(service.transition).toHaveBeenCalledWith(
      'f1',
      '"4"',
      'demander_correction',
      'Ajouter une source en ligne.',
    );
  });

  it('propose de recharger quand la fiche a changé entre-temps', () => {
    const conflit = new HttpErrorResponse({
      status: 412,
      error: { status: 412, title: 'Modifiée', detail: 'La fiche a été modifiée entre-temps.' },
    });
    const { fixture, element, service } = rendre({ transition: () => throwError(() => conflit) });
    bouton(element, 'Soumettre')!.click();
    fixture.detectChanges();
    bouton(element, 'Confirmer')!.click();
    fixture.detectChanges();

    expect(element.querySelector('[role="alert"]')?.textContent).toContain('modifiée');
    bouton(element, 'Recharger la fiche')!.click();
    TestBed.tick();
    expect(service.lire).toHaveBeenCalledTimes(2);
  });

  it('montre sources, commentaires et historique traduits', () => {
    const { fixture, element, service } = rendre();
    bouton(element, 'Sources')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('note.pdf · 471 Ko');
    expect(element.textContent).toContain("en cours d'analyse antivirus");

    bouton(element, 'Commentaires')!.click();
    fixture.detectChanges();
    expect(element.textContent).toContain('Demande de correction');
    saisir(element, '#commentaire', 'Source vérifiée.');
    bouton(element, 'Publier')!.click();
    expect(service.commenter).toHaveBeenCalledWith('f1', 'Source vérifiée.');

    bouton(element, 'Historique')!.click();
    fixture.detectChanges();
    expect(element.querySelector('.ecart')?.textContent).toContain('Tendance : Stable → En hausse');
  });

  it('liste les évaluations de la fiche et propose d’en ajouter une', () => {
    const { fixture, element } = rendre({
      statut: 'VALIDE',
      actions: [],
      permissions: ['pigrb.risque.consulter', 'pigrb.risque.evaluer'],
      evaluations: {
        donnees: [evaluationFictive('VALIDEE', []).evaluation],
        peut_evaluer: true,
        obstacle: null,
      },
    });
    bouton(element, 'Évaluations (1)')!.click();
    fixture.detectChanges();

    const ligne = element.querySelector('.tableau-evaluations tbody tr')!;
    expect(ligne.textContent).toContain('n° 2');
    expect(ligne.textContent).toContain('Validée');
    expect(ligne.textContent).toContain('P 3 × I 4');
    expect(element.querySelector('a[href="/risques/f1/evaluations/nouvelle"]')).not.toBeNull();
  });

  it('présente les mesures du risque, leur synthèse et le bouton de création', () => {
    const { fixture, element } = rendre({
      statut: 'VALIDE',
      actions: [],
      permissions: ['pigrb.risque.consulter', 'pigrb.mesure.gerer'],
      mesures: listeFictive(true),
    });
    bouton(element, 'Mesures (2)')!.click();
    fixture.detectChanges();

    const cartes = Array.from(element.querySelectorAll('.synthese__carte')).map(
      (c) => c.textContent ?? '',
    );
    expect(cartes[0]).toContain('40 %');
    expect(cartes[0]).toContain('1 en retard');
    expect(cartes[1]).toContain('100 Mds CDF exécutés sur 250 Mds CDF');
    expect(cartes[2]).toContain('550 Mds CDF');
    expect(cartes[3]).toContain('Score 12 → 4');
    const lignes = element.querySelectorAll('.tableau-mesures tbody tr');
    expect(lignes).toHaveLength(2);
    expect(lignes[0].textContent).toContain('En retard');
    expect(lignes[1].textContent).toContain('Non calculable');
    expect(element.querySelector('a[href="/risques/f1/mesures/nouvelle"]')).not.toBeNull();
  });
});
