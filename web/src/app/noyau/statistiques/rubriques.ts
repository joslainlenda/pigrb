import type { Statistiques } from '../../api/types';
import type { Chiffre } from '../../ui/chiffres';
import { JOURS_ALERTE } from '../demandes/libelles';

export type Rubrique = 'demandes' | 'agents' | 'comptes' | 'journal';

/** Compteurs d'une rubrique, ou null si le compte ne peut pas la consulter. */
export function chiffresRubrique(
  stats: Statistiques | undefined,
  rubrique: Rubrique,
): Chiffre[] | null {
  switch (rubrique) {
    case 'demandes': {
      const d = stats?.demandes;
      return d
        ? [
            { libelle: 'Demandes reçues', valeur: d.total, lien: '/demandes' },
            { libelle: 'En attente', valeur: d.par_statut['EN_ATTENTE'] },
            { libelle: 'En vérification', valeur: d.par_statut['EN_VERIFICATION'] },
            {
              libelle: `En retard (plus de ${JOURS_ALERTE} j)`,
              valeur: d.en_retard,
              ton: 'alerte',
            },
            {
              libelle: "Reçues aujourd'hui",
              valeur: d.recues.aujourdhui,
              detail: `Hier : ${d.recues.hier} · 7 jours : ${d.recues.sept_jours}`,
            },
            {
              libelle: 'Acceptées',
              valeur: d.par_statut['ACCEPTEE'],
              detail: `Rejetées : ${d.par_statut['REJETEE'] ?? 0} · à compléter : ${d.par_statut['A_COMPLETER'] ?? 0}`,
            },
          ]
        : null;
    }
    case 'agents': {
      const a = stats?.agents;
      return a
        ? [
            { libelle: 'Agents', valeur: a.total, lien: '/agents' },
            { libelle: 'Actifs', valeur: a.par_statut['ACTIF'] },
            {
              libelle: 'Acceptés par formulaire',
              valeur: a.acceptes.total,
              detail: `Aujourd'hui : ${a.acceptes.aujourdhui} · hier : ${a.acceptes.hier} · 7 j : ${a.acceptes.sept_jours}`,
            },
            { libelle: 'Actifs sans compte', valeur: a.sans_compte },
            {
              libelle: 'Inactifs ou partis',
              valeur: (a.par_statut['INACTIF'] ?? 0) + (a.par_statut['PARTI'] ?? 0),
              detail: `Retraités : ${a.par_statut['RETRAITE'] ?? 0} · décédés : ${a.par_statut['DECEDE'] ?? 0}`,
            },
          ]
        : null;
    }
    case 'comptes': {
      const c = stats?.comptes;
      return c
        ? [
            { libelle: 'Comptes utilisateurs', valeur: c.total, lien: '/comptes' },
            { libelle: 'Actifs', valeur: c.par_statut['ACTIF'] },
            { libelle: "En attente d'activation", valeur: c.par_statut['EN_ATTENTE_ACTIVATION'] },
            {
              libelle: 'Désactivés ou révoqués',
              valeur: (c.par_statut['DESACTIVE'] ?? 0) + (c.par_statut['REVOQUE'] ?? 0),
            },
            { libelle: "Connectés aujourd'hui", valeur: c.connectes_aujourdhui },
            {
              libelle: "Échecs de connexion aujourd'hui",
              valeur: c.echecs_aujourdhui,
              ton: 'alerte',
            },
          ]
        : null;
    }
    case 'journal': {
      const j = stats?.journal;
      return j
        ? [
            { libelle: "Actions aujourd'hui", valeur: j.aujourdhui, lien: '/audit' },
            { libelle: 'Hier', valeur: j.hier },
            { libelle: '7 derniers jours', valeur: j.sept_jours },
            { libelle: '30 derniers jours', valeur: j.trente_jours },
            { libelle: 'Depuis le début', valeur: j.total },
          ]
        : null;
    }
  }
}
