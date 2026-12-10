import {
  Component,
  ElementRef,
  computed,
  effect,
  inject,
  input,
  signal,
  viewChild,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { rxResource } from '../../ui/ressource';
import {
  AbstractControl,
  FormArray,
  FormControl,
  FormGroup,
  FormRecord,
  NonNullableFormBuilder,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type { DemandeSaisie, Structure, ValeurReferentiel } from '../../api/types';
import { Icone } from '../../ui/icone';
import { CadrePublic } from '../cadre-public';
import { Camera, cameraDisponible } from './camera';
import { Accuse, DemandePubliqueService } from './demande-publique.service';
import {
  MATRICULE,
  NOM_PROPRE,
  ageMinimum,
  messageErreur,
  pasDansLeFutur,
  telephoneCongolais,
} from './saisie';

export const ETAPES = [
  'Identité',
  'Situation administrative',
  'Formation',
  'Rémunération',
  'Comptes bancaires',
  'Famille',
  'Position et envoi',
] as const;

/** Étape où corriger une erreur renvoyée par l'API (« demande.famille.nom_conjoint » → Famille). */
const ETAPE_DU_BLOC: Record<string, number> = {
  identite: 0,
  photo: 0,
  administratif: 1,
  formation: 2,
  remuneration: 3,
  comptes_bancaires: 4,
  famille: 5,
  position: 6,
  confirmation_exactitude: 6,
};

const PHOTO_MAX_OCTETS = 5 * 1024 * 1024;

/**
 * Formulaire public d'enregistrement d'un agent (module 2), en 7 étapes.
 * Avec un jeton (lien reçu par courriel), il sert à renvoyer une demande à compléter.
 */
@Component({
  selector: 'pg-enregistrement',
  imports: [ReactiveFormsModule, RouterLink, CadrePublic, Icone, Camera],
  templateUrl: './enregistrement.html',
  styleUrl: './enregistrement.scss',
})
export class Enregistrement {
  private readonly service = inject(DemandePubliqueService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre « jeton » du lien de complément ; absent pour une première demande. */
  readonly jeton = input<string>();

  protected readonly etapes = ETAPES;
  protected readonly etape = signal(0);
  protected readonly referentiels = rxResource({ stream: () => this.service.referentiels() });

  protected readonly formulaire = this.fb.group({
    identite: this.fb.group({
      nom: ['', this.nomPropre()],
      postnom: ['', this.nomPropre()],
      prenom: ['', this.nomPropre()],
      sexe: ['', Validators.required],
      date_naissance: ['', [Validators.required, ageMinimum(16)]],
      ville_naissance: ['', Validators.maxLength(100)],
      pays_naissance: ['République démocratique du Congo', Validators.maxLength(100)],
      telephone: ['', [Validators.required, telephoneCongolais]],
      email: ['', [Validators.required, Validators.email, Validators.maxLength(254)]],
      adresse: ['', Validators.maxLength(500)],
    }),
    administratif: this.fb.group({
      sans_matricule: [false],
      matricule: ['', [Validators.required, Validators.pattern(MATRICULE)]],
      division_uuid: ['', Validators.required],
      bureau_uuid: ['', Validators.required],
      grade_actuel_code: [''],
      grade_engagement_code: [''],
      date_arrete_admission: ['', pasDansLeFutur],
      reference_arrete_admission: ['', Validators.maxLength(255)],
      reference_avancement_grade: ['', Validators.maxLength(255)],
      reference_commission_affectation: ['', Validators.maxLength(255)],
      date_commission_affectation: ['', pasDansLeFutur],
    }),
    formation: this.fb.group({
      niveau_etudes_code: [''],
      domaine_etudes: ['', Validators.maxLength(255)],
      formation_complementaire: ['', Validators.maxLength(500)],
      besoin_formation: [false],
      domaine_formation_souhaite: ['', Validators.maxLength(255)],
    }),
    /** Une réponse (perçu : oui ou non) par type de rémunération actif. */
    remuneration: new FormRecord<FormControl<boolean | null>>({}),
    comptes_bancaires: this.fb.array<FormGroup>([]),
    famille: this.fb.group({
      etat_civil_code: ['', Validators.required],
      nom_conjoint: ['', Validators.maxLength(200)],
      contact_famille: ['', telephoneCongolais],
      nombre_enfants: [0, [Validators.required, Validators.min(0), Validators.max(30)]],
      enfants: this.fb.array<FormGroup>([]),
    }),
    position: this.fb.group({
      position_administrative_code: ['', Validators.required],
      reference_arrete_transfert: ['', Validators.maxLength(255)],
      date_arrete_transfert: ['', pasDansLeFutur],
    }),
    confirmation_exactitude: [false, Validators.requiredTrue],
    /** Champ piège : invisible, il doit rester vide (les robots le remplissent). */
    champ_piege: [''],
  });

  protected readonly photo = signal<File | null>(null);
  protected readonly apercu = signal<string | null>(null);
  protected readonly erreurPhoto = signal<string | null>(null);

  protected readonly tente = signal(false);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  /** Erreurs de l'API par champ, avec le chemin du contrat sans « demande. ». */
  protected readonly erreursServeur = signal<Record<string, string[]>>({});
  protected readonly accuse = signal<Accuse | null>(null);
  protected readonly expire = signal(false);
  /** Gardée tant que l'envoi n'a pas abouti : un renvoi ne crée pas de doublon. */
  private cleIdempotence: string | null = null;

  private readonly valeur = toSignal(this.formulaire.valueChanges, {
    initialValue: this.formulaire.getRawValue(),
  });

  protected readonly divisions = computed<Structure[]>(
    () => this.referentiels.value()?.structures?.enfants ?? [],
  );
  protected readonly bureaux = computed<Structure[]>(() => {
    const division = this.valeur().administratif?.division_uuid;
    return this.divisions().find((d) => d.uuid === division)?.enfants ?? [];
  });
  protected readonly typesRemuneration = computed<ValeurReferentiel[]>(
    () => this.referentiels.value()?.types_remuneration ?? [],
  );
  protected readonly etatsCivils = computed(() => this.referentiels.value()?.etats_civils ?? []);
  protected readonly conjointRequis = computed(() => {
    const code = this.valeur().famille?.etat_civil_code;
    return !!this.etatsCivils().find((e) => e.code === code)?.attributs?.['exige_conjoint'];
  });
  /** Un élément perçu versé sur un compte impose au moins un compte bancaire. */
  protected readonly compteRequis = computed(() => {
    const reponses = this.valeur().remuneration ?? {};
    return this.typesRemuneration().some((t) => reponses[t.code] && t.attributs?.['exige_compte']);
  });

  constructor() {
    // Les questions de rémunération suivent le référentiel.
    effect(() => {
      const groupe = this.formulaire.controls.remuneration;
      for (const type of this.typesRemuneration()) {
        if (!groupe.contains(type.code)) {
          groupe.addControl(type.code, new FormControl<boolean | null>(null, Validators.required));
        }
      }
    });

    const admin = this.formulaire.controls.administratif.controls;
    admin.sans_matricule.valueChanges.subscribe((sans) => {
      if (sans) {
        admin.matricule.setValue('');
        admin.matricule.disable();
      } else {
        admin.matricule.enable();
      }
    });
    admin.division_uuid.valueChanges.subscribe(() => admin.bureau_uuid.setValue(''));
  }

  // --- Navigation entre les étapes ---

  protected suivante(): void {
    this.tente.set(true);
    if (this.etapeValide(this.etape())) {
      this.tente.set(false);
      this.allerA(this.etape() + 1);
    }
  }

  protected precedente(): void {
    this.allerA(this.etape() - 1);
  }

  protected allerA(etape: number): void {
    this.etape.set(Math.max(0, Math.min(ETAPES.length - 1, etape)));
    if (typeof window !== 'undefined' && typeof window.scrollTo === 'function') {
      window.scrollTo({ top: 0 });
    }
  }

  /** Contrôles d'une étape, y compris les règles croisées. */
  protected etapeValide(etape: number): boolean {
    const f = this.formulaire.controls;
    const blocs: AbstractControl[][] = [
      [f.identite],
      [f.administratif],
      [f.formation],
      [f.remuneration],
      [f.comptes_bancaires],
      [f.famille],
      [f.position, f.confirmation_exactitude],
    ];
    blocs[etape].forEach((c) => c.markAllAsTouched());
    return blocs[etape].every((c) => c.valid) && this.reglesCroisees(etape).length === 0;
  }

  /** Règles qui ne tiennent pas dans un seul champ, comme à l'API. */
  protected reglesCroisees(etape: number): string[] {
    const v = this.formulaire.getRawValue();
    const erreurs: string[] = [];
    if (etape === 0 && this.erreurPhoto()) {
      erreurs.push(this.erreurPhoto()!);
    }
    if (
      etape === 2 &&
      v.formation.besoin_formation &&
      !v.formation.domaine_formation_souhaite.trim()
    ) {
      erreurs.push('Précisez le domaine de formation souhaité.');
    }
    if (etape === 4 && this.compteRequis() && v.comptes_bancaires.length === 0) {
      erreurs.push(
        'Indiquez au moins un compte bancaire : un élément que vous percevez y est versé.',
      );
    }
    if (etape === 5) {
      if (this.conjointRequis() && !v.famille.nom_conjoint.trim()) {
        erreurs.push('Le nom du conjoint est obligatoire pour une personne mariée.');
      }
      if (v.famille.enfants.length > v.famille.nombre_enfants) {
        erreurs.push("La liste compte plus d'enfants que le nombre déclaré.");
      }
    }
    return erreurs;
  }

  // --- Listes dynamiques ---

  protected get comptes(): FormArray<FormGroup> {
    return this.formulaire.controls.comptes_bancaires;
  }

  protected get enfants(): FormArray<FormGroup> {
    return this.formulaire.controls.famille.controls.enfants;
  }

  protected ajouterCompte(): void {
    this.comptes.push(
      this.fb.group({
        banque_code: ['', Validators.required],
        numero: [
          '',
          [
            Validators.required,
            Validators.minLength(5),
            Validators.maxLength(34),
            Validators.pattern(/^[A-Za-z0-9 -]+$/),
          ],
        ],
        principal: [this.comptes.length === 0],
      }),
    );
  }

  protected ajouterEnfant(): void {
    this.enfants.push(
      this.fb.group({
        nom_complet: ['', [Validators.required, Validators.maxLength(200)]],
        date_naissance: ['', pasDansLeFutur],
      }),
    );
  }

  // --- Photo ---

  protected readonly survolPhoto = signal(false);
  private readonly champPhoto = viewChild<ElementRef<HTMLInputElement>>('fichierPhoto');
  protected readonly taillePhoto = computed(() => {
    const octets = this.photo()?.size ?? 0;
    return octets < 1024 * 1024
      ? `${Math.max(1, Math.round(octets / 1024))} Ko`
      : `${(octets / 1024 / 1024).toFixed(1).replace('.', ',')} Mo`;
  });

  protected choisirPhoto(evenement: Event): void {
    this.prendrePhoto((evenement.target as HTMLInputElement).files?.[0] ?? null);
  }

  protected deposerPhoto(evenement: DragEvent): void {
    evenement.preventDefault();
    this.survolPhoto.set(false);
    this.prendrePhoto(evenement.dataTransfer?.files?.[0] ?? null);
  }

  /** Prise de vue directe : caméra dans la page, sinon appareil photo du téléphone (capture). */
  protected readonly cameraOuverte = signal(false);
  private readonly champCamera = viewChild<ElementRef<HTMLInputElement>>('fichierCamera');

  protected ouvrirCamera(): void {
    if (cameraDisponible()) {
      this.cameraOuverte.set(true);
    } else {
      this.champCamera()?.nativeElement.click();
    }
  }

  protected photoPrise(fichier: File): void {
    this.cameraOuverte.set(false);
    this.prendrePhoto(fichier);
  }

  protected retirerPhoto(): void {
    this.prendrePhoto(null);
    const champ = this.champPhoto()?.nativeElement;
    if (champ) {
      champ.value = '';
    }
  }

  private prendrePhoto(fichier: File | null): void {
    this.erreurPhoto.set(null);
    this.photo.set(null);
    const ancien = this.apercu();
    if (ancien && typeof URL.revokeObjectURL === 'function') {
      URL.revokeObjectURL(ancien);
    }
    this.apercu.set(null);
    if (!fichier) {
      return;
    }
    if (!['image/jpeg', 'image/png'].includes(fichier.type)) {
      this.erreurPhoto.set('La photo doit être au format JPEG ou PNG.');
    } else if (fichier.size > PHOTO_MAX_OCTETS) {
      this.erreurPhoto.set('La photo ne peut pas dépasser 5 Mo.');
    } else {
      this.photo.set(fichier);
      if (typeof URL.createObjectURL === 'function') {
        this.apercu.set(URL.createObjectURL(fichier));
      }
    }
  }

  // --- Envoi ---

  protected envoyer(): void {
    this.tente.set(true);
    const invalide = ETAPES.findIndex((_, i) => !this.etapeValide(i));
    if (invalide !== -1) {
      this.erreur.set(`Vérifiez l'étape « ${ETAPES[invalide]} » avant d'envoyer.`);
      this.allerA(invalide);
      return;
    }
    if (this.envoi()) {
      return;
    }

    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursServeur.set({});
    const saisie = this.saisie();
    const piege = this.formulaire.controls.champ_piege.value;
    const jeton = this.jeton();
    this.cleIdempotence ??= crypto.randomUUID();

    const envoi$ = jeton
      ? this.service.completer(jeton, saisie, this.photo(), piege)
      : this.service.soumettre(saisie, this.photo(), this.cleIdempotence, piege);

    envoi$.subscribe({
      next: (accuse) => {
        this.envoi.set(false);
        this.cleIdempotence = null;
        this.accuse.set(accuse);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.signaler(e);
      },
    });
  }

  private signaler(e: unknown): void {
    const code = statut(e);
    if (code === 410) {
      this.expire.set(true);
    } else if (code === 422) {
      const erreurs: Record<string, string[]> = {};
      for (const [champ, messages] of Object.entries(probleme(e)?.erreurs ?? {})) {
        erreurs[champ.replace(/^demande\./, '')] = messages;
      }
      this.erreursServeur.set(erreurs);
      const blocs = Object.keys(erreurs).map((c) => ETAPE_DU_BLOC[c.split('.')[0]] ?? 6);
      this.erreur.set(
        erreurs['solution_defi']?.[0] ??
          'Certaines informations ont été refusées : corrigez les champs signalés.',
      );
      this.allerA(Math.min(...blocs));
    } else if (code === 429) {
      this.erreur.set(
        "Trop d'envois depuis ce poste ou pour ce numéro de téléphone. Réessayez plus tard.",
      );
    } else {
      this.erreur.set(
        "L'envoi n'a pas abouti (connexion interrompue ?). Vos réponses sont conservées : renvoyez le formulaire.",
      );
    }
  }

  /** Saisie au format DemandeSaisie du contrat. */
  private saisie(): DemandeSaisie {
    const v = this.formulaire.getRawValue();
    const vide = (texte: string) => (texte.trim() === '' ? undefined : texte.trim());
    const { division_uuid: _division, sans_matricule, ...administratif } = v.administratif;

    return {
      identite: {
        ...v.identite,
        sexe: v.identite.sexe as 'M' | 'F',
        ville_naissance: vide(v.identite.ville_naissance),
        pays_naissance: vide(v.identite.pays_naissance),
        adresse: vide(v.identite.adresse),
      },
      administratif: {
        matricule: sans_matricule ? 'N.U' : administratif.matricule,
        bureau_uuid: administratif.bureau_uuid,
        grade_actuel_code: vide(administratif.grade_actuel_code),
        grade_engagement_code: vide(administratif.grade_engagement_code),
        date_arrete_admission: vide(administratif.date_arrete_admission),
        reference_arrete_admission: vide(administratif.reference_arrete_admission),
        reference_avancement_grade: vide(administratif.reference_avancement_grade),
        reference_commission_affectation: vide(administratif.reference_commission_affectation),
        date_commission_affectation: vide(administratif.date_commission_affectation),
      },
      formation: {
        niveau_etudes_code: vide(v.formation.niveau_etudes_code),
        domaine_etudes: vide(v.formation.domaine_etudes),
        formation_complementaire: vide(v.formation.formation_complementaire),
        besoin_formation: v.formation.besoin_formation,
        domaine_formation_souhaite: v.formation.besoin_formation
          ? vide(v.formation.domaine_formation_souhaite)
          : undefined,
      },
      remuneration: Object.entries(v.remuneration).map(([type_code, percu]) => ({
        type_code,
        percu: !!percu,
      })),
      comptes_bancaires: v.comptes_bancaires.map((c) => ({
        banque_code: c['banque_code'],
        numero: c['numero'],
        principal: !!c['principal'],
      })),
      famille: {
        etat_civil_code: v.famille.etat_civil_code as DemandeSaisie['famille']['etat_civil_code'],
        nom_conjoint: this.conjointRequis() ? vide(v.famille.nom_conjoint) : null,
        contact_famille: vide(v.famille.contact_famille),
        nombre_enfants: v.famille.nombre_enfants,
        enfants: v.famille.enfants.map((e) => ({
          nom_complet: e['nom_complet'],
          date_naissance: vide(e['date_naissance']) ?? null,
        })),
      },
      position: {
        position_administrative_code: v.position.position_administrative_code,
        reference_arrete_transfert: vide(v.position.reference_arrete_transfert),
        date_arrete_transfert: vide(v.position.date_arrete_transfert),
      },
      confirmation_exactitude: true,
    };
  }

  // --- Affichage des erreurs ---

  /** Message à afficher sous un champ : celui de l'API, sinon celui du contrôle après une tentative. */
  protected message(chemin: string): string | null {
    const serveur = this.erreursServeur()[chemin]?.[0];
    if (serveur) {
      return serveur;
    }
    const controle = this.formulaire.get(chemin);
    return controle && controle.invalid && (controle.touched || this.tente())
      ? messageErreur(controle.errors)
      : null;
  }

  protected identifiant(chemin: string): string {
    return 'champ-' + chemin.replace(/\./g, '-');
  }

  private nomPropre() {
    return [
      Validators.required,
      Validators.minLength(2),
      Validators.maxLength(100),
      Validators.pattern(NOM_PROPRE),
    ];
  }
}
