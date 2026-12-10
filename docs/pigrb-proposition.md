# Module PIGRB (lot 2) : proposition à valider

Gestion des risques budgétaires de la DEAMB. Version de travail du 10/12/2026, établie à partir de la
structure de l'ancienne application (base « topdirect », 30 tables liées aux risques). Rien n'est
codé : ce document sert à valider le périmètre, le modèle et les règles avant de commencer.

## 1. Ce que faisait l'ancienne application

| Domaine | Tables anciennes | Rôle |
| --- | --- | --- |
| Registre des risques | fiches_risques, sources_risques, documents_risques, commentaires_fiches_risques, historique_workflow_risques, categories, sub_categories | Fiche d'identification d'un risque (rubrique, origine, horizon, facteurs déclencheurs, canaux de transmission), ses sources et pièces, circuit de validation |
| Évaluation | evaluations_risques et ses 9 tables filles (probabilités, impacts, criticités, résiduelles, mesures d'atténuation, pertes attendues, sources, validations), analyses_narratives | Évaluation datée et versionnée d'un risque : probabilité, impacts budgétaires, criticité, mesures, risque résiduel, perte attendue |
| Alertes | parametres_alertes, alertes_risques | Règles (seuil, échéance, donnée manquante) et alertes à traiter |
| Données économiques | sources_donnees, jeux_donnees, donnees_economiques, arbitrages_donnees | Séries de variables (valeur, période, nature : observée, estimée, hypothèse), validation, arbitrage entre sources concurrentes |
| Simulations et tests de résistance | modeles_simulation, coefficients_economiques, simulations, simulation_modeles, hypotheses_simulation, chocs_economiques, transmissions_simulation, versions_simulation, resultats_simulation, validations_simulation | Chocs appliqués à des variables, propagés par des coefficients (élasticités, multiplicateurs, retards), résultats comparés à la référence, versions figées et validées |

Hors du lot 2 (à confirmer) : le site public de l'ancienne application (publications, galeries,
carrousels, newsletter, témoignages, partenaires, messages des visiteurs, statistiques de visites).

## 2. Découpage proposé

Chaque sous-lot suit la méthode habituelle : API et tests, puis écrans Angular, puis le suivant.

1. **5a. Registre des risques** : rubriques et sous-rubriques, fiche de risque, sources et pièces
   jointes (antivirus comme les demandes), commentaires, circuit de validation et historique.
