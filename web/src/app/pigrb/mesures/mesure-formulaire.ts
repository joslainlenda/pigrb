import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { MesureModification, StatutMesureRisque } from '../../api/types-pigrb';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { RegistreService } from '../registre/registre.service';
import { LIBELLES_STATUT_MESURE_RISQUE, STATUTS_CREATION } from './libelles';
import { MesureService, MesureVersionnee } from './mesure.service';

/**
 * Création (route `risques/:fiche/mesures/nouvelle`) ou modification (`mesures/:uuid/modifier`)
 * d'une mesure d'atténuation. Le statut ne se choisit qu'à la création ; ensuite, statut,
 * avancement et coût exécuté passent par les points de suivi de la page de la mesure.
 */
@Component({
  selector: 'pg-mesure-formulaire',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './mesure-formulaire.html',
  styleUrl: '../registre/risque-formulaire.scss',
})
export class MesureFormulaire {
  private readonly service = inject(MesureService);
  private readonly registre = inject(RegistreService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètres de route : la fiche pour une création, la mesure pour une modification. */
  readonly fiche = input<string>();
  readonly uuid = input<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_MESURE_RISQUE;
  protected readonly statutsCreation = STATUTS_CREATION;

  protected readonly existante = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<MesureVersionnee | null> =>
      params ? this.service.lire(params) : of(null),
  });
  protected readonly ficheLue = rxResource({
    params: () => this.fiche(),
    stream: ({ params }) => this.registre.lire(params),
  });
  protected readonly modification = computed(() => !!this.uuid());
  /** Fiche de retour : celle de la route, ou celle de la mesure modifiée. */
  protected readonly ficheRisque = computed(() => {
    const m = this.existante.value()?.mesure.fiche;
    const f = this.ficheLue.value()?.fiche;
    return m ?? (f ? { uuid: f.uuid, reference: f.reference, intitule: f.intitule } : undefined);
  });

  protected readonly formulaire = this.fb.group({
    intitule: ['', [Validators.required, Validators.maxLength(255)]],
    objectif: ['', Validators.maxLength(500)],
    description: ['', [Validators.required, Validators.maxLength(5000)]],
    responsable: ['', Validators.maxLength(255)],
    institution: ['', Validators.maxLength(255)],
    date_debut: [''],
    date_fin_prevue: [''],
    cout_estime: this.fb.control<number | null>(null, Validators.min(0)),
    periode_cout: [''],
    source_cout: ['', Validators.maxLength(255)],
    indicateur: [''],
    resultats: [''],
    commentaire: [''],
    statut: this.fb.control<StatutMesureRisque>('PLANIFIEE'),
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);

  constructor() {
    let rempli = false;
    effect(() => {
      const lue = this.existante.value();
      if (!lue || rempli) {
        return;
      }
      rempli = true;
      const m = lue.mesure;
      this.formulaire.patchValue({
        intitule: m.intitule,
        objectif: m.objectif ?? '',
        description: m.description,
        responsable: m.responsable ?? '',
        institution: m.institution ?? '',
        date_debut: m.date_debut ?? '',
        date_fin_prevue: m.date_fin_prevue ?? '',
        cout_estime: m.cout_estime,
        periode_cout: m.periode_cout ?? '',
        source_cout: m.source_cout ?? '',
        indicateur: m.indicateur ?? '',
        resultats: m.resultats ?? '',
        commentaire: m.commentaire ?? '',
        statut: m.statut,
      });
    });
  }

  protected invalide(champ: keyof typeof this.formulaire.controls): boolean {
    const c = this.formulaire.controls[champ];
    return c.invalid && c.touched;
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      this.erreur.set('Complétez les champs obligatoires.');
      return;
    }
    const v = this.formulaire.getRawValue();
    if (v.date_debut && v.date_fin_prevue && v.date_fin_prevue < v.date_debut) {
      this.erreur.set('La fin prévue ne peut pas précéder le début.');
      return;
    }
    const texte = (x: string): string | null => x.trim() || null;
    const saisie: MesureModification = {
      intitule: v.intitule.trim(),
      objectif: texte(v.objectif),
      description: v.description.trim(),
      responsable: texte(v.responsable),
      institution: texte(v.institution),
      date_debut: texte(v.date_debut),
      date_fin_prevue: texte(v.date_fin_prevue),
      cout_estime: v.cout_estime,
      periode_cout: texte(v.periode_cout),
      source_cout: texte(v.source_cout),
      indicateur: texte(v.indicateur),
      resultats: texte(v.resultats),
      commentaire: texte(v.commentaire),
    };
    const lue = this.existante.value();
    const fiche = this.fiche();
    let requete: Observable<MesureVersionnee>;
    if (lue) {
      requete = this.service.modifier(lue.mesure.uuid, lue.version, saisie);
    } else if (fiche) {
      requete = this.service.creer(fiche, {
        ...saisie,
        intitule: v.intitule.trim(),
        description: v.description.trim(),
        statut: v.statut === 'EN_COURS' ? 'EN_COURS' : 'PLANIFIEE',
      });
    } else {
      return;
    }
    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    requete.subscribe({
      next: (r) => void this.router.navigate(['/mesures', r.mesure.uuid]),
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        this.erreur.set(
          statut(e) === 412
            ? 'La mesure a été modifiée entre-temps : rechargez la page avant de réessayer.'
            : (p?.detail ??
                (statut(e) === 422
                  ? 'Certaines valeurs sont invalides.'
                  : 'L’enregistrement n’a pas abouti. Réessayez dans un instant.')),
        );
        this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
      },
    });
  }
}
