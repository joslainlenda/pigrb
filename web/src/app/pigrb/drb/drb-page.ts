import { Component, computed, inject, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { probleme, statut } from '../../api/probleme';
import type { ActionDrb, Drb, LigneSelectionDrb } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { EvaluationService } from '../evaluation/evaluation.service';
import { rangClasse } from '../evaluation/libelles';
import { DocumentDrbVue } from './document-drb';
import { DrbService, TransitionDrb } from './drb.service';
import {
  LIBELLES_ACTION_DRB,
  LIBELLES_HISTORIQUE_DRB,
  LIBELLES_STATUT_DRB,
  nombre,
} from './libelles';

type Onglet = 'selection' | 'document' | 'historique';
type ActionConfirmee = TransitionDrb | 'supprimer';

const CIRCUIT: TransitionDrb[] = ['soumettre', 'valider', 'rejeter', 'diffuser', 'reprendre'];

/**
 * Déclaration sur les risques budgétaires : sélection des risques (proposés par les critères,
 * ajouts ou exclusions motivés), document figé à la production, circuit et historique. Les
 * actions possibles viennent de l'API ; la diffusion reste une action humaine explicite.
 */
@Component({
  selector: 'pg-drb-page',
  imports: [ReactiveFormsModule, RouterLink, Icone, DocumentDrbVue],
  templateUrl: './drb-page.html',
  styleUrls: ['../registre/risque-page.scss', '../donnees/donnees.scss', './drb.scss'],
})
export class DrbPage {
  private readonly service = inject(DrbService);
  private readonly router = inject(Router);
  private readonly evaluation = inject(EvaluationService);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_DRB;
  protected readonly libellesAction = LIBELLES_ACTION_DRB;
  protected readonly nombre = nombre;

  protected readonly drb = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly criteres = rxResource({ stream: () => this.service.criteres() });

  protected readonly onglet = signal<Onglet>('selection');
  protected readonly onglets: { cle: Onglet; libelle: string }[] = [
    { cle: 'selection', libelle: 'Sélection des risques' },
    { cle: 'document', libelle: 'Document' },
    { cle: 'historique', libelle: 'Historique' },
  ];

  protected readonly circuit = computed(() =>
    CIRCUIT.filter((a) => this.drb.value()?.actions.includes(a)),
  );
  protected peut(action: ActionDrb): boolean {
    return this.drb.value()?.actions.includes(action) ?? false;
  }

  /** Classes de la méthode en vigueur, ordonnées, pour la couleur des classes de la sélection. */
  private readonly methodes = rxResource({ stream: () => this.evaluation.methodes() });
  private readonly classes = computed(
    () => this.methodes.value()?.find((m) => m.en_vigueur)?.regles.classes ?? [],
  );
  protected libelleClasse(code: string | null): string {
    return this.classes().find((c) => c.code === code)?.libelle ?? code ?? '';
  }
  protected rang(code: string | null): number {
    return rangClasse(code, this.classes());
  }

  protected readonly libelleCritere = computed(() => {
    const m = new Map<string, string>();
    for (const c of this.criteres.value()?.criteres ?? []) {
      m.set(c.code, c.libelle);
    }
    return m;
  });

  protected readonly retenus = computed(
    () => this.drb.value()?.selection.filter((l) => l.retenu).length ?? 0,
  );

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);

  // --- Circuit ---
  protected readonly action = signal<ActionConfirmee | null>(null);
  protected readonly motif = new FormControl('', { nonNullable: true });

  // --- Sélection : décision qui s'écarte des critères, en attente de son motif ---
  protected readonly enDecision = signal<string | null>(null);
  protected readonly motifDecision = new FormControl('', { nonNullable: true });
  protected readonly erreurDecision = signal<string | null>(null);

  protected choisir(action: ActionConfirmee): void {
    this.action.set(action);
    this.motif.reset('');
    this.effacer();
  }

  protected produire(d: Drb): void {
    this.action.set(null);
    this.envoyer(this.service.produire(d), (nouvelle) => {
      this.drb.set(nouvelle);
      this.onglet.set('document');
      this.annonce.set(
        `Document n° ${nouvelle.numero_production} produit : ${nouvelle.risques_retenus ?? 0} risque(s) retenu(s).`,
      );
    });
  }

  protected confirmer(d: Drb): void {
    const action = this.action();
    if (!action) {
      return;
    }
    if (action === 'supprimer') {
      this.envoyer(this.service.supprimer(d), () => void this.router.navigate(['/drb']));
      return;
    }
    const motif = this.motif.value.trim();
    if ((action === 'rejeter' || action === 'diffuser') && motif.length < 5) {
      this.erreur.set(
        action === 'rejeter'
          ? 'Le motif du rejet est obligatoire (5 caractères au moins).'
          : 'Indiquez à qui et comment la DRB est diffusée (5 caractères au moins).',
      );
      return;
    }
    this.envoyer(this.service.transition(d, action, motif), (nouvelle) => {
      this.drb.set(nouvelle);
      this.action.set(null);
      this.annonce.set(`DRB ${LIBELLES_STATUT_DRB[nouvelle.statut].toLowerCase()}.`);
    });
  }

  /** Bascule retenu / écarté ; s'écarter de la proposition exige un motif. */
  protected basculer(d: Drb, l: LigneSelectionDrb): void {
    const retenu = !l.retenu;
    if (retenu !== l.propose) {
      this.enDecision.set(l.fiche.uuid);
      this.motifDecision.reset('');
      this.erreurDecision.set(null);
      return;
    }
    this.decider(d, l, retenu, null);
  }

  protected confirmerDecision(d: Drb, l: LigneSelectionDrb): void {
    const motif = this.motifDecision.value.trim();
    if (motif.length < 5) {
      this.erreurDecision.set('Le motif est obligatoire (5 caractères au moins).');
      return;
    }
    this.decider(d, l, !l.retenu, motif);
  }

  private decider(d: Drb, l: LigneSelectionDrb, retenu: boolean, motif: string | null): void {
    this.envoyer(this.service.decider(d, l.fiche.uuid, retenu, motif), (nouvelle) => {
      this.drb.set(nouvelle);
      this.enDecision.set(null);
      this.annonce.set(`${l.fiche.reference} ${retenu ? 'retenu' : 'écarté'}.`);
    });
  }

  protected criteresDe(l: LigneSelectionDrb): string {
    return l.criteres.map((c) => this.libelleCritere().get(c) ?? c).join(', ');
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
    this.enDecision.set(null);
    this.effacer();
    this.drb.reload();
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  protected evenement(action: string): string {
    return LIBELLES_HISTORIQUE_DRB[action] ?? action;
  }
}