2. **5b. Évaluation et cartographie** : évaluation versionnée (probabilité, impacts, criticité
   calculée, mesures d'atténuation, risque résiduel, perte attendue), validation à deux niveaux,
   matrice de criticité (carte de chaleur) et tableau de bord des risques.
3. **5c. Alertes** : règles paramétrables, contrôle quotidien planifié, alertes à prendre en charge,
   notifications dans l'application.
4. **5d. Données économiques** : catalogue des variables, sources, jeux de données versionnés,
   import CSV ou Excel, validation, arbitrage.
5. **5e. Simulations et tests de résistance** : modèles, coefficients, chocs, exécution, versions
   figées, résultats et validation.
6. **5f. Analyses et rapports** : textes d'analyse liés aux évaluations et aux tableaux de bord,
   export du registre et des résultats.

## 3. Modèle de données proposé (schéma `pigrb`)

Mêmes conventions que le noyau : `id` interne, `uuid` exposé, colonnes d'audit et `version`
(verrou optimiste), `id_ancien` pour la reprise, montants en `numeric`, horodatages UTC.

**Référentiels** (codes `^[A-Z0-9_]{1,30}$`) : `rubrique`, `sous_rubrique`, `variable_economique`
(catalogue des variables, au lieu des codes libres de l'ancienne base), `unite`.

**5a. Registre**
- `fiche_risque` : référence (RB-AAAA-NNN), intitulé, description, sous-rubrique, origine
  (interne, externe), horizon en années, facteurs déclencheurs, canaux de transmission, structure
  responsable (bureau de la division RB), statut, auteur.
- `fiche_source` : mode de collecte, institution, adresse web, dates de réception et de
  consultation, auteur, commentaire ; pièce jointe par `noyau.document`.
- `fiche_commentaire` : type (observation, demande de correction, réponse, validation), texte, auteur.
- `fiche_historique` : transitions de statut, sur le modèle de `demande_historique`.

**5b. Évaluation** (les 1:1 de l'ancienne base sont regroupés dans une seule table)
- `evaluation` : fiche, numéro de version, type (initiale, annuelle, événementielle), période,
  date, événement déclencheur ; probabilité (%), niveau de probabilité, méthode, niveau de
  confiance, justification ; niveau d'impact retenu ; score et classe de criticité (calculés) ;
  probabilité et impact résiduels, score et classe résiduels (calculés) ; perte attendue (calculée)
  avec méthode et limites ; statut.
- `evaluation_impact` (plusieurs par évaluation) : nature (recettes, dépenses, solde, dette,
  trésorerie), secteur, variable budgétaire, montant, monnaie, impact en % du PIB, niveau, sens
  (défavorable, favorable, mixte), délai, hypothèses.
- `mesure_attenuation` : intitulé, objectif, responsable et institution, coûts estimé et réel,
  monnaie, dates prévues et réelles, statut, résultat, indicateur.
- `evaluation_source`, `evaluation_historique` (validations et transitions).

**5c. Alertes** : `regle_alerte` (déclencheur seuil, échéance ou donnée manquante, indicateur,
opérateur, seuil, délai, niveau, fréquence, active) et `alerte` (règle, évaluation, valeurs
observée et seuil, niveau, statut, prise en charge, traitement, observation). Les notifications
passent par `noyau.notification`.

**5d. Données** : `source_donnees`, `jeu_donnees` (périodicité, version, statut), `donnee`
(variable, période, valeur, nature, statut), `arbitrage` (donnée retenue pour une variable et une
période, justification).

**5e. Simulations** : `modele` (type, variable cible, version, statut), `coefficient` (variable
source, variable cible, valeur, type de relation, retard, période de validité, statut),
`simulation` (type simulation ou test de résistance, période, fréquence, horizon, statut),
`hypothese`, `choc` (variable, variation absolue ou en %, profil, période), `version_simulation`
(copie figée des hypothèses, chocs et coefficients en JSON, date d'exécution) et `resultat`
(variable, période, valeurs de référence et simulée, écarts).

**5f.** `analyse` (type, titre, texte, période, statut, validée par).

## 4. Règles proposées

- **Criticité** : probabilité et impact notés de 1 à 5 ; score = probabilité × impact (1 à 25) ;
  classes faible (1–4), modérée (5–9), élevée (10–16), critique (17–25). Une criticité critique
  déclenche une alerte. Mêmes calculs pour le risque résiduel ; variation en %.
- **Perte attendue** = probabilité × impact financier, dans la monnaie de l'impact.
- **Circuit d'une fiche et d'une évaluation** : brouillon → soumise → à corriger ou validée
  techniquement → validée → close. Motif obligatoire pour une demande de correction ou un rejet.
  Une évaluation validée n'est plus modifiable : on en crée une nouvelle version.
- **Séparation des fonctions** : on ne valide ni sa propre fiche ni sa propre évaluation ; les
  deux niveaux de validation sont tenus par deux personnes différentes.
- **Simulations** : une exécution produit une version figée ; seuls des coefficients et des
  données validés peuvent servir à une simulation soumise à validation.
- **Journal** : toute transition et toute modification est inscrite au journal d'audit du noyau.

## 5. Rôles et permissions du module

Les 6 rôles de l'ancienne application deviennent des rôles du module PIGRB, attribués comme ceux
du noyau (périmètre et période) :

| Rôle PIGRB | Ancien rôle | Peut |
| --- | --- | --- |
| PIGRB_LECTEUR | Utilisateur | Consulter le registre, les évaluations validées et les tableaux de bord |
| PIGRB_SAISIE | Agent de saisie | Saisir fiches, sources, données et mesures |
| PIGRB_ANALYSTE | Analyste | Évaluer, simuler, rédiger les analyses |
| PIGRB_SUPERVISEUR | Superviseur | Valider techniquement, arbitrer les données, traiter les alertes |
| PIGRB_VALIDEUR | (nouveau) | Validation finale |
| PIGRB_ADMIN | Administrateur | Référentiels, règles d'alerte, modèles et coefficients |

Le « Super admin » de l'ancienne application correspond à ADMIN_GENERAL du noyau.

Permissions : `pigrb.risque.{consulter,saisir,evaluer,valider_technique,valider}`,
`pigrb.alerte.{traiter,parametrer}`, `pigrb.donnee.{saisir,valider}`,
`pigrb.simulation.{executer,valider}`, `pigrb.referentiel.gerer`, `pigrb.export`.

## 6. Questions à trancher par la DEAMB

1. **Rubriques** : la liste des rubriques et sous-rubriques de risques (codes et libellés).
2. **Criticité** : les échelles 1 à 5 et les seuils des classes proposés ci-dessus conviennent-ils ?
   Comment traduire une probabilité en % et un impact en % du PIB en niveaux 1 à 5 ?
3. **Validation** : qui valide techniquement (chef du bureau concerné, chef de la division RB ?)
   et qui valide en dernier (Directeur-Chef de Service ?).
4. **Monnaie** : CDF seulement, ou CDF et USD (avec quel taux de change et quelle source) ?
5. **Simulations** : la première version peut-elle se limiter à la propagation linéaire des chocs
   par coefficients (élasticités, multiplicateurs, retards) ? Les modèles économétriques
   seraient alors estimés hors de l'application et seuls leurs coefficients y seraient saisis.
6. **Reprise** : l'ancienne application contient-elle des fiches, évaluations ou données
   économiques réelles à reprendre, ou le module démarre-t-il vide ?
7. **Site public** : publications, galeries, newsletter, etc. sont-ils à refaire, et dans quel lot ?

## 7. Proposition de démarrage

Commencer par **5a (registre)** puis **5b (évaluation et cartographie)** : ils ne dépendent que des
réponses aux questions 1 à 4 et donnent tout de suite un registre utilisable. Les données
économiques et les simulations (5d, 5e) viennent ensuite, une fois la question 5 tranchée.
