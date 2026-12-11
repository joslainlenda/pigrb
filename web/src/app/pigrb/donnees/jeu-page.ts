import { DatePipe } from '@angular/common';
import { Component, ElementRef, computed, inject, input, signal, viewChild } from '@angular/core';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type {
  ActionJeu,
  JeuDonnees,
  NatureObservation,
  ObservationSaisie,
} from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { DonneesService } from './donnees.service';
import { LIBELLES_ACTION_JEU, LIBELLES_NATURE, LIBELLES_STATUT_JEU, nombre } from './libelles';

const LIBELLES_HISTORIQUE: Record<string, string> = {
  creer: 'Jeu créé',
  modifier: 'Valeurs modifiées',
  importer: 'Fichier importé',
  soumettre: 'Soumis à validation',
  valider: 'Validé',
  rejeter: 'Rejeté',
  reprendre: 'Repris en brouillon',
};

/** Ligne du tableau en édition (valeur gardée en texte : virgule décimale admise par l'API). */
interface LigneSaisie {
  variable: string;
  periode: string;
  valeur: string;
  nature: NatureObservation;
  commentaire: string;
}

const CIRCUIT: ActionJeu[] = ['soumettre', 'valider', 'rejeter', 'reprendre'];

/**
 * Jeu de données : valeurs (modifiables par l'auteur en brouillon), import d'un fichier avec
 * son rapport d'erreurs, circuit de validation et historique. Les actions possibles viennent
 * de l'API, seule juge des droits ; les modifications partent sous If-Match.
 */
@Component({
  selector: 'pg-jeu-page',
  imports: [DatePipe, FormsModule, ReactiveFormsModule, RouterLink, Exporter, Icone],
  templateUrl: './jeu-page.html',
  styleUrls: ['../registre/risque-page.scss', './donnees.scss'],
})
export class JeuPage {
  private readonly service = inject(DonneesService);
  private readonly router = inject(Router);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_JEU;
  protected readonly libellesAction = LIBELLES_ACTION_JEU;
  protected readonly libellesNature = LIBELLES_NATURE;
  protected readonly natures = Object.keys(LIBELLES_NATURE) as NatureObservation[];
  protected readonly nombre = nombre;

  protected readonly jeu = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lireJeu(params),
  });
  protected readonly refTValeurs = viewChild<ElementRef<HTMLTableElement>>('tValeurs');
  protected readonly catalogue = rxResource({ stream: () => this.service.catalogue() });

  protected readonly circuit = computed(() =>
    CIRCUIT.filter((a) => this.jeu.value()?.actions.includes(a)),
  );
  protected peut(action: JeuDonnees['actions'][number]): boolean {
    return this.jeu.value()?.actions.includes(action) ?? false;
  }

  protected readonly libelleVariable = computed(() => {
    const m = new Map<string, string>();
    for (const v of this.catalogue.value()?.variables ?? []) {
      m.set(v.code, `${v.libelle} (${v.unite_libelle})`);
    }
    return m;
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  // --- Action du circuit (motif pour un rejet) ---
  protected readonly action = signal<ActionJeu | 'supprimer' | null>(null);
  protected readonly motif = new FormControl('', { nonNullable: true });

  protected choisir(action: ActionJeu | 'supprimer'): void {
    this.action.set(action);
    this.motif.reset('');
    this.effacer();
  }

  protected confirmer(j: JeuDonnees): void {
    const action = this.action();
    if (!action) {
      return;
    }
    if (action === 'supprimer') {
      this.envoyer(this.service.supprimerJeu(j), () => {
        void this.router.navigate(['/donnees/jeux']);
      });
      return;
    }
    const motif = this.motif.value.trim();
    if (action === 'rejeter' && motif.length < 5) {
      this.erreur.set('Le motif du rejet est obligatoire (5 caractères au moins).');
      return;
    }
    this.envoyer(this.service.transition(j, action, motif), (nouveau) => {
      this.jeu.set(nouveau);
      this.action.set(null);
      this.annonce.set(`Jeu ${LIBELLES_STATUT_JEU[nouveau.statut].toLowerCase()}.`);
    });
  }

  // --- Édition des valeurs ---
  protected readonly edition = signal<LigneSaisie[] | null>(null);

  protected modifierValeurs(j: JeuDonnees): void {
    this.effacer();
    this.edition.set(
      j.observations.map((o) => ({
        variable: o.variable_code,
        periode: o.periode,
        valeur: String(o.valeur).replace('.', ','),
        nature: o.nature,
        commentaire: o.commentaire ?? '',
      })),
    );
    if (!j.observations.length) {
      this.ajouterLigne();
    }
  }

  protected ajouterLigne(): void {
    const lignes = this.edition() ?? [];
    const derniere = lignes.at(-1);
    this.edition.set([
      ...lignes,
      {
        variable: derniere?.variable ?? '',
        periode: derniere ? String(Number(derniere.periode.slice(0, 4)) + 1) : '',
        valeur: '',
        nature: derniere?.nature ?? 'REALISATION',
        commentaire: '',
      },
    ]);
  }

  protected retirerLigne(index: number): void {
    this.edition.update((l) => (l ?? []).filter((_, i) => i !== index));
  }

  protected changer<K extends keyof LigneSaisie>(
    index: number,
    champ: K,
    valeur: LigneSaisie[K],
  ): void {
    this.edition.update((l) =>
      (l ?? []).map((x, i) => (i === index ? { ...x, [champ]: valeur } : x)),
    );
  }

  protected enregistrerValeurs(j: JeuDonnees): void {
    const lignes = this.edition() ?? [];
    const incompletes = lignes.filter((l) => !l.variable || !l.periode.trim() || !l.valeur.trim());
    if (incompletes.length) {
      this.erreur.set('Chaque ligne doit indiquer la variable, la période et la valeur.');
      return;
    }
    const observations: ObservationSaisie[] = lignes.map((l) => ({
      variable: l.variable,
      periode: l.periode.trim(),
      valeur: l.valeur.trim(),
      nature: l.nature,
      commentaire: l.commentaire.trim() || null,
    }));
    this.envoyer(this.service.modifierJeu(j, { observations }), (nouveau) => {
      this.jeu.set(nouveau);
      this.edition.set(null);
      this.annonce.set(`${nouveau.nombre_observations} valeur(s) enregistrée(s).`);
    });
  }

  // --- Import ---
  protected readonly fichier = signal<File | null>(null);
  protected readonly remplacer = signal(false);

  protected choisirFichier(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    this.fichier.set(champ.files?.item(0) ?? null);
  }

  protected importer(j: JeuDonnees): void {
    const fichier = this.fichier();
    if (!fichier) {
      this.erreur.set('Choisissez un fichier CSV ou Excel (.xlsx).');
      return;
    }
    this.envoyer(this.service.importer(j, fichier, this.remplacer()), (nouveau) => {
      this.jeu.set(nouveau);
      this.fichier.set(null);
      const b = nouveau.import;
      this.annonce.set(
        b
          ? `Import terminé : ${b.lignes_acceptees} ligne(s) acceptée(s), ${b.lignes_rejetees} rejetée(s).`
          : 'Import terminé.',
      );
    });
  }

  // --- Commun ---
  /** Envoie une requête et affiche le motif de refus de l’API (412 : version dépassée). */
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
        const champs = Object.values(p?.erreurs ?? {}).flat();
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
    this.action.set(null);
    this.edition.set(null);
    this.effacer();
    this.jeu.reload();
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected evenement(action: string): string {
    return LIBELLES_HISTORIQUE[action] ?? action;
  }
}
