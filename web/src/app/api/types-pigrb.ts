// Types du module PIGRB tirés du contrat (pigrb.ts généré depuis contrats/pigrb.openapi.yaml, à ne pas modifier à la main).
import type { components, paths } from './pigrb';

type Schemas = components['schemas'];

export type Nomenclature = Schemas['Nomenclature'];
export type CodeLibelle = Schemas['CodeLibelle'];
export type StatutCircuit = Schemas['StatutCircuit'];
export type StatutRisque = Schemas['StatutRisque'];
export type ActionFiche = Schemas['ActionFiche'];
export type FicheRisqueSaisie = Schemas['FicheRisqueSaisie'];
export type FicheRisqueModification = Schemas['FicheRisqueModification'];
export type FicheRisqueResume = Schemas['FicheRisqueResume'];
export type FicheRisque = Schemas['FicheRisque'];
export type SourceSaisie = Schemas['SourceSaisie'];
export type SourceFiche = Schemas['SourceFiche'];
export type CommentaireFiche = Schemas['CommentaireFiche'];
export type EtapeFiche = Schemas['EtapeFiche'];

// Étape 5b : évaluations, méthode et cartographie.
export type StatutEvaluation = Schemas['StatutEvaluation'];
export type ActionEvaluation = Schemas['ActionEvaluation'];
export type TypeEvaluation = Schemas['TypeEvaluation'];
export type SensImpact = Schemas['SensImpact'];
export type NatureImpact = Schemas['NatureImpact'];
export type ImpactSaisie = Schemas['ImpactSaisie'];
export type ImpactEvaluation = Schemas['ImpactEvaluation'];
export type StatutMesure = Schemas['StatutMesure'];
export type MesureAttenuation = Schemas['MesureAttenuation'];

// Étape 5c : mesures d'atténuation du risque et leur suivi.
export type StatutMesureRisque = Schemas['StatutMesureRisque'];
export type MesureResume = Schemas['MesureResume'];
export type Mesure = Schemas['Mesure'];
export type MesureSaisie = Schemas['MesureSaisie'];
export type MesureModification = Schemas['MesureModification'];
export type SuiviSaisie = Schemas['SuiviSaisie'];
export type SuiviMesure = Schemas['SuiviMesure'];
export type JustificatifMesure = Schemas['JustificatifMesure'];
export type SyntheseMesures = Schemas['SyntheseMesures'];
/** Réponse de GET /fiches/{uuid}/mesures : mesures, synthèse, droit de gérer et obstacle. */
export type ListeMesures =
  paths['/fiches/{uuid}/mesures']['get']['responses']['200']['content']['application/json'];
/** EvaluationSaisie du contrat : EvaluationModification avec ces champs obligatoires. */
export type EvaluationSaisie = Schemas['EvaluationModification'] &
  Required<
    Pick<
      Schemas['EvaluationModification'],
      'type' | 'periode' | 'date_evaluation' | 'impacts' | 'sources'
    >
  >;
export type EvaluationModification = Schemas['EvaluationModification'];
export type EvaluationResume = Schemas['EvaluationResume'];
export type Evaluation = Schemas['Evaluation'];
export type ComparaisonEvaluation = Schemas['ComparaisonEvaluation'];
export type ResultatCalcul = Schemas['ResultatCalcul'];
export type TraceCalcul = Schemas['TraceCalcul'];
export type EtapeEvaluation = Schemas['EtapeEvaluation'];
export type MethodeResume = Schemas['MethodeResume'];
export type MethodeEvaluation = Schemas['MethodeEvaluation'];
export type ClasseCriticite = Schemas['ClasseCriticite'];
export type Cartographie = Schemas['Cartographie'];
export type LigneCartographie = Schemas['LigneCartographie'];
export type MethodeAppliquee = Schemas['MethodeAppliquee'];
export type StatutAlerte = Schemas['StatutAlerte'];
export type NiveauAlerte = Schemas['NiveauAlerte'];
export type ActionAlerte = Schemas['ActionAlerte'];
export type AlerteResume = Schemas['AlerteResume'];
export type Alerte = Schemas['Alerte'];
export type RegleAlerte = Schemas['RegleAlerte'];
export type RegleAlerteModification = Schemas['RegleAlerteModification'];
export type BilanControle = Schemas['BilanControle'];
/** Réponse de GET /alertes : page, compteurs par statut et droit de lancer un contrôle. */
export type ListeAlertes =
  paths['/alertes']['get']['responses']['200']['content']['application/json'];
