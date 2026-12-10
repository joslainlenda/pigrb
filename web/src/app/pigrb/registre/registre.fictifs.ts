// Données FICTIVES communes aux tests du registre (importées par les seuls fichiers .spec.ts).
import type { FicheRisque, Nomenclature } from '../../api/types-pigrb';
import type { FicheVersionnee } from './registre.service';

export const NOMENCLATURE: Nomenclature = {
  familles: [
    {
      code: 'R1',
      libelle: 'Risques macroéconomiques',
      categories: [
        { code: 'R1_CROISSANCE', libelle: 'Croissance économique', sous_categories: [] },
        {
          code: 'R1_INFLATION',
          libelle: 'Inflation',
          sous_categories: [{ code: 'R1_INFLATION_IMPORT', libelle: 'Inflation importée' }],
        },
      ],
    },
    {
      code: 'R2',
      libelle: 'Risques liés aux recettes',
      categories: [{ code: 'R2_MINIERES', libelle: 'Recettes minières', sous_categories: [] }],
    },
  ],
  natures: {
    origine: [
      { code: 'ENDOGENE', libelle: 'Endogène' },
      { code: 'EXOGENE', libelle: 'Exogène' },
    ],
    mode: [{ code: 'DIRECT', libelle: 'Direct' }],
    caractere: [{ code: 'EXPLICITE', libelle: 'Explicite' }],
  },
};

export function ficheFictive(
  statut: FicheRisque['statut_circuit'],
  actions: FicheRisque['actions'],
  estAuteur = true,
): FicheVersionnee {
  return {
    version: '"4"',
    fiche: {
      uuid: 'f1',
      reference: 'RB-2026-0007',
      intitule: 'Baisse des cours du cuivre',
      famille: { code: 'R2', libelle: 'Risques liés aux recettes' },
      categorie: { code: 'R2_MINIERES', libelle: 'Recettes minières' },
      structure: { uuid: 'b1', code: 'BUR-RB-MACRO', libelle: 'Bureau risques macro-économiques' },
      horizon_temporel: 1,
      date_identification: '2026-11-18',
      statut_risque: 'ACTIF',
      statut_circuit: statut,
      auteur: 'FICTIF Analyste',
      cree_le: '2026-11-18T09:12:00Z',
      description: 'Description fictive du risque.',
      sous_categorie: null,
      responsable: null,
      origine_identification: null,
      nature_origine: { code: 'EXOGENE', libelle: 'Exogène' },
      nature_mode: null,
      nature_caractere: null,
      date_debut_exposition: null,
      date_fin_exposition: null,
      periode_reference: '2027',
      tendance: 'HAUSSE',
      facteurs_declencheurs: null,
      canaux_transmission: null,
      est_auteur: estAuteur,
      actions,
      version: 4,
    },
  };
}
