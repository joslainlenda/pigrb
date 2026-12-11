import { Component, computed, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type {
  JustificatifMesure,
  Mesure,
  StatutMesureRisque,
  SuiviSaisie,
} from '../../api/types-pigrb';
import { HEURE_KINSHASA, JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { montant } from '../evaluation/libelles';
import { LIBELLES_STATUT_MESURE_RISQUE, avancement, taux } from './libelles';
import { MesureService } from './mesure.service';

/**
 * Mesure d'atténuation : description, exécution (points de suivi datés et commentés, seuls à
 * changer le statut, l'avancement et le coût exécuté) et justificatifs. Les droits viennent de
 * l'API (`peut_gerer`), qui reste seule juge.
 */
@Component({
  selector: 'pg-mesure-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './mesure-page.html',
  styleUrls: [
    '../registre/risque-page.scss',
    '../evaluation/evaluation-page.scss',
    './mesures.scss',
  ],
})
export class MesurePage {
  private readonly service = inject(MesureService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_MESURE_RISQUE;
  protected readonly statuts = Object.keys(LIBELLES_STATUT_MESURE_RISQUE) as StatutMesureRisque[];
  protected readonly montant = montant;
  protected readonly taux = taux;
  protected readonly avancement = avancement;
  protected readonly aujourdhui = new Date().toISOString().slice(0, 10);

  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly mesure = computed<Mesure | undefined>(() => this.lecture.value()?.mesure);

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  // --- Point de suivi ---
  protected readonly saisieSuivi = signal(false);
  protected readonly suivi = this.fb.group({
    date_suivi: [this.aujourdhui],
    statut: this.fb.control<StatutMesureRisque>('EN_COURS'),
    avancement: this.fb.control<number | null>(null),
    cout_execute: this.fb.control<number | null>(null),
    commentaire: [''],
  });

  protected ouvrirSuivi(): void {
    const m = this.mesure();
    if (!m) {
      return;
    }
    this.reinitialiserMessages();
    this.suivi.reset({
      date_suivi: this.aujourdhui,
      statut: m.statut === 'PLANIFIEE' ? 'EN_COURS' : m.statut,
      avancement: m.avancement,
      cout_execute: m.cout_execute,
      commentaire: '',
    });
    this.saisieSuivi.set(true);
  }

  protected enregistrerSuivi(): void {
    const lu = this.lecture.value();
    const v = this.suivi.getRawValue();
    if (!lu) {
      return;
    }
    if (!v.date_suivi || v.commentaire.trim().length < 3) {
      this.erreur.set('La date et le commentaire (3 caractères au moins) sont obligatoires.');
      return;
    }
    const saisie: SuiviSaisie = {
      date_suivi: v.date_suivi,
      statut: v.statut,
      avancement: v.avancement,
      cout_execute: v.cout_execute,
      commentaire: v.commentaire.trim(),
    };
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.suivre(lu.mesure.uuid, lu.version, saisie).subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.lecture.set(nouvelle);
        this.saisieSuivi.set(false);
        this.annonce.set('Point de suivi enregistré.');
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  // --- Justificatifs ---
  protected readonly ajoutJustificatif = signal(false);
  protected readonly fichier = signal<File | null>(null);
  protected readonly libelle = this.fb.control('');

  protected choisirFichier(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    this.fichier.set(champ.files?.[0] ?? null);
  }

  protected joindre(): void {
    const fichier = this.fichier();
    if (!this.libelle.value.trim() || !fichier) {
      this.erreur.set('Le libellé et le fichier sont obligatoires.');
      return;
    }
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.ajouterJustificatif(this.uuid(), this.libelle.value.trim(), fichier).subscribe({
      next: () => {
        this.envoi.set(false);
        this.ajoutJustificatif.set(false);
        this.libelle.reset('');
        this.fichier.set(null);
        this.annonce.set('Justificatif joint ; il sera consultable une fois déclaré sain.');
        this.lecture.reload();
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  protected retirer(j: JustificatifMesure): void {
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.retirerJustificatif(this.uuid(), j.uuid).subscribe({
      next: () => {
        this.envoi.set(false);
        this.annonce.set('Justificatif retiré.');
        this.lecture.reload();
      },
      error: (e: unknown) => this.signalerErreur(e),
    });
  }

  protected ouvrir(j: JustificatifMesure): void {
    this.reinitialiserMessages();
    this.service.lienJustificatif(this.uuid(), j.uuid).subscribe({
      next: (url) => window.open(url, '_blank', 'noopener'),
      error: (e: unknown) =>
        this.erreur.set(
          statut(e) === 409
            ? 'Le fichier est en cours d’analyse antivirus : il sera consultable une fois déclaré sain.'
            : 'Le fichier n’a pas pu être ouvert.',
        ),
    });
  }

  protected recharger(): void {
    this.reinitialiserMessages();
    this.saisieSuivi.set(false);
    this.lecture.reload();
  }

  // --- Affichage ---

  protected texte(valeur: unknown): string {
    return valeur === null || valeur === undefined || valeur === '' ? '—' : String(valeur);
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected taille(octets: number): string {
    return octets < 1024 * 1024
      ? `${Math.max(1, Math.round(octets / 1024))} Ko`
      : `${(octets / 1024 / 1024).toFixed(1).replace('.', ',')} Mo`;
  }

  private signalerErreur(e: unknown): void {
    this.envoi.set(false);
    const p = probleme(e);
    this.versionDepassee.set(statut(e) === 412);
    this.erreur.set(
      p?.detail ??
        (statut(e) === 422
          ? 'Certaines valeurs sont invalides.'
          : 'L’action n’a pas pu aboutir. Réessayez dans un instant.'),
    );
    this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
  }

  private reinitialiserMessages(): void {
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }
}
