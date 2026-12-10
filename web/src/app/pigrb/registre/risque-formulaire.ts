import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { Structure } from '../../api/types';
import type { FicheRisque, FicheRisqueSaisie } from '../../api/types-pigrb';
import { SessionService } from '../../auth/session.service';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_HORIZON, LIBELLES_TENDANCE } from './libelles';
import { FicheVersionnee, RegistreService } from './registre.service';

interface OptionStructure {
  uuid: string;
  libelle: string;
}

/**
 * Saisie d'une fiche de risque : création (brouillon) ou modification par son auteur tant
 * qu'elle est en brouillon ou à corriger. L'API contrôle la cohérence de la nomenclature.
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
  protected readonly tendances = Object.entries(LIBELLES_TENDANCE);
  protected readonly aujourdhui = new Date().toISOString().slice(0, 10);

  protected readonly nomenclature = rxResource({ stream: () => this.service.nomenclature() });
  protected readonly arbre = rxResource({ stream: () => this.service.structures() });
  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<FicheVersionnee | null> =>
      params ? this.service.lire(params) : of(null),
  });

  protected readonly formulaire = this.fb.group({
    intitule: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    description: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(10000)]],
    date_identification: [this.aujourdhui, Validators.required],
    structure_uuid: ['', Validators.required],
    origine_identification: [''],
    famille_code: ['', Validators.required],
    categorie_code: ['', Validators.required],
    sous_categorie_code: [''],
    nature_origine_code: ['', Validators.required],
    nature_mode_code: [''],
    nature_caractere_code: [''],
    horizon_temporel: [1 as 1 | 3 | 5, Validators.required],
    date_debut_exposition: [''],
    date_fin_exposition: [''],
    periode_reference: [''],
    tendance: [''],
    statut_risque: ['ACTIF' as 'ACTIF' | 'INACTIF'],
    facteurs_declencheurs: [''],
    canaux_transmission: [''],
  });

  private readonly famille = toSignal(this.formulaire.controls.famille_code.valueChanges, {
    initialValue: '',
  });
  private readonly categorie = toSignal(this.formulaire.controls.categorie_code.valueChanges, {
    initialValue: '',
  });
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
    effect(() => {
      const lu = this.lecture.value();
      if (lu) {
        this.remplir(lu.fiche);
      }
    });
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      this.erreur.set('Certains champs obligatoires sont vides ou trop courts.');
      return;
    }
    const v = this.formulaire.getRawValue();
    const vide = (x: string): string | null => x.trim() || null;
    const saisie: FicheRisqueSaisie = {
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
      facteurs_declencheurs: vide(v.facteurs_declencheurs),
      canaux_transmission: vide(v.canaux_transmission),
    };
    const lu = this.lecture.value();
    const requete = lu
      ? this.service.modifier(lu.fiche.uuid, lu.version, saisie)
      : this.service.creer(saisie);

    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);
    requete.subscribe({
      next: (r) => {
        this.envoi.set(false);
        void this.router.navigate(['/risques', r.fiche.uuid]);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        this.versionDepassee.set(statut(e) === 412);
        this.erreur.set(
          p?.detail ??
            (statut(e) === 422
              ? 'Certaines valeurs sont invalides.'
              : 'La fiche n’a pas pu être enregistrée. Réessayez dans un instant.'),
        );
        this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
      },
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
      horizon_temporel: f.horizon_temporel,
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
