import {
  Component,
  ElementRef,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
  viewChild,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable, of } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  AgregationModele,
  CoefficientSaisie,
  ModeleSimulation,
  TypeCoefficient,
} from '../../api/types-pigrb';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_TYPE_COEFFICIENT, nombre } from './libelles';
import { SimulationsService } from './simulations.service';

/** Coefficient en édition (valeur en texte : virgule décimale admise par l'API). */
interface LigneCoefficient {
  variable_source: string;
  variable_cible: string;
  type: TypeCoefficient;
  valeur: string;
  retard: string;
  justification: string;
  origine: string;
  statut: 'PROVISOIRE' | 'VALIDE';
}

interface Entete {
  code: string;
  libelle: string;
  description: string;
  agregation: AgregationModele;
}

/**
 * Modèle de transmission : coefficients (lecture pour tous, édition pour qui détient
 * pigrb.methode.gerer), création quand l'adresse ne porte pas d'identifiant. La liste des
 * coefficients est envoyée entière et remplace la précédente, sous If-Match.
 */
@Component({
  selector: 'pg-modele-page',
  imports: [FormsModule, RouterLink, Exporter, Icone],
  templateUrl: './modele-page.html',
  styleUrls: ['../registre/risque-page.scss', '../donnees/donnees.scss', './simulations.scss'],
})
export class ModelePage {
  private readonly service = inject(SimulationsService);
  private readonly router = inject(Router);

  /** Paramètre de route, absent en création. */
  readonly uuid = input<string>();

