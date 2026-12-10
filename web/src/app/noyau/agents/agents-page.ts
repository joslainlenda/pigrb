import { BandeauStatistiques } from '../statistiques/bandeau-statistiques';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { rxResource } from '../../ui/ressource';
import {
  FormControl,
  FormsModule,
  NonNullableFormBuilder,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { debounceTime, map } from 'rxjs';
import { probleme } from '../../api/probleme';
import type { AgentSaisie, StatutAgent, Structure } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { DemandePubliqueService } from '../../public/enregistrement/demande-publique.service';
import { Avatar } from '../../ui/avatar';
import { Icone } from '../../ui/icone';
import {
  AgentsService,
  FiltresAgents,
  LIBELLES_STATUT_AGENT,
  aujourdhui,
  telecharger,
} from './agents.service';

/**
 * Agents du périmètre : liste filtrable, export sans données sensibles et saisie directe
 * d'un agent par la RH (les autres blocs se complètent ensuite sur la fiche).
 */
@Component({
  selector: 'pg-agents-page',
  imports: [ReactiveFormsModule, FormsModule, RouterLink, Icone, Avatar, BandeauStatistiques],
  templateUrl: './agents-page.html',
  styleUrl: './agents-page.scss',
})
export class AgentsPage {
  private readonly service = inject(AgentsService);
  private readonly session = inject(SessionService);
  private readonly publique = inject(DemandePubliqueService);
  private readonly router = inject(Router);
  private readonly fb = inject(NonNullableFormBuilder);

  protected readonly libelles = LIBELLES_STATUT_AGENT;
  protected readonly statuts = Object.keys(LIBELLES_STATUT_AGENT) as StatutAgent[];
  protected readonly peutGerer = computed(() => this.session.possede('noyau.agent.gerer'));
  protected readonly peutExporter = computed(() => this.session.possede('noyau.agent.exporter'));

  protected readonly recherche = new FormControl('', { nonNullable: true });
  private readonly q = toSignal(
    this.recherche.valueChanges.pipe(
      debounceTime(300),
      map((v) => v.trim()),
    ),
    { initialValue: '' },
  );
  protected readonly statutFiltre = signal<StatutAgent | ''>('');
  protected readonly gradeFiltre = signal('');
  protected readonly structureFiltre = signal('');
  protected readonly page = signal(1);
  protected readonly menuFiltres = signal(false);
  protected readonly menuExport = signal(false);
  protected readonly nombreFiltres = computed(
    () => [this.statutFiltre(), this.gradeFiltre(), this.structureFiltre()].filter(Boolean).length,
  );

  private readonly filtres = computed<FiltresAgents>(() => ({
    q: this.q(),
    statut: this.statutFiltre(),
    grade: this.gradeFiltre(),
    structure: this.structureFiltre(),
    page: this.page(),
  }));

  protected readonly agents = rxResource({
    params: () => this.filtres(),
    stream: ({ params }) => this.service.lister(params),
  });
  protected readonly referentiels = rxResource({ stream: () => this.publique.referentiels() });

  protected readonly pages = computed(() => {
    const meta = this.agents.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });
  protected readonly grades = computed(() => this.referentiels.value()?.grades ?? []);
  protected readonly positions = computed(
    () => this.referentiels.value()?.positions_administratives ?? [],
  );
  /** Divisions et leurs bureaux, pour les filtres et la saisie. */
  protected readonly divisions = computed<Structure[]>(
    () => this.referentiels.value()?.structures?.enfants ?? [],
  );

  // --- Saisie d'un agent ---
  protected readonly saisieOuverte = signal(false);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly erreursChamps = signal<string[]>([]);
  protected readonly exportEnCours = signal(false);

  protected readonly formulaire = this.fb.group({
    identite: this.fb.group({
      nom: ['', Validators.required],
      postnom: ['', Validators.required],
      prenom: ['', Validators.required],
      sexe: ['M' as 'M' | 'F'],
      date_naissance: ['', Validators.required],
      telephone: [''],
      email: ['', Validators.email],
    }),
    administratif: this.fb.group({
      matricule: ['', Validators.required],
      bureau_uuid: ['', Validators.required],
      grade_actuel_code: [''],
      date_commission_affectation: [''],
    }),
    position: this.fb.group({ position_administrative_code: ['ACTIVITE', Validators.required] }),
  });

  constructor() {
    this.recherche.valueChanges.subscribe(() => this.page.set(1));
  }

  protected filtrer(cle: 'statut' | 'grade' | 'structure', valeur: string): void {
    const cible = {
      statut: this.statutFiltre,
      grade: this.gradeFiltre,
      structure: this.structureFiltre,
    }[cle];
    cible.set(valeur as never);
    this.page.set(1);
  }

  protected effacerFiltres(): void {
    this.statutFiltre.set('');
    this.gradeFiltre.set('');
    this.structureFiltre.set('');
    this.page.set(1);
  }

  protected exporter(format: 'xlsx' | 'csv'): void {
    this.menuExport.set(false);
    this.exportEnCours.set(true);
    this.service.exporter(this.filtres(), format).subscribe({
      next: (fichier) => {
        this.exportEnCours.set(false);
        telecharger(fichier, `agents-deamb-${aujourdhui()}.${format}`);
      },
      error: () => {
        this.exportEnCours.set(false);
        this.erreur.set('L’export n’a pas pu être produit. Réessayez dans un instant.');
      },
    });
  }

  protected ouvrirSaisie(): void {
    this.formulaire.reset();
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.saisieOuverte.set(true);
  }

  protected enregistrer(): void {
    if (this.formulaire.invalid) {
      this.formulaire.markAllAsTouched();
      return;
    }
    const v = this.formulaire.getRawValue();
    const saisie = {
      identite: {
        ...v.identite,
        telephone: v.identite.telephone || undefined,
        email: v.identite.email || undefined,
      },
      administratif: {
        ...v.administratif,
        grade_actuel_code: v.administratif.grade_actuel_code || undefined,
        date_commission_affectation: v.administratif.date_commission_affectation || undefined,
      },
      position: v.position,
    } as AgentSaisie;

    this.envoi.set(true);
    this.erreur.set(null);
    this.erreursChamps.set([]);
    this.service.creer(saisie).subscribe({
      next: (agent) => {
        this.envoi.set(false);
        void this.router.navigate(['/agents', agent.uuid]);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        const p = probleme(e);
        this.erreur.set(p?.detail ?? 'L’agent n’a pas pu être enregistré.');
        this.erreursChamps.set(Object.values(p?.erreurs ?? {}).flat());
      },
    });
  }
}
