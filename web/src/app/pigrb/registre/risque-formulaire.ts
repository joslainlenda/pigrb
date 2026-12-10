import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, concat, concatMap, last, map, of, switchMap, toArray } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { Structure } from '../../api/types';
import type { FicheRisque, FicheRisqueSaisie, SourceSaisie } from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_CIRCUIT, LIBELLES_HORIZON, LIBELLES_TENDANCE } from './libelles';
import { FicheVersionnee, RegistreService } from './registre.service';

interface OptionStructure {
  uuid: string;
  libelle: string;
}

type ModeCollecte = SourceSaisie['type'];

/** Étape où l'envoi a échoué : la fiche peut exister alors que sa source ou sa soumission a échoué. */
type Etape = 'fiche' | 'sources' | 'soumission';

/**
 * Formulaire d'enregistrement d'un risque budgétaire, sur le modèle de la DEAMB :
 * 1. Identification, 2. Analyse initiale, 3. Traçabilité et source, puis des compléments
 * facultatifs issus du document de référence. En modification, les sources se gèrent dans
 * l'onglet Sources de la fiche. L'API contrôle la cohérence de la nomenclature.
 */
@Component({
  selector: 'pg-risque-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './risque-formulaire.html',
  styleUrl: './risque-formulaire.scss',
})
export class RisqueFormulaire {
  private readonly service = inject(RegistreService);
  private readonly session = inject(SessionService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route, absent en création. */
  readonly uuid = input<string>();

  protected readonly libellesHorizon = LIBELLES_HORIZON;
  protected readonly libellesCircuit = LIBELLES_CIRCUIT;
  protected readonly tendances = Object.entries(LIBELLES_TENDANCE);
  protected readonly aujourdhui = new Date().toISOString().slice(0, 10);

  protected readonly nomenclature = rxResource({ stream: () => this.service.nomenclature() });
  protected readonly arbre = rxResource({ stream: () => this.service.structures() });
  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<FicheVersionnee | null> =>
      params ? this.service.lire(params) : of(null),
  });
  /** Colonne de droite : mes dernières fiches. */
  protected readonly recents = rxResource({
    stream: () =>
      this.service
        .lister(
          {
            q: '',
            famille: '',
            categorie: '',
            statut_circuit: '',
            horizon: '',
            mes_fiches: true,
            tri: '-cree_le',
            page: 1,
          },
          5,
        )
        .pipe(map((p) => p.donnees)),
  });

  protected readonly formulaire = this.fb.group({
    // 1. Identification du risque
    intitule: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    description: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(10000)]],
    famille_code: ['', Validators.required],
    categorie_code: ['', Validators.required],
    sous_categorie_code: [''],
    nature_origine_code: ['', Validators.required],
    horizon_temporel: ['', Validators.required],
    structure_uuid: ['', Validators.required],
    date_identification: [this.aujourdhui, Validators.required],
    // 2. Analyse initiale (longueur libre)
    facteurs_declencheurs: ['', Validators.required],
    canaux_transmission: ['', Validators.required],
    // 4. Compléments facultatifs
    origine_identification: [''],
    nature_mode_code: [''],
    nature_caractere_code: [''],
    date_debut_exposition: [''],
    date_fin_exposition: [''],
    periode_reference: [''],
    tendance: [''],
    statut_risque: ['ACTIF' as 'ACTIF' | 'INACTIF'],
  });

  /** 3. Traçabilité et source : exigée à la création seulement. */
  protected readonly source = this.fb.group({
    mode: this.fb.control<ModeCollecte | ''>('', Validators.required),
    url: [''],
    institution: ['', [Validators.required, Validators.maxLength(200)]],
    date_consultation: [this.aujourdhui, Validators.required],
  });
  protected readonly fichiers = signal<File[]>([]);

  private readonly famille = toSignal(this.formulaire.controls.famille_code.valueChanges, {
    initialValue: '',
  });
  private readonly categorie = toSignal(this.formulaire.controls.categorie_code.valueChanges, {
    initialValue: '',
  });
  protected readonly mode = toSignal(this.source.controls.mode.valueChanges, { initialValue: '' });
  private readonly intitule = toSignal(this.formulaire.controls.intitule.valueChanges, {
    initialValue: '',
  });
  protected readonly longueurIntitule = computed(() => this.intitule().length);

  protected readonly categories = computed(
    () =>
      this.nomenclature.value()?.familles.find((f) => f.code === this.famille())?.categories ?? [],
  );
  protected readonly sousCategories = computed(
    () => this.categories().find((c) => c.code === this.categorie())?.sous_categories ?? [],
  );

  /** Structures où le compte peut saisir, en liste indentée (direction, divisions, bureaux). */
  protected readonly structures = computed<OptionStructure[]>(() => {
    const racine = this.arbre.value();
    const permises = new Set(this.session.perimetres('pigrb.risque.saisir'));
    const options: OptionStructure[] = [];
    const parcourir = (s: Structure, profondeur: number): void => {
      if (s.uuid && (!permises.size || permises.has(s.uuid))) {
        options.push({
          uuid: s.uuid,
          libelle: `${'   '.repeat(profondeur)}${s.code} · ${s.libelle}`,
        });
      }
      (s.enfants ?? []).forEach((e) => parcourir(e, profondeur + 1));
    };
    if (racine) {
      parcourir(racine, 0);
    }
    return options;
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly versionDepassee = signal(false);
  /** Fiche créée alors qu'une étape suivante (source, soumission) a échoué. */
  protected readonly ficheCreee = signal<FicheRisque | null>(null);

  /** La fiche lue n'est plus modifiable par ce compte (statut ou auteur). */
  protected readonly nonModifiable = computed(() => {
    const lu = this.lecture.value();
    return !!lu && !lu.fiche.actions.includes('modifier');
  });

  constructor() {
    // Changer de famille vide la catégorie, changer de catégorie vide la sous-catégorie.
    this.formulaire.controls.famille_code.valueChanges.subscribe(() => {
      this.formulaire.controls.categorie_code.setValue('');
    });
    this.formulaire.controls.categorie_code.valueChanges.subscribe(() => {
      this.formulaire.controls.sous_categorie_code.setValue('');
    });
    this.source.controls.mode.valueChanges.subscribe(() => this.fichiers.set([]));
    effect(() => {
      const lu = this.lecture.value();
      if (lu) {
        this.remplir(lu.fiche);
      }
    });
    // En création, la structure proposée est celle de l'affectation de l'agent, si elle est permise.
    effect(() => {
      const bureau = this.session.compte()?.agent?.bureau?.uuid;
      const champ = this.formulaire.controls.structure_uuid;
      if (
        !this.uuid() &&
        !champ.value &&
        bureau &&
        this.structures().some((s) => s.uuid === bureau)
      ) {
        champ.setValue(bureau);
      }
    });
  }

  protected choisirFichiers(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    this.fichiers.set(Array.from(champ.files ?? []));
  }

  protected reinitialiser(): void {
    this.formulaire.reset();
    this.source.reset();
    this.fichiers.set([]);
    this.erreur.set(null);
    this.erreursChamps.set([]);
  }

  /** Création (brouillon ou soumission directe) ou modification. */
  protected enregistrer(soumettre = false): void {
    const creation = !this.lecture.value();
    const sourceInvalide = creation ? this.verifierSource() : null;
    if (this.formulaire.invalid || sourceInvalide) {
      this.formulaire.markAllAsTouched();
      this.source.markAllAsTouched();
      this.erreur.set(
        this.formulaire.invalid
          ? 'Certains champs obligatoires sont vides ou trop courts.'
          : sourceInvalide,
      );
      return;
    }

    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);

    const lu = this.lecture.value();
    if (lu) {
      this.service.modifier(lu.fiche.uuid, lu.version, this.saisie()).subscribe({
        next: (r) => this.ouvrir(r.fiche.uuid),
        error: (e: unknown) => this.signalerErreur(e, 'fiche'),
      });
      return;
    }

    let etape: Etape = 'fiche';
    this.service
      .creer(this.saisie())
      .pipe(
        switchMap((creee) => {
          this.ficheCreee.set(creee.fiche);
          etape = 'sources';
          return concat(
            ...this.sources().map((s) =>
              this.service.ajouterSource(creee.fiche.uuid, s.saisie, s.fichier),
            ),
          ).pipe(
            toArray(),
            map(() => creee.fiche.uuid),
          );
        }),
        concatMap((uuid) => {
          if (!soumettre) {
            return of(uuid);
          }
          etape = 'soumission';
          // Relire la fiche pour sa version courante, puis la soumettre.
          return this.service.lire(uuid).pipe(
            switchMap((r) => this.service.transition(uuid, r.version, 'soumettre')),
            map(() => uuid),
          );
        }),
        last(),
      )
      .subscribe({
        next: (uuid) => this.ouvrir(uuid),
        error: (e: unknown) => this.signalerErreur(e, etape),
      });
  }

  protected recharger(): void {
    this.versionDepassee.set(false);
    this.erreur.set(null);
    this.lecture.reload();
  }

  protected invalide(champ: keyof typeof this.formulaire.controls): boolean {
    const c = this.formulaire.controls[champ];
    return c.touched && c.invalid;
  }

  protected sourceInvalide(champ: keyof typeof this.source.controls): boolean {
    const c = this.source.controls[champ];
    return c.touched && c.invalid;
  }

  protected jour(date: string): string {
    return JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z'));
  }

  /** Message d'erreur de la section 3, ou null si elle est complète. */
  private verifierSource(): string | null {
    const v = this.source.getRawValue();
    if (this.source.invalid) {
      return 'Complétez la section « Traçabilité et source ».';
    }
    if (v.date_consultation > this.aujourdhui) {
      return 'La date de réception ou de consultation ne peut pas être dans le futur.';
    }
    if (v.mode === 'EN_LIGNE' && !/^https?:\/\/\S+$/i.test(v.url.trim())) {
      return 'Indiquez l’adresse de la source (https://…).';
    }
    if (v.mode !== 'EN_LIGNE' && !this.fichiers().length) {
      return v.mode === 'DOCUMENT'
        ? 'Joignez au moins un document justificatif.'
        : 'Joignez le fichier à importer.';
    }
    return null;
  }

  /** Une source par lien, par document joint ou par fichier importé. */
  private sources(): { saisie: SourceSaisie; fichier: File | null }[] {
    const v = this.source.getRawValue();
    const mode = v.mode as ModeCollecte;
    const commun = {
      type: mode,
      institution: v.institution.trim(),
      date_consultation: v.date_consultation,
    };
    if (mode === 'EN_LIGNE') {
      return [{ saisie: { ...commun, url: v.url.trim() }, fichier: null }];
    }
    return this.fichiers().map((fichier) => ({ saisie: commun, fichier }));
  }

  private saisie(): FicheRisqueSaisie {
    const v = this.formulaire.getRawValue();
    const vide = (x: string): string | null => x.trim() || null;
    return {
      intitule: v.intitule.trim(),
      description: v.description.trim(),
      date_identification: v.date_identification,
      structure_uuid: v.structure_uuid,
      origine_identification: vide(v.origine_identification),
      famille_code: v.famille_code,
      categorie_code: v.categorie_code,
      sous_categorie_code: vide(v.sous_categorie_code),
      nature_origine_code: v.nature_origine_code,
      nature_mode_code: vide(v.nature_mode_code),
      nature_caractere_code: vide(v.nature_caractere_code),
      horizon_temporel: Number(v.horizon_temporel) as 1 | 3 | 5,
      date_debut_exposition: vide(v.date_debut_exposition),
      date_fin_exposition: vide(v.date_fin_exposition),
      periode_reference: vide(v.periode_reference),
      tendance: (vide(v.tendance) as FicheRisqueSaisie['tendance']) ?? null,
      statut_risque: v.statut_risque,
      facteurs_declencheurs: v.facteurs_declencheurs.trim(),
      canaux_transmission: v.canaux_transmission.trim(),
    };
  }

  private ouvrir(uuid: string): void {
    this.envoi.set(false);
    void this.router.navigate(['/risques', uuid]);
  }

  private signalerErreur(e: unknown, etape: Etape): void {
    this.envoi.set(false);
    const p = probleme(e);
    this.versionDepassee.set(statut(e) === 412);
    const detail =
      p?.detail ??
      (statut(e) === 422
        ? 'Certaines valeurs sont invalides.'
        : 'L’enregistrement n’a pas pu aboutir. Réessayez dans un instant.');
    const reference = this.ficheCreee()?.reference;
    this.erreur.set(
      etape === 'sources'
        ? `La fiche ${reference} a été créée en brouillon, mais la source n’a pas pu être ajoutée : ${detail} Complétez-la depuis l’onglet Sources de la fiche.`
        : etape === 'soumission'
          ? `La fiche ${reference} a été enregistrée en brouillon, mais n’a pas pu être soumise : ${detail}`
          : detail,
    );
    this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
  }

  private remplir(f: FicheRisque): void {
    // Dans l'ordre de la cascade : famille, puis catégorie, puis sous-catégorie.
    this.formulaire.patchValue({ famille_code: f.famille.code });
    this.formulaire.patchValue({ categorie_code: f.categorie.code });
    this.formulaire.patchValue({
      intitule: f.intitule,
      description: f.description,
      date_identification: f.date_identification,
      structure_uuid: f.structure.uuid,
      origine_identification: f.origine_identification ?? '',
      sous_categorie_code: f.sous_categorie?.code ?? '',
      nature_origine_code: f.nature_origine.code,
      nature_mode_code: f.nature_mode?.code ?? '',
      nature_caractere_code: f.nature_caractere?.code ?? '',
      horizon_temporel: String(f.horizon_temporel),
      date_debut_exposition: f.date_debut_exposition ?? '',
      date_fin_exposition: f.date_fin_exposition ?? '',
      periode_reference: f.periode_reference ?? '',
      tendance: f.tendance ?? '',
      statut_risque: f.statut_risque === 'INACTIF' ? 'INACTIF' : 'ACTIF',
      facteurs_declencheurs: f.facteurs_declencheurs ?? '',
      canaux_transmission: f.canaux_transmission ?? '',
    });
  }
}