  protected readonly libellesType = LIBELLES_TYPE_COEFFICIENT;
  protected readonly types = Object.keys(LIBELLES_TYPE_COEFFICIENT) as TypeCoefficient[];
  protected readonly nombre = nombre;

  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });
  protected readonly modele = rxResource({
    params: () => this.uuid(),
    stream: ({ params }): Observable<ModeleSimulation | null> =>
      params ? this.service.lireModele(params) : of(null),
  });
  protected readonly refTCoefficients = viewChild<ElementRef<HTMLTableElement>>('tCoefficients');

  protected readonly libelleVariable = computed(() => {
    const m = new Map<string, string>();
    for (const v of this.catalogue.value()?.variables ?? []) {
      m.set(v.code, `${v.libelle} (${v.unite_libelle})`);
    }
    return m;
  });

  protected readonly peutGerer = computed(
    () => this.catalogue.value()?.peut_gerer_modeles ?? false,
  );

  /** En création, l'édition est ouverte d'office. */
  protected readonly entete = signal<Entete | null>(null);
  protected readonly lignes = signal<LigneCoefficient[] | null>(null);
  protected readonly enEdition = computed(() => this.lignes() !== null);

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  constructor() {
    // Création : l'édition s'ouvre une fois les paramètres de route connus.
    let ouvert = false;
    effect(() => {
      if (!ouvert && !this.uuid()) {
        ouvert = true;
        untracked(() => this.ouvrirCreation());
      }
    });
  }

  private ouvrirCreation(): void {
    this.entete.set({ code: '', libelle: '', description: '', agregation: 'ADDITIF' });
    this.lignes.set([]);
    this.ajouterLigne();
  }

  protected modifier(m: ModeleSimulation): void {
    this.effacer();
    this.entete.set({
      code: m.code,
      libelle: m.libelle,
      description: m.description ?? '',
      agregation: m.agregation,
    });
    this.lignes.set(
      m.coefficients.map((c) => ({
        variable_source: c.variable_source,
        variable_cible: c.variable_cible,
        type: c.type,
        valeur: String(c.valeur).replace('.', ','),
        retard: String(c.retard),
        justification: c.justification ?? '',
        origine: c.origine ?? '',
        statut: c.statut,
      })),
    );
  }

  protected annuler(): void {
    if (!this.uuid()) {
      void this.router.navigate(['/simulations/modeles']);
      return;
    }
    this.entete.set(null);
    this.lignes.set(null);
    this.effacer();
  }

  protected changerEntete<K extends keyof Entete>(champ: K, valeur: Entete[K]): void {
    this.entete.update((e) => (e ? { ...e, [champ]: valeur } : e));
  }

  protected ajouterLigne(): void {
    this.lignes.update((l) => [
      ...(l ?? []),
      {
        variable_source: '',
        variable_cible: '',
        type: 'ELASTICITE',
        valeur: '',
        retard: '0',
        justification: '',
        origine: '',
        statut: 'PROVISOIRE',
      },
    ]);
  }

  protected changer<K extends keyof LigneCoefficient>(
    i: number,
    champ: K,
    valeur: LigneCoefficient[K],
  ): void {
    this.lignes.update((l) => (l ?? []).map((x, n) => (n === i ? { ...x, [champ]: valeur } : x)));
  }

  protected retirer(i: number): void {
    this.lignes.update((l) => (l ?? []).filter((_, n) => n !== i));
  }

  protected enregistrer(): void {
    const entete = this.entete();
    const lignes = this.lignes() ?? [];
    if (!entete) {
      return;
    }
    if (!entete.libelle.trim() || (!this.uuid() && !entete.code.trim())) {
      this.erreur.set('Le code et le libellé du modèle sont obligatoires.');
      return;
    }
    if (lignes.some((l) => !l.variable_source || !l.variable_cible || !l.valeur.trim())) {
      this.erreur.set('Chaque coefficient doit indiquer la source, la cible et la valeur.');
      return;
    }
    const coefficients: CoefficientSaisie[] = lignes.map((l) => ({
      variable_source: l.variable_source,
      variable_cible: l.variable_cible,
      type: l.type,
      valeur: l.valeur.trim(),
      retard: Number(l.retard) || 0,
      justification: l.justification.trim() || null,
      origine: l.origine.trim() || null,
      statut: l.statut,
    }));
    const commun = {
      libelle: entete.libelle.trim(),
      description: entete.description.trim() || null,
      agregation: entete.agregation,
      coefficients,
    };
    const existant = this.modele.value();
    const requete = existant
      ? this.service.modifierModele(existant, commun)
      : this.service.creerModele({ ...commun, code: entete.code.trim().toUpperCase() });
    this.envoyer(requete, (m) => {
      if (!existant) {
        void this.router.navigate(['/simulations/modeles', m.uuid]);
        return;
      }
      this.modele.set(m);
      this.entete.set(null);
      this.lignes.set(null);
      this.annonce.set(
        'Modèle enregistré. Les versions déjà exécutées gardent leurs coefficients.',
      );
    });
  }

  protected basculerStatut(m: ModeleSimulation): void {
    const statut = m.statut === 'ACTIF' ? 'ARCHIVE' : 'ACTIF';
    this.envoyer(this.service.modifierModele(m, { statut }), (nouveau) => {
      this.modele.set(nouveau);
      this.annonce.set(statut === 'ARCHIVE' ? 'Modèle archivé.' : 'Modèle réactivé.');
    });
  }

  private envoyer<T>(requete: Observable<T>, succes: (reponse: T) => void): void {
    this.envoi.set(true);
    this.effacer();
    requete.subscribe({
      next: (reponse) => {
        this.envoi.set(false);
        succes(reponse);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.versionDepassee.set(statut(e) === 412);
        const p = probleme(e);
        const champs = Object.entries(p?.erreurs ?? {}).map(([cle, messages]) => {
          const m = /^coefficients\.(\d+)\./.exec(cle);
          return `${m ? `Coefficient ${Number(m[1]) + 1} : ` : ''}${messages.join(' ')}`;
        });
        this.erreur.set(
          champs.length
            ? champs.join(' ')
            : (p?.detail ?? 'L’opération n’a pas pu aboutir. Réessayez dans un instant.'),
        );
      },
    });
  }

  private effacer(): void {
    this.erreur.set(null);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }

  protected recharger(): void {
    this.annuler();
    this.modele.reload();
  }
}
