import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { FormGroup } from '@angular/forms';
import { provideRouter } from '@angular/router';
import { Observable, of, throwError } from 'rxjs';
import type { ReferentielsPublics } from '../../api/types';
import { messageCamera } from './camera';
import { Enregistrement } from './enregistrement';
import { DemandePubliqueService } from './demande-publique.service';

const REFERENTIELS: ReferentielsPublics = {
  structures: {
    uuid: 'deamb',
    code: 'DEAMB',
    libelle: 'DEAMB',
    enfants: [
      {
        uuid: 'div-rb',
        code: 'DIV-RB',
        libelle: 'Risques Budgétaires',
        enfants: [{ uuid: 'bur-macro', code: 'BUR-RB-MACRO', libelle: 'Risques macro' }],
      },
    ],
  },
  grades: [{ code: 'ATA1', libelle: 'ATA1' }],
  niveaux_etudes: [{ code: 'LICENCE', libelle: 'Licence' }],
  etats_civils: [
    { code: 'MARIE', libelle: 'Marié(e)', attributs: { exige_conjoint: true } },
    { code: 'CELIBATAIRE', libelle: 'Célibataire', attributs: { exige_conjoint: false } },
  ],
  positions_administratives: [{ code: 'ACTIVITE', libelle: 'En activité' }],
  banques: [{ code: 'FBN', libelle: 'FBNBank' }],
  types_remuneration: [
    {
      code: 'SALAIRE_BASE',
      libelle: 'Salaire',
      attributs: { question: 'Salaire ?', exige_compte: true },
    },
    { code: 'FRAP', libelle: 'FRAP', attributs: { question: 'FRAP ?', exige_compte: false } },
  ],
};

function rendre(options: { jeton?: string; envoi?: () => Observable<unknown> } = {}) {
  const accuse = () => of({ numero_suivi: 'DE-2026-AB2C-3DEF', statut: 'EN_ATTENTE' });
  const service = {
    referentiels: () => of(REFERENTIELS),
    soumettre: vi.fn(options.envoi ?? accuse),
    completer: vi.fn(options.envoi ?? accuse),
  };
  TestBed.configureTestingModule({
    imports: [Enregistrement],
    providers: [provideRouter([]), { provide: DemandePubliqueService, useValue: service }],
  });
  const fixture = TestBed.createComponent(Enregistrement);
  if (options.jeton) {
    fixture.componentRef.setInput('jeton', options.jeton);
  }
  fixture.detectChanges();
  const formulaire = (fixture.componentInstance as unknown as { formulaire: FormGroup }).formulaire;
  return { fixture, element: fixture.nativeElement as HTMLElement, service, formulaire };
}

function bouton(element: HTMLElement, texte: string): HTMLButtonElement | undefined {
  return Array.from(element.querySelectorAll<HTMLButtonElement>('button')).find(
    (b) => b.textContent?.trim() === texte,
  );
}

/** Remplit toutes les étapes avec un agent FICTIF. */
function remplir(formulaire: FormGroup): void {
  formulaire.patchValue({
    identite: {
      nom: 'MBUYI',
      postnom: 'Tshala',
      prenom: 'Grâce',
      sexe: 'F',
      date_naissance: '1990-04-12',
      telephone: '0812 345 678',
      email: 'grace.fictive@example.cd',
    },
    administratif: { sans_matricule: true, division_uuid: 'div-rb' },
  });
  formulaire.patchValue({
    administratif: { bureau_uuid: 'bur-macro' },
    remuneration: { SALAIRE_BASE: true, FRAP: false },
    famille: { etat_civil_code: 'CELIBATAIRE', nombre_enfants: 0 },
    position: { position_administrative_code: 'ACTIVITE' },
    confirmation_exactitude: true,
  });
}

async function etapeCourante(element: HTMLElement): Promise<string | undefined> {
  return element.querySelector('[aria-current="step"] .etapes__titre')?.textContent?.trim();
}

