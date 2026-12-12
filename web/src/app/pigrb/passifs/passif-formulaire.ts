import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { NaturePassif, Passif, PassifSaisie } from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { RegistreService } from '../registre/registre.service';
import { LIBELLES_NATURE_PASSIF } from './libelles';
import { PassifsService } from './passifs.service';

type Champ =
  | 'intitule'
  | 'description'
  | 'beneficiaire'
  | 'montant_maximal'
  | 'probabilite_appel'
  | 'periode_reference';

/**
 * Enregistrement ou modification d'un passif éventuel. Les montants sont saisis en texte (virgule
 * décimale admise par l'API) ; le montant appelé n'est saisi qu'à la création, ensuite il ne
 * change que par l'action « Enregistrer un appel » de la fiche. L'API valide tout.
 */
@Component({
  selector: 'pg-passif-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './passif-formulaire.html',
  styleUrls: ['../registre/risque-formulaire.scss', './passifs.scss'],
})
export class PassifFormulaire {
  private readonly service = inject(PassifsService);
  private readonly registre = inject(RegistreService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route, absent en création. */
  readonly uuid = input<string>();

  protected readonly libellesNature = LIBELLES_NATURE_PASSIF;
  protected readonly natures = Object.keys(LIBELLES_NATURE_PASSIF) as NaturePassif[];

  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });
  protected readonly existant = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<Passif | null> =>
      params ? this.service.lire(params) : of(null),
  });
  protected readonly fiches = rxResource({
    stream: () =>
      this.registre.lister(
        {
          q: '',
          famille: '',
          categorie: '',
          statut_circuit: 'VALIDE',
          horizon: '',
          mes_fiches: false,
          tri: 'reference',
          page: 1,
        },
        100,
      ),
  });

  protected readonly formulaire = this.fb.group({
    intitule: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    nature: ['GARANTIE' as NaturePassif, Validators.required],
    description: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(10000)]],
    beneficiaire: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(255)]],
    institution: ['', Validators.maxLength(255)],
    fondement: ['', Validators.maxLength(500)],
    date_octroi: [''],
    date_echeance: [''],
    montant_maximal: ['', [Validators.required, Validators.pattern(/^[\d\s  ]+([.,]\d+)?$/)]],
    montant_appele: ['', Validators.pattern(/^[\d\s  ]*([.,]\d+)?$/)],
    probabilite_appel: ['', Validators.pattern(/^\d{1,3}([.,]\d+)?$/)],
    justification_probabilite: ['', Validators.maxLength(5000)],
    source: ['', Validators.maxLength(500)],
    periode_reference: [String(new Date().getFullYear()), Validators.pattern(/^(19|20)\d{2}$/)],
    fiche_uuid: [''],
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);

  protected readonly titre = computed(() =>
    this.uuid()
      ? `Modifier ${this.existant.value()?.reference ?? 'le passif'}`
      : 'Nouveau passif éventuel',
  );

  /** Fiches proposées : risques validés, plus la fiche déjà liée si elle n'en fait pas partie. */
  protected readonly choixFiches = computed(() => {
    const liste = (this.fiches.value()?.donnees ?? []).map((f) => ({
      uuid: f.uuid,
      reference: f.reference,
      intitule: f.intitule,
    }));
    const liee = this.existant.value()?.fiche;
    return liee && !liste.some((f) => f.uuid === liee.uuid) ? [liee, ...liste] : liste;
  });

  constructor() {
    // Préremplissage en modification, une seule fois à l'arrivée du passif.
    let rempli = false;
    effect(() => {
      const p = this.existant.value();
      if (!p || rempli) {
        return;
      }
      rempli = true;
      this.formulaire.setValue({
        intitule: p.intitule,
        nature: p.nature,
        description: p.description,
        beneficiaire: p.beneficiaire,
        institution: p.institution ?? '',
        fondement: p.fondement ?? '',
        date_octroi: p.date_octroi ?? '',
        date_echeance: p.date_echeance ?? '',
        montant_maximal: String(p.montant_maximal).replace('.', ','),
        montant_appele: String(p.montant_appele).replace('.', ','),
        probabilite_appel:
          p.probabilite_appel === null ? '' : String(p.probabilite_appel).replace('.', ','),
        justification_probabilite: p.justification_probabilite ?? '',
        source: p.source ?? '',
        periode_reference: p.periode_reference ?? '',
        fiche_uuid: p.fiche?.uuid ?? '',
      });
      this.formulaire.controls.montant_appele.disable();
    });
  }

  protected invalide(champ: Champ): boolean {
    const c = this.formulaire.controls[champ];
    return c.invalid && (c.touched || c.dirty);
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    const v = this.formulaire.getRawValue();
    const texte = (x: string): string | null => x.trim() || null;
    const saisie: PassifSaisie = {
      intitule: v.intitule.trim(),
      nature: v.nature,
      description: v.description.trim(),
      beneficiaire: v.beneficiaire.trim(),
      institution: texte(v.institution),
      fondement: texte(v.fondement),
      date_octroi: texte(v.date_octroi),
      date_echeance: texte(v.date_echeance),
      montant_maximal: v.montant_maximal.trim(),
      probabilite_appel: texte(v.probabilite_appel),
      justification_probabilite: texte(v.justification_probabilite),
      source: texte(v.source),
      periode_reference: texte(v.periode_reference),
      fiche_uuid: texte(v.fiche_uuid),
    };
    const existant = this.existant.value();
    const requete = existant
      ? this.service.modifier(existant, saisie)
      : this.service.creer({ ...saisie, montant_appele: texte(v.montant_appele) });
    this.envoi.set(true);
    this.erreur.set(null);
    this.versionDepassee.set(false);
    requete.subscribe({
      next: (p) => void this.router.navigate(['/passifs', p.uuid]),
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.values(p?.erreurs ?? {}).flat();
        this.erreur.set(
          champs.length ? champs.join(' ') : (p?.detail ?? 'Le passif n’a pas pu être enregistré.'),
        );
      },
    });
  }
}
