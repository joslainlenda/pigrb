// Données FICTIVES des tests des alertes (importées par les seuls fichiers .spec.ts).
import type { Alerte, AlerteResume, ListeAlertes, RegleAlerte } from '../../api/types-pigrb';

export const ALERTE_RESUME: AlerteResume = {
  uuid: 'a1',
  titre: 'Risque de criticité critique : RB-2026-0002',
  niveau: 'CRITIQUE',
  statut: 'NOUVELLE',
  regle: {
    code: 'CLASSE_CRITIQUE',
    type: 'CLASSE_CRITICITE',
    libelle: 'Risque de criticité critique',
  },
  fiche: { uuid: 'f2', reference: 'RB-2026-0002', intitule: 'Baisse fictive des cours du cuivre' },
  evaluation_uuid: 'e2',
  mesure_uuid: null,
  valeur_observee: 20,
  valeur_seuil: null,
  unite: 'points',
  detectee_le: '2026-12-11T05:30:00Z',
  prise_en_charge_par: null,
};

export function listeAlertesFictive(peutControler = false): ListeAlertes {
  return {
    donnees: [
      ALERTE_RESUME,
      {
        ...ALERTE_RESUME,
        uuid: 'a2',
        titre: 'Mesure en retard : RB-2026-0001-M01',
        niveau: 'ATTENTION',
        statut: 'PRISE_EN_CHARGE',
        regle: { code: 'MESURE_EN_RETARD', type: 'MESURE_EN_RETARD', libelle: 'Mesure en retard' },
        fiche: { uuid: 'f1', reference: 'RB-2026-0001', intitule: 'Garantie fictive d’un emprunt' },
        evaluation_uuid: null,
        mesure_uuid: 'm1',
        valeur_observee: 164,
        valeur_seuil: 0,
        unite: 'jours',
        prise_en_charge_par: 'KABONGO Marie (fictif)',
      },
    ],
    meta: { page: 1, par_page: 25, total: 2 },
    compteurs: { NOUVELLE: 1, PRISE_EN_CHARGE: 1, RESOLUE: 3, IGNOREE: 0, LEVEE: 2 },
    peut_controler: peutControler,
  };
}

export function alerteFictive(
  actions: Alerte['actions'] = ['prendre_en_charge', 'resoudre', 'ignorer'],
): Alerte {
  return {
    ...ALERTE_RESUME,
    message:
      'La dernière évaluation validée (n° 2) classe ce risque en criticité critique (score 20 sur 25).',
    commentaire: null,
    prise_en_charge_le: null,
    cloturee_par: null,
    cloturee_le: null,
    historique: [
      {
        action: 'detecter',
        statut_avant: null,
        statut_apres: 'NOUVELLE',
        commentaire: null,
        acteur: null,
        horodatage: '2026-12-11T05:30:00Z',
      },
    ],
    actions,
    version: 1,
  };
}

const REGLE: RegleAlerte = {
  uuid: 'r1',
  code: 'CLASSE_CRITIQUE',
  type: 'CLASSE_CRITICITE',
  type_libelle: 'Classe de criticité',
  explication:
    'Alerte quand la dernière évaluation validée d’un risque tombe dans la classe choisie.',
  parametre: 'classe_code',
  libelle: 'Risque de criticité critique',
  description: 'Valeur provisoire, à valider par la DEAMB.',
  classe_code: 'CRITIQUE',
  seuil: null,
  delai_jours: null,
  niveau: 'CRITIQUE',
  actif: true,
  modifiable: true,
  version: 1,
};

export function reglesFictives(modifiable = true): RegleAlerte[] {
  return [
    { ...REGLE, modifiable },
    {
      ...REGLE,
      uuid: 'r2',
      code: 'HAUSSE_CRITICITE',
      type: 'HAUSSE_CRITICITE',
      type_libelle: 'Hausse de criticité',
      explication:
        'Alerte quand le score augmente d’au moins N points d’une évaluation validée à la suivante.',
      parametre: 'seuil',
      libelle: 'Hausse de criticité',
      classe_code: null,
      seuil: 1,
      niveau: 'ATTENTION',
      modifiable,
    },
    {
      ...REGLE,
      uuid: 'r3',
      code: 'FICHE_EN_ATTENTE',
      type: 'FICHE_EN_ATTENTE',
      type_libelle: 'Fiche en attente de validation',
      explication: 'Alerte quand une fiche attend une décision depuis plus de N jours.',
      parametre: 'delai_jours',
      libelle: 'Fiche en attente de validation',
      classe_code: null,
      delai_jours: 10,
      niveau: 'INFORMATION',
      actif: false,
      modifiable,
    },
  ];
}
