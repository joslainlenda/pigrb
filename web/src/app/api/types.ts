// Types tirés du contrat OpenAPI (fichier noyau.ts généré par « npm run contrat:types », à ne pas modifier à la main).
import type { components } from './noyau';

type Schemas = components['schemas'];

export type ValeurReferentiel = Schemas['ValeurReferentiel'];
export type Probleme = Schemas['Probleme'];
export type Session = Schemas['Session'];
export type Compte = Schemas['Compte'];
export type CompteAvecLien = Schemas['CompteAvecLien'];
export type LienActivation = Schemas['LienActivation'];
export type StatutCompte = Schemas['StatutCompte'];
export type AgentResume = Schemas['AgentResume'];
export type Attribution = Schemas['Attribution'];
export type Role = Schemas['Role'];
export type MetaPagination = Schemas['MetaPagination'];
export type Structure = Schemas['Structure'];
export type AttributionSaisie = Schemas['AttributionSaisie'];

/** Réponse des listes paginées du contrat. */
export interface Page<T> {
  donnees: T[];
  meta: MetaPagination;
}
export type Permission = Schemas['Permission'];
export type EvenementAudit = Schemas['EvenementAudit'];
export type DemandeSaisie = Schemas['DemandeSaisie'];
export type StatutDemande = Schemas['StatutDemande'];
export type ReferentielsPublics = Schemas['ReferentielsPublics'];
export type DemandeResume = Schemas['DemandeResume'];
export type Demande = Schemas['Demande'];
export type CandidatDoublon = Schemas['CandidatDoublon'];
export type EvenementHistorique = Schemas['EvenementHistorique'];
export type Agent = Schemas['Agent'];
export type AgentSaisie = Schemas['AgentSaisie'];
export type StatutAgent = Schemas['StatutAgent'];
export type Affectation = Schemas['Affectation'];
export type Transfert = Schemas['Transfert'];
export type Famille = Schemas['Famille'];
export type ElementRemuneration = Schemas['ElementRemuneration'];
export type CompteBancaire = Schemas['CompteBancaire'];
export type CompteBancaireSaisie = Schemas['CompteBancaireSaisie'];
export type Statistiques = Schemas['Statistiques'];
export type Notification = Schemas['Notification'];