export type VariableEconomique = Schemas['VariableEconomique'];
export type SourceDonnees = Schemas['SourceDonnees'];
export type CatalogueDonnees = Schemas['CatalogueDonnees'];
export type NatureObservation = Schemas['NatureObservation'];
export type StatutJeu = Schemas['StatutJeu'];
export type ActionJeu = Schemas['ActionJeu'];
export type StatutDonneeRetenue = Schemas['StatutDonneeRetenue'];
export type ObservationSaisie = Schemas['ObservationSaisie'];
export type Observation = Schemas['Observation'];
export type ObservationCandidate = Schemas['ObservationCandidate'];
export type JeuDonneesSaisie = Schemas['JeuDonneesSaisie'];
export type JeuDonneesModification = Schemas['JeuDonneesModification'];
export type JeuDonneesResume = Schemas['JeuDonneesResume'];
export type JeuDonnees = Schemas['JeuDonnees'];
export type TableauDonnees = Schemas['TableauDonnees'];
export type CelluleDonnees = Schemas['CelluleDonnees'];
export type IndicateursDonnees = Schemas['IndicateursDonnees'];
/** Réponse de GET /jeux-donnees : page et droit de saisir. */
export type ListeJeux =
  paths['/jeux-donnees']['get']['responses']['200']['content']['application/json'];
export type TypeCoefficient = Schemas['TypeCoefficient'];
export type AgregationModele = Schemas['AgregationModele'];
export type TypeSimulation = Schemas['TypeSimulation'];
export type StatutSimulation = Schemas['StatutSimulation'];
export type ActionSimulation = Schemas['ActionSimulation'];
export type ModeChoc = Schemas['ModeChoc'];
export type ProfilChoc = Schemas['ProfilChoc'];
export type CatalogueSimulations = Schemas['CatalogueSimulations'];
export type CoefficientSaisie = Schemas['CoefficientSaisie'];
export type Coefficient = Schemas['Coefficient'];
export type ModeleSimulationSaisie = Schemas['ModeleSimulationSaisie'];
export type ModeleSimulationModification = Schemas['ModeleSimulationModification'];
export type ModeleSimulationResume = Schemas['ModeleSimulationResume'];
export type ModeleSimulation = Schemas['ModeleSimulation'];
export type ChocSaisie = Schemas['ChocSaisie'];
export type Choc = Schemas['Choc'];
export type HypotheseSaisie = Schemas['HypotheseSaisie'];
export type Hypothese = Schemas['Hypothese'];
export type SimulationSaisie = Schemas['SimulationSaisie'];
export type SimulationModification = Schemas['SimulationModification'];
export type SimulationResume = Schemas['SimulationResume'];
export type Simulation = Schemas['Simulation'];
export type ResultatAnnuelSimulation = Schemas['ResultatAnnuelSimulation'];
export type IndicateurSimulation = Schemas['IndicateurSimulation'];
export type VersionSimulation = Schemas['VersionSimulation'];
/** Réponse de GET /modeles-simulation : modèles et droit de les gérer. */
export type ListeModeles =
  paths['/modeles-simulation']['get']['responses']['200']['content']['application/json'];
/** Réponse de GET /simulations : page et droit d'exécuter. */
export type ListeSimulations =
  paths['/simulations']['get']['responses']['200']['content']['application/json'];
export type NaturePassif = Schemas['NaturePassif'];
export type StatutPassif = Schemas['StatutPassif'];
export type ActionPassif = Schemas['ActionPassif'];
export type CataloguePassifs = Schemas['CataloguePassifs'];
export type PassifModification = Schemas['PassifModification'];
export type PassifSaisie = Schemas['PassifSaisie'];
export type PassifResume = Schemas['PassifResume'];
export type Passif = Schemas['Passif'];
export type LigneSynthesePassifs = Schemas['LigneSynthesePassifs'];
export type SynthesePassifs = Schemas['SynthesePassifs'];
/** Réponse de GET /passifs : page et droit de gérer. */
export type ListePassifs =
  paths['/passifs']['get']['responses']['200']['content']['application/json'];
export type TableauDeBordPigrb = Schemas['TableauDeBordPigrb'];
export type TypeCritereDrb = Schemas['TypeCritereDrb'];
export type StatutDrb = Schemas['StatutDrb'];
export type ActionDrb = Schemas['ActionDrb'];
export type CritereDrb = Schemas['CritereDrb'];
export type CritereDrbModification = Schemas['CritereDrbModification'];
export type CriteresDrb = Schemas['CriteresDrb'];
export type DrbModification = Schemas['DrbModification'];
export type DrbSaisie = Schemas['DrbSaisie'];
export type DrbResume = Schemas['DrbResume'];
export type LigneSelectionDrb = Schemas['LigneSelectionDrb'];
export type RisqueDocumentDrb = Schemas['RisqueDocumentDrb'];
export type DocumentDrb = Schemas['DocumentDrb'];
export type Drb = Schemas['Drb'];
/** Réponse de GET /drb : page et droit de préparer. */
export type ListeDrb = paths['/drb']['get']['responses']['200']['content']['application/json'];
