import { Component, computed, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { probleme, statut } from '../../api/probleme';
import type {
  ActionEvaluation,
  EtapeEvaluation,
  Evaluation,
  ResultatCalcul,
} from '../../api/types-pigrb';
import { HEURE_KINSHASA, JOUR_KINSHASA } from '../../noyau/demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { EvaluationService } from './evaluation.service';
import {
  ACTIONS_EVALUATION,
  LIBELLES_CHAMP_EVALUATION,
  LIBELLES_CONFIANCE,
  LIBELLES_ETAPE_EVALUATION,
  LIBELLES_NATURE_IMPACT,
  LIBELLES_NIVEAU_IMPACT,
  LIBELLES_NIVEAU_PROBABILITE,
  LIBELLES_SENS,
  LIBELLES_STATUT_MESURE,
  LIBELLES_STATUT_EVALUATION,
  LIBELLES_TYPE_EVALUATION,
  montant,
  pourcent,
  rangClasse,
} from './libelles';

const ACTIONS_ORDONNEES: ActionEvaluation[] = ['soumettre', 'valider', 'demander_correction'];
const NOMBRE = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 });

interface LigneComparaison {
  libelle: string;
  avant: string;
  apres: string;
  ecart: number | null;
  format: (v: number) => string;
}

interface LigneTrace {
  libelle: string;
  resultat: ResultatCalcul;
}

/**
 * Évaluation d'un risque : synthèse brute et résiduelle, comparaison avec la précédente
 * évaluation validée, impacts, justifications, sources, trace des calculs et historique ;
 * boutons du circuit selon les actions que l'API déclare possibles.
 */
@Component({
  selector: 'pg-evaluation-page',
  imports: [ReactiveFormsModule, RouterLink, Icone],
  templateUrl: './evaluation-page.html',
  styleUrls: ['../registre/risque-page.scss', './evaluation-page.scss'],
})
export class EvaluationPage {
  private readonly service = inject(EvaluationService);
  private readonly fb = inject(NonNullableFormBuilder);

  /** Paramètre de route. */
  readonly uuid = input.required<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_EVALUATION;
  protected readonly libellesType = LIBELLES_TYPE_EVALUATION;
  protected readonly libellesNature = LIBELLES_NATURE_IMPACT;
  protected readonly libellesSens = LIBELLES_SENS;
  protected readonly libellesConfiance = LIBELLES_CONFIANCE;
  protected readonly libellesNiveauP = LIBELLES_NIVEAU_PROBABILITE;
  protected readonly libellesNiveauI = LIBELLES_NIVEAU_IMPACT;
  protected readonly libellesStatutMesure = LIBELLES_STATUT_MESURE;
  protected readonly actionsEvaluation = ACTIONS_EVALUATION;
  protected readonly montant = montant;
  protected readonly pourcent = pourcent;

  protected readonly lecture = rxResource({
    params: () => this.uuid(),
    stream: ({ params }) => this.service.lire(params),
  });
  protected readonly evaluation = computed<Evaluation | undefined>(
    () => this.lecture.value()?.evaluation,
  );
  private readonly version = computed(() => this.lecture.value()?.version);
  protected readonly historique = rxResource({
    params: () => (this.version() ? { uuid: this.uuid(), version: this.version() } : undefined),
    stream: ({ params }) => this.service.historique(params.uuid),
  });

  protected readonly modifiable = computed(() => !!this.evaluation()?.actions.includes('modifier'));
  protected readonly actions = computed(() =>
    ACTIONS_ORDONNEES.filter((a) => this.evaluation()?.actions.includes(a)),
  );

  protected readonly comparaison = computed<LigneComparaison[]>(() => {
    const e = this.evaluation();
    const c = e?.comparaison;
    if (!e || !c) {
      return [];
    }
    const texte = (v: number | null, f: (x: number) => string) => (v === null ? '—' : f(v));
    const entier = (v: number) => NOMBRE.format(v);
    return [
      {
        libelle: 'Probabilité',
        avant: texte(c.probabilite, pourcent),
        apres: texte(e.probabilite, pourcent),
        ecart: c.ecarts.probabilite,
        format: (v) => `${NOMBRE.format(v)} pt`,
      },
      {
        libelle: 'Niveau de probabilité',
        avant: texte(c.niveau_probabilite, entier),
        apres: texte(e.niveau_probabilite, entier),
        ecart: c.ecarts.niveau_probabilite,
        format: entier,
      },
      {
        libelle: "Niveau d'impact",
        avant: texte(c.niveau_impact, entier),
        apres: texte(e.niveau_impact, entier),
        ecart: c.ecarts.niveau_impact,
        format: entier,
      },
      {
        libelle: 'Criticité brute',
        avant: texte(c.score, entier),
        apres: texte(e.score, entier),
        ecart: c.ecarts.score,
        format: entier,
      },
      {
        libelle: 'Perte attendue',
        avant: texte(c.perte_attendue, montant),
        apres: texte(e.perte_attendue, montant),
        ecart: c.ecarts.perte_attendue,
        format: montant,
      },
    ];
  });

