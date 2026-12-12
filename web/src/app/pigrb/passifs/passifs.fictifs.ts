// Données FICTIVES des tests des passifs éventuels (importées par les .spec.ts et l'API simulée des captures).
import type {
  CataloguePassifs,
  ListePassifs,
  Passif,
  PassifResume,
  ResultatCalcul,
  StatutPassif,
  SynthesePassifs,
} from '../../api/types-pigrb';

const FORMULE = 'Exposition attendue = encours exposé × probabilité d’appel';

function calcule(valeur: number, formule = FORMULE): ResultatCalcul {
  return { valeur, statut: 'CALCULE', raison: null, formule };
}

function nonCalculable(raison: string, formule = FORMULE): ResultatCalcul {
  return { valeur: null, statut: 'NON_CALCULABLE', raison, formule };
}

export function cataloguePassifsFictif(peut = true): CataloguePassifs {
  return {
    natures: {
      GARANTIE: 'Garantie',
      PPP: 'Partenariat public-privé',
      CONTENTIEUX: 'Contentieux',
      ENGAGEMENT_CONDITIONNEL: 'Autre engagement conditionnel',
    },
    statuts: { ACTIF: 'Actif', APPELE: 'Appelé', ETEINT: 'Éteint' },
    peut_gerer: peut,
  };
}

const RESUMES: PassifResume[] = [
  {
    uuid: 'p1',
    reference: 'PE-2026-0001',
    intitule: 'Garantie d’un emprunt de l’entreprise publique d’électricité',
    nature: 'GARANTIE',
    nature_libelle: 'Garantie',
    beneficiaire: 'Entreprise publique d’électricité (fictive)',
    institution: 'Banque commerciale (fictive)',
    date_echeance: '2027-04-15',
    montant_maximal: 1450,
    montant_appele: 180,
    encours: 1270,
    probabilite_appel: 25,
    exposition: calcule(317.5),
    statut: 'APPELE',
    fiche: { uuid: 'f1', reference: 'RB-2026-0011', intitule: 'Dégradation financière (fictive)' },
  },
  {
    uuid: 'p2',
    reference: 'PE-2026-0002',
    intitule: 'Litige commercial avec un fournisseur d’équipements',
    nature: 'CONTENTIEUX',
    nature_libelle: 'Contentieux',
    beneficiaire: 'Fournisseur d’équipements (fictif)',
    institution: null,
    date_echeance: null,
    montant_maximal: 340,
    montant_appele: 0,
    encours: 340,
    probabilite_appel: null,
    exposition: nonCalculable('Probabilité d’appel non renseignée.'),
    statut: 'ACTIF',
    fiche: null,
  },
];

export function listePassifsFictive(peut = true): ListePassifs {
  return {
    donnees: RESUMES,
    meta: { page: 1, par_page: 25, total: RESUMES.length },
    peut_gerer: peut,
  };
}

function ligne(nombre: number, maximal: number, appele: number, exposition: number, nc: number) {
  return {
    nombre,
    montant_maximal: maximal,
    montant_appele: appele,
    encours: maximal - appele,
    exposition,
    non_calculables: nc,
  };
}

export function synthesePassifsFictive(): SynthesePassifs {
  return {
    natures: [
      { nature: 'GARANTIE', libelle: 'Garantie', ...ligne(2, 2070, 180, 379.5, 0) },
      { nature: 'PPP', libelle: 'Partenariat public-privé', ...ligne(1, 2300, 0, 184, 0) },
      { nature: 'CONTENTIEUX', libelle: 'Contentieux', ...ligne(1, 340, 0, 0, 1) },
      {
        nature: 'ENGAGEMENT_CONDITIONNEL',
        libelle: 'Autre engagement conditionnel',
        ...ligne(0, 0, 0, 0, 0),
      },
    ],
    total: ligne(4, 4710, 180, 563.5, 1),
    eteints: 1,
    echeances_proches: 1,
    horizon_echeance_jours: 365,
    unite_montant: 'MDS_CDF',
    formules: ['Encours exposé = montant maximal − montant déjà appelé', FORMULE],
  };
}

export function passifFictif(
  statut: StatutPassif = 'APPELE',
  actions: Passif['actions'] = ['modifier', 'appeler', 'eteindre'],
): Passif {
  return {
    ...RESUMES[0],
    statut,
    exposition:
      statut === 'ETEINT' ? calcule(0, 'Passif éteint : plus d’exposition') : calcule(317.5),
    description: 'Garantie de l’État sur un emprunt bancaire (données fictives).',
    fondement: 'Convention de garantie (fictive)',
    date_octroi: '2024-04-15',
    justification_probabilite: 'Trésorerie tendue (fictif).',
    source: 'Valeurs inventées',
    periode_reference: '2026',
    unite_montant: 'MDS_CDF',
    pib: null,
    exposition_pib: nonCalculable(
      'Aucune donnée retenue pour PIB_NOMINAL en 2026.',
      'Exposition en % du PIB = exposition attendue / PIB nominal × 100',
    ),
    historique: [
      {
        action: 'appeler',
        statut_avant: 'ACTIF',
        statut_apres: 'APPELE',
        commentaire: 'Premier appel partiel (fictif).',
        acteur: 'Agent FICTIF',
        horodatage: '2026-11-02T09:00:00Z',
      },
      {
        action: 'creer',
        statut_avant: null,
        statut_apres: 'ACTIF',
        commentaire: null,
        acteur: 'Agent FICTIF',
        horodatage: '2026-11-01T09:00:00Z',
      },
    ],
    auteur: 'Agent FICTIF',
    cree_le: '2026-11-01T09:00:00Z',
    modifie_le: '2026-11-02T09:00:00Z',
    actions,
    version: 3,
  };
}
