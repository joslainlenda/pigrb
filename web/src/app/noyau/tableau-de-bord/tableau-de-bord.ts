import { Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { Statistiques } from '../../api/types';
import { SessionService } from '../../auth/session.service';
import { Icone, NomIcone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { LIBELLES_STATUT_AGENT } from '../agents/agents.service';
import { JOURS_ALERTE, LIBELLES_STATUT_DEMANDE_INTERNE } from '../demandes/libelles';
import { StatistiquesService } from '../statistiques/statistiques.service';

const JOUR_COURT = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', timeZone: 'UTC' });
const NUMERO_JOUR = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', timeZone: 'UTC' });
const JOUR_LONG = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });
const DATE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'full',
  timeZone: 'Africa/Kinshasa',
});
const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});
const NOMBRE = new Intl.NumberFormat('fr-FR');

const LIBELLES_STATUT_COMPTE: Record<string, string> = {
  ACTIF: 'Actifs',
  EN_ATTENTE_ACTIVATION: "En attente d'activation",
  DESACTIVE: 'Désactivés',
  REVOQUE: 'Révoqués',
};

interface Carte {
  cle: string;
  titre: string;
  icone: NomIcone;
  valeur: number;
  /** Ligne sous le chiffre : variation du jour et précision. */
  variation: string;
  precision: string;
  lien: string;
  libelleLien: string;
}

interface Repartition {
  cle: string;
  titre: string;
  icone: NomIcone;
  total: number;
  lignes: { libelle: string; nombre: number; part: number }[];
  lien: string;
  /** Mentions sous la répartition (par exemple les connexions du jour). */
  notes: { libelle: string; nombre: number; alerte?: boolean }[];
}

interface Attention {
  texte: string;
  lien: string;
  libelleLien: string;
}

/**
 * Tableau de bord : nombre de données enregistrées par rubrique (demandes, agents, comptes,
 * journal), selon les permissions du compte et dans son périmètre.
 */
@Component({
  selector: 'pg-tableau-de-bord',
  imports: [RouterLink, Icone],
  templateUrl: './tableau-de-bord.html',
  styleUrl: './tableau-de-bord.scss',
})
export class TableauDeBord {
  private readonly service = inject(StatistiquesService);
  private readonly session = inject(SessionService);

  protected readonly stats = rxResource({ stream: () => this.service.lire() });
  protected readonly nom = computed(() => this.session.compte()?.agent?.nom_complet ?? '');
  protected readonly date = DATE_KINSHASA.format(new Date());
  protected readonly miseAJour = computed(() => {
    const genere = this.stats.value()?.genere_le;
    return genere ? HEURE_KINSHASA.format(new Date(genere)) : null;
  });

  protected readonly cartes = computed<Carte[]>(() => cartes(this.stats.value()));
  protected readonly repartitions = computed<Repartition[]>(() => repartitions(this.stats.value()));
  protected readonly attention = computed<Attention[]>(() => attention(this.stats.value()));

  /** Histogramme des 7 derniers jours : hauteur relative au plus grand jour. */
  protected readonly journal = computed(() => {
    const j = this.stats.value()?.journal;
    if (!j) {
      return null;
    }
    const serie = j.par_jour;
    const max = Math.max(1, ...serie.map((p) => p.nombre));
    const total = serie.reduce((n, p) => n + p.nombre, 0);
    return {
      total,
      moyenne: Math.round(total / Math.max(1, serie.length)),
      barres: serie.map((p, i) => {
        const date = new Date(p.date + 'T12:00:00Z');
        return {
          date: p.date,
          jour: JOUR_COURT.format(date).replace('.', ''),
          numero: NUMERO_JOUR.format(date),
          long: JOUR_LONG.format(date),
          nombre: p.nombre,
          hauteur: p.nombre ? Math.max(4, Math.round((p.nombre / max) * 100)) : 0,
          aujourdhui: i === serie.length - 1,
        };
      }),
    };
  });

  protected readonly vide = computed(
    () => this.stats.hasValue() && !this.cartes().length && !this.journal(),
  );

  protected nombre(n: number): string {
    return NOMBRE.format(n);
  }
}