  protected readonly trace = computed<{ titre: string; lignes: LigneTrace[] }[]>(() => {
    const t = this.evaluation()?.calculs;
    if (!t) {
      return [];
    }
    return [
      {
        titre: 'Brut',
        lignes: [
          { libelle: 'Niveau de probabilité', resultat: t.brut.niveau_probabilite },
          { libelle: "Niveau d'impact retenu", resultat: t.brut.niveau_impact },
          { libelle: 'Score de criticité', resultat: t.brut.score },
          { libelle: 'Classe', resultat: t.brut.classe },
          { libelle: 'Perte potentielle', resultat: t.brut.perte_potentielle },
          { libelle: 'Perte attendue', resultat: t.brut.perte_attendue },
        ],
      },
      {
        titre: 'Résiduel',
        lignes: [
          { libelle: 'Niveau de probabilité', resultat: t.residuel.niveau_probabilite },
          { libelle: 'Impact en % du PIB', resultat: t.residuel.impact_pib },
          { libelle: "Niveau d'impact", resultat: t.residuel.niveau_impact },
          { libelle: 'Score de criticité', resultat: t.residuel.score },
          { libelle: 'Classe', resultat: t.residuel.classe },
          { libelle: 'Perte attendue', resultat: t.residuel.perte_attendue },
          { libelle: 'Variation de criticité', resultat: t.residuel.variation },
        ],
      },
    ];
  });

  // --- Circuit ---
  protected readonly fenetre = signal<ActionEvaluation | null>(null);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly versionDepassee = signal(false);
  protected readonly annonce = signal<string | null>(null);
  protected readonly motif = this.fb.control('', [Validators.maxLength(2000)]);

  protected motifObligatoire(action: ActionEvaluation): boolean {
    return (
      ACTIONS_EVALUATION[action].motif === 'obligatoire' ||
      (action === 'soumettre' && this.evaluation()?.statut === 'A_CORRIGER')
    );
  }

  protected ouvrir(action: ActionEvaluation): void {
    this.fenetre.set(action);
    this.reinitialiserMessages();
    this.motif.reset('');
  }

  protected fermer(): void {
    this.fenetre.set(null);
    this.reinitialiserMessages();
  }

  protected confirmer(): void {
    const action = this.fenetre();
    const lu = this.lecture.value();
    if (!action || !lu) {
      return;
    }
    const motif = this.motif.value.trim();
    if (this.motifObligatoire(action) && motif.length < 5) {
      this.erreur.set('Le motif est obligatoire (5 caractères au moins).');
      return;
    }
    this.envoi.set(true);
    this.reinitialiserMessages();
    this.service.transition(lu.evaluation.uuid, lu.version, action, motif || undefined).subscribe({
      next: (nouvelle) => {
        this.envoi.set(false);
        this.lecture.set(nouvelle);
        this.fenetre.set(null);
        this.annonce.set(ACTIONS_EVALUATION[action].succes);
      },
      error: (e: unknown) => {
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
      },
    });
  }

  protected recharger(): void {
    this.reinitialiserMessages();
    this.fenetre.set(null);
    this.lecture.reload();
  }

  // --- Affichage ---

  protected libelleClasse(code: unknown): string {
    const classes = this.evaluation()?.methode.classes ?? [];
    return typeof code === 'string' ? (classes.find((c) => c.code === code)?.libelle ?? code) : '—';
  }

  protected rang(code: string | null | undefined): number {
    return rangClasse(code, this.evaluation()?.methode.classes ?? []);
  }

  /** Valeur d'une grandeur de la trace, ou « Non calculable ». */
  protected valeurTrace(r: ResultatCalcul, libelle: string): string {
    if (r.statut === 'NON_CALCULABLE') {
      return 'Non calculable';
    }
    if (typeof r.valeur === 'string') {
      return this.libelleClasse(r.valeur);
    }
    if (r.valeur === null) {
      return '—';
    }
    if (libelle.startsWith('Perte')) {
      return montant(r.valeur);
    }
    if (libelle.includes('%') || libelle.startsWith('Variation')) {
      return pourcent(r.valeur);
    }
    return NOMBRE.format(r.valeur);
  }

  protected ecart(l: LigneComparaison): string {
    if (l.ecart === null) {
      return '—';
    }
    return l.ecart === 0 ? 'inchangé' : `${l.ecart > 0 ? '+' : '−'}${l.format(Math.abs(l.ecart))}`;
  }

  protected libelleEtape(e: EtapeEvaluation): string {
    return LIBELLES_ETAPE_EVALUATION[e.action] ?? e.action;
  }

  protected modifications(e: EtapeEvaluation): { champ: string; avant: string; apres: string }[] {
    return Object.entries(e.modifications ?? {}).map(([champ, v]) => ({
      champ: LIBELLES_CHAMP_EVALUATION[champ] ?? champ,
      avant: this.valeurHistorique(champ, v.avant),
      apres: this.valeurHistorique(champ, v.apres),
    }));
  }

  private valeurHistorique(champ: string, valeur: unknown): string {
    if (champ === 'impacts' || champ === 'mesures' || champ === 'sources') {
      return Array.isArray(valeur)
        ? `${valeur.length} élément${valeur.length > 1 ? 's' : ''}`
        : '—';
    }
    return this.texte(valeur);
  }

  protected texte(valeur: unknown): string {
    return valeur === null || valeur === undefined || valeur === '' ? '—' : String(valeur);
  }

  protected nombre(v: number | null | undefined): string {
    return v === null || v === undefined ? '—' : NOMBRE.format(v);
  }

  protected jour(date: string | null | undefined): string {
    return date ? JOUR_KINSHASA.format(new Date(date + 'T12:00:00Z')) : '—';
  }

  protected heure(iso: string | null | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  private reinitialiserMessages(): void {
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.versionDepassee.set(false);
    this.annonce.set(null);
  }
}