describe('Enregistrement', () => {
  it("bloque le passage à l'étape suivante tant que l'identité est incomplète", async () => {
    const { fixture, element } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();

    bouton(element, 'Suivant')!.click();
    fixture.detectChanges();

    expect(await etapeCourante(element)).toBe('Identité');
    expect(element.querySelectorAll('.champ__erreur').length).toBeGreaterThan(3);
    expect(element.textContent).toContain('Ce champ est obligatoire.');
  });

  it('refuse un téléphone étranger', async () => {
    const { fixture, element, formulaire } = rendre();
    await fixture.whenStable();
    formulaire.patchValue({ identite: { telephone: '+33 6 12 34 56 78' } });
    bouton(element, 'Suivant')!.click();
    fixture.detectChanges();

    expect(element.textContent).toContain('Numéro congolais attendu');
  });

  it('exige un compte bancaire quand le salaire est perçu', async () => {
    const { fixture, element, formulaire } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    remplir(formulaire);
    for (let i = 0; i < 4; i++) {
      bouton(element, 'Suivant')!.click();
      fixture.detectChanges();
    }
    expect(await etapeCourante(element)).toBe('Comptes bancaires');

    bouton(element, 'Suivant')!.click();
    fixture.detectChanges();
    expect(await etapeCourante(element)).toBe('Comptes bancaires');
    expect(element.textContent).toContain('Indiquez au moins un compte bancaire');
  });

  it('envoie la saisie au format du contrat et affiche le numéro de suivi', async () => {
    const { fixture, element, formulaire, service } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    remplir(formulaire);
    for (let i = 0; i < 4; i++) {
      bouton(element, 'Suivant')!.click();
      fixture.detectChanges();
    }
    bouton(element, 'Ajouter un compte')!.click();
    fixture.detectChanges();
    formulaire.patchValue({
      comptes_bancaires: [{ banque_code: 'FBN', numero: '0001 2345 4821' }],
    });
    for (let i = 0; i < 2; i++) {
      bouton(element, 'Suivant')!.click();
      fixture.detectChanges();
    }
    expect(await etapeCourante(element)).toBe('Position et envoi');

    element.querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();

    const [saisie, photo, cle, piege] = service.soumettre.mock.calls[0] as unknown as [
      Record<string, Record<string, unknown>>,
      File | null,
      string,
      string,
    ];
    expect(saisie['administratif']).toEqual(
      expect.objectContaining({ matricule: 'N.U', bureau_uuid: 'bur-macro' }),
    );
    expect(saisie['administratif']).not.toHaveProperty('division_uuid');
    expect(saisie['remuneration']).toEqual([
      { type_code: 'SALAIRE_BASE', percu: true },
      { type_code: 'FRAP', percu: false },
    ]);
    expect(saisie['comptes_bancaires']).toEqual([
      { banque_code: 'FBN', numero: '0001 2345 4821', principal: true },
    ]);
    expect(saisie['famille']).toEqual(expect.objectContaining({ nom_conjoint: null }));
    expect(photo).toBeNull();
    expect(cle).toMatch(/^[0-9a-f-]{36}$/);
    expect(piege).toBe('');
    expect(element.querySelector('.numero')?.textContent).toContain('DE-2026-AB2C-3DEF');
  });

  it("ramène à l'étape du champ refusé par l'API et garde la même clé d'idempotence", async () => {
    const refus = new HttpErrorResponse({
      status: 422,
      error: {
        status: 422,
        title: 'Données invalides',
        type: 'x',
        erreurs: { 'demande.identite.email': ["L'adresse est déjà utilisée."] },
      },
    });
    const { fixture, element, formulaire, service } = rendre({
      envoi: () => throwError(() => refus),
    });
    await fixture.whenStable();
    fixture.detectChanges();
    remplir(formulaire);
    formulaire.patchValue({ remuneration: { SALAIRE_BASE: false } });

    (fixture.componentInstance as unknown as { envoyer(): void }).envoyer();
    fixture.detectChanges();
    expect(await etapeCourante(element)).toBe('Identité');
    expect(element.textContent).toContain("L'adresse est déjà utilisée.");

    (fixture.componentInstance as unknown as { envoyer(): void }).envoyer();
    const cles = service.soumettre.mock.calls.map((appel) => (appel as unknown[])[2]);
    expect(cles[0]).toBe(cles[1]);
  });

  it('complète une demande avec le jeton du courriel', async () => {
    const { fixture, element, formulaire, service } = rendre({ jeton: 'jeton-fictif' });
    await fixture.whenStable();
    fixture.detectChanges();
    expect(element.querySelector('h1')?.textContent).toContain('Compléter ma demande');

    remplir(formulaire);
    formulaire.patchValue({ remuneration: { SALAIRE_BASE: false } });
    (fixture.componentInstance as unknown as { envoyer(): void }).envoyer();

    expect(service.completer).toHaveBeenCalledWith('jeton-fictif', expect.anything(), null, '');
    expect(service.soumettre).not.toHaveBeenCalled();
  });

  it('annonce un lien de complément expiré', async () => {
    const expire = new HttpErrorResponse({ status: 410 });
    const { fixture, element, formulaire } = rendre({
      jeton: 'ancien',
      envoi: () => throwError(() => expire),
    });
    await fixture.whenStable();
    remplir(formulaire);
    formulaire.patchValue({ remuneration: { SALAIRE_BASE: false } });
    (fixture.componentInstance as unknown as { envoyer(): void }).envoyer();
    fixture.detectChanges();

    expect(element.querySelector('h1')?.textContent).toContain('Lien expiré');
  });

  it('accepte une photo JPEG et refuse un autre format ou plus de 5 Mo', async () => {
    const { fixture, element } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    const champ = element.querySelector<HTMLInputElement>('#f-photo')!;
    const choisir = (fichier: File) => {
      Object.defineProperty(champ, 'files', { value: [fichier], configurable: true });
      champ.dispatchEvent(new Event('change'));
      fixture.detectChanges();
    };

    choisir(new File(['x'], 'scan.pdf', { type: 'application/pdf' }));
    expect(element.querySelector('.photo [role="alert"]')?.textContent).toContain('JPEG ou PNG');

    const lourde = new File(['x'], 'grande.jpg', { type: 'image/jpeg' });
    Object.defineProperty(lourde, 'size', { value: 6 * 1024 * 1024 });
    choisir(lourde);
    expect(element.querySelector('.photo [role="alert"]')?.textContent).toContain('5 Mo');

    choisir(new File(['x'.repeat(2048)], 'photo.jpg', { type: 'image/jpeg' }));
    expect(element.querySelector('.photo [role="alert"]')).toBeNull();
    expect(element.querySelector('.photo__aide')?.textContent).toContain('photo.jpg · 2 Ko');
    expect(element.textContent).toContain('Changer la photo');

    Array.from(element.querySelectorAll<HTMLButtonElement>('.photo button'))
      .find((b) => b.textContent?.trim() === 'Retirer')!
      .click();
    fixture.detectChanges();
    expect(element.textContent).toContain('Choisir une photo');
  });

  it("ouvre l'appareil photo du téléphone quand la caméra du navigateur n'est pas disponible", async () => {
    const { fixture, element } = rendre();
    await fixture.whenStable();
    fixture.detectChanges();
    const camera = element.querySelector<HTMLInputElement>('input[capture="user"]')!;
    const clic = vi.spyOn(camera, 'click').mockImplementation(() => undefined);

    Array.from(element.querySelectorAll<HTMLButtonElement>('.photo button'))
      .find((b) => b.textContent?.includes('Prendre une photo'))!
      .click();
    fixture.detectChanges();

    expect(clic).toHaveBeenCalled();
    expect(element.querySelector('pg-camera')).toBeNull();
  });
});

describe('messageCamera', () => {
  it.each([
    ['NotAllowedError', 'refusé'],
    ['NotFoundError', 'Aucune caméra'],
    ['NotReadableError', 'déjà utilisée'],
    ['AbortError', "n'a pas pu être ouverte"],
  ])('explique le refus %s', (nom, attendu) => {
    expect(messageCamera(new DOMException('', nom))).toContain(attendu);
  });
});
