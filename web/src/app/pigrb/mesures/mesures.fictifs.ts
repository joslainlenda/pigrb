// Données FICTIVES des tests des mesures (importées par les seuls fichiers .spec.ts).
import type { ListeMesures, Mesure, MesureResume, ResultatCalcul } from '../../api/types-pigrb';
import type { MesureVersionnee } from './mesure.service';

const calcule = (valeur: number, formule: string): ResultatCalcul => ({
  valeur,
  statut: 'CALCULE',
  raison: null,
  formule,
});
const nonCalculable = (raison: string, formule: string): ResultatCalcul => ({
  valeur: null,
  statut: 'NON_CALCULABLE',
  raison,
  formule,
});

export const MESURE_RESUME: MesureResume = {
  uuid: 'm1',
  reference: 'RB-2026-0001-M01',
  intitule: 'Fonds de stabilisation fictif',
  statut: 'EN_COURS',
  responsable: 'Direction fictive',
  institution: 'Trésor (fictif)',
  date_debut: '2026-01-15',
  date_fin_prevue: '2026-06-30',
  date_fin_reelle: null,
  en_retard: true,
  avancement: 40,
  cout_estime: 250,
  cout_execute: 100,
  taux_execution: calcule(40, 'coût exécuté / coût estimé × 100'),
  unite_montant: 'MDS_CDF',
  dernier_suivi: '2026-03-31',
};

export function listeFictive(peutGerer = true): ListeMesures {
  return {
    donnees: [
      MESURE_RESUME,
      {
        ...MESURE_RESUME,
        uuid: 'm2',
        reference: 'RB-2026-0001-M02',
        intitule: 'Couverture des cours fictive',
        statut: 'PLANIFIEE',
        en_retard: false,
        avancement: null,
        cout_estime: null,
        cout_execute: null,
        date_fin_prevue: '2027-03-31',
        taux_execution: nonCalculable(
          'Coût estimé non renseigné.',
          'coût exécuté / coût estimé × 100',
        ),
        dernier_suivi: null,
      },
    ],
    synthese: {
      nombre: 2,
      par_statut: { PLANIFIEE: 1, EN_COURS: 1, REALISEE: 0, SUSPENDUE: 0, ABANDONNEE: 0 },
      en_retard: 1,
      avancement_moyen: calcule(40, 'moyenne des avancements renseignés'),
      cout_estime_total: 250,
      cout_execute_total: 100,
      mesures_sans_cout: 1,
      taux_execution: calcule(40, 'coût exécuté / coût estimé × 100'),
      unite_montant: 'MDS_CDF',
      evaluation: {
        uuid: 'e1',
        numero: 1,
        periode: '2026',
        score: 12,
        score_residuel: 4,
        variation_criticite: -66.67,
        perte_attendue: 675,
        perte_attendue_residuelle: 125,
        reduction_perte: calcule(550, 'perte attendue brute − perte attendue résiduelle'),
        reduction_perte_relative: calcule(81.48, '(brute − résiduelle) / brute × 100'),
      },
    },
    peut_gerer: peutGerer,
    obstacle: null,
  };
}

export function mesureFictive(peutGerer = true): MesureVersionnee {
  const mesure: Mesure = {
    ...MESURE_RESUME,
    fiche: { uuid: 'f1', reference: 'RB-2026-0001', intitule: 'Baisse fictive des recettes' },
    objectif: 'Amortir les baisses de cours',
    description: 'Réserve constituée en période de cours élevés (fictif).',
    periode_cout: '2026',
    source_cout: 'Loi de finances fictive',
    indicateur: 'Encours du fonds',
    resultats: null,
    commentaire: null,
    suivis: [
      {
        date_suivi: '2026-03-31',
        avancement: 40,
        cout_execute: 100,
        statut: 'EN_COURS',
        commentaire: 'Premier versement (fictif).',
        auteur: 'Agent Fictif',
        cree_le: '2026-03-31T10:00:00Z',
      },
    ],
    justificatifs: [
      {
        uuid: 'j1',
        libelle: 'Arrêté fictif',
        fichier: { nom: 'arrete.pdf', taille: 81920, statut_analyse: 'SAIN' },
        auteur: 'Agent Fictif',
        cree_le: '2026-03-31T10:05:00Z',
      },
    ],
    auteur: 'Agent Fictif',
    cree_le: '2026-01-10T09:00:00Z',
    peut_gerer: peutGerer,
    version: 2,
  };
  return { mesure, version: '"2"' };
}