function cartes(s: Statistiques | undefined): Carte[] {
  const resultat: Carte[] = [];
  if (s?.demandes) {
    const d = s.demandes;
    const aTraiter = (d.par_statut['EN_ATTENTE'] ?? 0) + (d.par_statut['EN_VERIFICATION'] ?? 0);
    resultat.push({
      cle: 'demandes',
      titre: "Demandes d'enregistrement",
      icone: 'demandes',
      valeur: d.total,
      variation: `+${d.recues.aujourdhui} aujourd'hui`,
      precision: `${aTraiter} à traiter`,
      lien: '/demandes',
      libelleLien: 'Voir les demandes',
    });
  }
  if (s?.agents) {
    const a = s.agents;
    resultat.push({
      cle: 'agents',
      titre: 'Agents',
      icone: 'agents',
      valeur: a.total,
      variation: `+${a.acceptes.aujourdhui} accepté${a.acceptes.aujourdhui > 1 ? 's' : ''} aujourd'hui`,
      precision: `${a.par_statut['ACTIF'] ?? 0} actifs`,
      lien: '/agents',
      libelleLien: 'Voir les agents',
    });
  }
  if (s?.comptes) {
    const c = s.comptes;
    resultat.push({
      cle: 'comptes',
      titre: 'Utilisateurs',
      icone: 'comptes',
      valeur: c.total,
      variation: `${c.connectes_aujourdhui} connecté${c.connectes_aujourdhui > 1 ? 's' : ''} aujourd'hui`,
      precision: `${c.par_statut['ACTIF'] ?? 0} actifs`,
      lien: '/comptes',
      libelleLien: 'Voir les comptes',
    });
  }
  if (s?.journal) {
    const j = s.journal;
    resultat.push({
      cle: 'journal',
      titre: "Actions aujourd'hui",
      icone: 'audit',
      valeur: j.aujourdhui,
      variation: `${j.hier} hier`,
      precision: `${j.sept_jours} sur 7 jours`,
      lien: '/audit',
      libelleLien: 'Ouvrir le journal',
    });
  }
  return resultat;
}

function repartition(
  libelles: Record<string, string>,
  parStatut: Record<string, number>,
): Repartition['lignes'] {
  const lignes = Object.entries(libelles).map(([code, libelle]) => ({
    libelle,
    nombre: parStatut[code] ?? 0,
  }));
  const max = Math.max(1, ...lignes.map((l) => l.nombre));
  return lignes.map((l) => ({ ...l, part: l.nombre ? Math.max(2, (l.nombre / max) * 100) : 0 }));
}

function repartitions(s: Statistiques | undefined): Repartition[] {
  const resultat: Repartition[] = [];
  if (s?.demandes) {
    resultat.push({
      cle: 'demandes',
      titre: 'Demandes par statut',
      icone: 'demandes',
      total: s.demandes.total,
      lignes: repartition(LIBELLES_STATUT_DEMANDE_INTERNE, s.demandes.par_statut),
      lien: '/demandes',
      notes: [
        { libelle: "Reçues aujourd'hui", nombre: s.demandes.recues.aujourdhui },
        { libelle: 'Hier', nombre: s.demandes.recues.hier },
        { libelle: '7 jours', nombre: s.demandes.recues.sept_jours },
      ],
    });
  }
  if (s?.agents) {
    resultat.push({
      cle: 'agents',
      titre: 'Agents par statut',
      icone: 'agents',
      total: s.agents.total,
      lignes: repartition(LIBELLES_STATUT_AGENT, s.agents.par_statut),
      lien: '/agents',
      notes: [
        { libelle: 'Acceptés par formulaire', nombre: s.agents.acceptes.total },
        { libelle: 'Actifs sans compte', nombre: s.agents.sans_compte },
      ],
    });
  }
  if (s?.comptes) {
    resultat.push({
      cle: 'comptes',
      titre: 'Comptes par statut',
      icone: 'comptes',
      total: s.comptes.total,
      lignes: repartition(LIBELLES_STATUT_COMPTE, s.comptes.par_statut),
      lien: '/comptes',
      notes: [
        { libelle: "Connectés aujourd'hui", nombre: s.comptes.connectes_aujourdhui },
        {
          libelle: 'Échecs de connexion',
          nombre: s.comptes.echecs_aujourdhui,
          alerte: s.comptes.echecs_aujourdhui > 0,
        },
      ],
    });
  }
  return resultat;
}

function attention(s: Statistiques | undefined): Attention[] {
  const resultat: Attention[] = [];
  const retard = s?.demandes?.en_retard ?? 0;
  if (retard > 0) {
    resultat.push({
      texte: `${retard} demande${retard > 1 ? 's' : ''} sans traitement depuis plus de ${JOURS_ALERTE} jours`,
      lien: '/demandes',
      libelleLien: 'Traiter',
    });
  }
  const echecs = s?.comptes?.echecs_aujourdhui ?? 0;
  if (echecs > 0) {
    resultat.push({
      texte: `${echecs} échec${echecs > 1 ? 's' : ''} de connexion aujourd'hui`,
      lien: '/audit',
      libelleLien: 'Examiner',
    });
  }
  const attente = s?.comptes?.par_statut['EN_ATTENTE_ACTIVATION'] ?? 0;
  if (attente > 0) {
    resultat.push({
      texte: `${attente} compte${attente > 1 ? 's' : ''} en attente d'activation`,
      lien: '/comptes',
      libelleLien: 'Voir',
    });
  }
  return resultat;
}
