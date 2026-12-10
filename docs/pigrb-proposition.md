# Module PIGRB (lot 2) : proposition à valider

Gestion des risques budgétaires de la DEAMB (Division des Risques Budgétaires). Version 2 du
10/12/2026. Rien n'est codé : ce document sert à valider le périmètre, le modèle et les règles
avant de commencer.

Sources utilisées :
- le **document de référence fonctionnelle et méthodologique** du module PIGRB fourni par la
  DEAMB (sections 1 à 20), appelé ci-dessous « la référence » ;
- le code de l'ancienne application (base « topdirect ») : services PHP, tables, scripts des
  formulaires, et les nomenclatures de risques de sa base. Les tables d'agents et d'utilisateurs
  n'ont pas été lues.

Principe : la référence fait foi pour les règles. Ce qui y est marqué « à valider par la DEAMB »
est isolé dans des paramètres modifiables sans toucher au code, avec des valeurs provisoires
signalées comme telles. Aucune borne institutionnelle n'est inventée : les valeurs provisoires
sont celles de l'ancienne application.

## 1. Cartographie de l'existant

### 1.1 Fonctionnalités et tables

| Domaine | Tables anciennes | Service ancien | État |
| --- | --- | --- | --- |
| Registre (fiche de risque) | fiches_risques, sources_risques, documents_risques, commentaires_fiches_risques, historique_workflow_risques, categories, sub_categories | FicheRBService, Fiche_rbsController | Opérationnel |
| Évaluation | evaluations_risques et 9 tables filles (probabilités, impacts, criticités, résiduelles, mesures d'atténuation, pertes attendues, sources, validations), analyses_narratives | EvaluationRisqueService | Opérationnel, sauf modification et historique (vues vides) |
| Cartographie et tableau de bord | (lecture des évaluations validées) | Cartographie_risquesTable | Opérationnel |
| Alertes | parametres_alertes, alertes_risques | AlerteRisqueService | Opérationnel (détection lancée à la main) |
| Données économiques | sources_donnees, jeux_donnees, donnees_economiques, arbitrages_donnees | DonneesEconomiquesService, ArbitrageDonneesService | Opérationnel |
| Simulations | modeles_simulation, coefficients_economiques, simulations, simulation_modeles, hypotheses_simulation, chocs_economiques, transmissions_simulation, versions_simulation, resultats_simulation, validations_simulation | SimulationService, ModelesSimulationService, MoteurSimulationService, PropagationChocsService | Opérationnel |
| Déclaration sur les risques (DRB) | aucune | vues `declaration_rb` | Ébauche : affiche une fiche, sans sélection des risques ni production du document |
| Passifs éventuels | aucune | aucun | Absent |

Hors du lot 2 (à confirmer) : le site public de l'ancienne application (publications, galeries,
carrousels, newsletter, témoignages, partenaires, messages, statistiques de visites).

### 1.2 Calculs déjà implémentés dans l'ancienne application

| Calcul | Règle ancienne | Conforme à la référence ? |
| --- | --- | --- |
| Niveau de probabilité | < 10 % → 1, < 30 % → 2, < 50 % → 3, < 70 % → 4, sinon 5 (« seuils provisoires ») | Bornes non validées (réf. 4.1) : gardées comme valeurs provisoires paramétrables |
| Niveau d'impact | < 0,1 % du PIB → 1, < 0,5 → 2, < 1 → 3, ≤ 3 → 4, > 3 → 5 | Oui (réf. 4.2) |
| Impact retenu pour la criticité | Le plus haut niveau parmi les impacts **défavorables** de l'évaluation | Règle non écrite dans la référence : à confirmer |
| Criticité | P × I, de 1 à 25 | Oui, mais formule à confirmer (réf. 5.1) |
| Classes de criticité | faible 1–4, modérée 5–9, élevée 10–14, critique 15–25 | Bornes non validées (réf. 5.2) : valeurs provisoires paramétrables |
| Alerte exceptionnelle | P = 1 et I = 5 (probabilité très faible, impact extrême) | Absente de la référence : à confirmer |
| Perte attendue | P / 100 × impact financier ; horizons de la probabilité et de la perte identiques | Oui (réf. 6.2) |
| Criticité résiduelle et variation | Niveaux recalculés depuis la probabilité et l'impact résiduels ; (brute − résiduelle) / brute × 100 | Oui (réf. 5.4, 7.1), mais sans justification par composante |
| Valeur après choc | absolue : V0 + ΔV ; relative : V0 × (1 + r/100) | Oui (réf. 10.3) |
| Choc progressif | variation × (t − début) / (fin − début) | Équivalent à la formule de la référence (10.3) |
| Transmission | élasticité, multiplicateur, sensibilité, coefficient direct, avec retard | Oui (réf. 8.2, 8.3) |

### 1.3 Nomenclature existante

La base ancienne contient 7 familles (R1 à R7) et 43 sous-catégories, sur **deux niveaux**. La
référence en demande **trois** : famille → catégorie → sous-catégorie. Les libellés des familles
diffèrent un peu de la référence (par exemple « Dettes publiques » contre « Risques liés à la
dette publique ») : on reprend ceux de la référence. Trois sous-catégories « Autre
sous-catégorie » sont en double (familles R2, R3 et R6).

### 1.4 Écarts avec la référence

1. **Classification** sur deux niveaux au lieu de trois (réf. 3.2).
2. **Nature du risque** : seule l'origine endogène / exogène existe. Les axes direct / indirect et
   explicite / contingent manquent (réf. 3.3).
3. **Temporalité** : seul l'horizon est saisi. Manquent la date de début et la date de fin
   d'exposition, la période de référence, la tendance et le statut actif, inactif ou clôturé,
   distinct du circuit de validation (réf. 3.4).
4. **Sources** : une seule source par fiche, saisie à la création. La référence en veut plusieurs
   par fiche, de trois types, avec le bilan des imports (lignes acceptées, rejetées, rapport
   d'erreurs) (réf. 3.5).
5. **Mesures d'atténuation** rattachées à une évaluation et non au risque. Il manque la
   référence, l'avancement, le coût exécuté, les justificatifs et les indicateurs d'exécution
   (réf. 7).
6. **Calculs non contrôlés** : aucun statut « Non calculable » ; la version de la méthode et la
   formule utilisée ne sont pas conservées (réf. 17).
7. **Valeurs manquantes remplacées par zéro dans le moteur de simulation** : une variation absente
   compte pour 0, et un coefficient ou une valeur de référence absents sont ignorés sans le
   signaler. C'est interdit par la référence (réf. 17).
8. **Agrégation des effets** toujours additive, même pour des relations multiplicatives (réf. 10.5).
9. **Séparation des fonctions** : rien n'empêche une même personne de valider techniquement puis
   définitivement sa propre fiche.
10. **Absents** : passifs éventuels (réf. 11), sélection et production de la DRB (réf. 12 et 14),
    indicateurs d'exécution des mesures (réf. 13.3), comparaison des évaluations successives
    (réf. 13.5).

### 1.5 Données présentes dans l'ancienne base

L'ancienne base contient quelques fiches de risque saisies en novembre et décembre 2026 (six
plausibles, une manifestement de test), des évaluations, des données économiques, des simulations
et des alertes. Rien de cela n'est une donnée personnelle, mais il faut savoir si ce sont des
données de travail à reprendre ou des essais (question 9).

## 2. Découpage proposé

Chaque sous-lot suit la méthode habituelle : API et tests, puis écrans Angular, puis le suivant.

1. **5a. Registre des risques (RRB)** : nomenclature à trois niveaux, natures du risque, fiche de
   risque complète, sources multiples et pièces justificatives (antivirus comme pour les
   demandes), commentaires, circuit de validation et historique.
2. **5b. Évaluation, criticité et cartographie** : paramètres méthodologiques versionnés, service
   de calcul central, évaluation versionnée (brute et résiduelle), perte potentielle et attendue,
   matrice 5 × 5, hiérarchisation multicritère, comparaison des évaluations successives.
3. **5c. Mesures d'atténuation** : mesures rattachées au risque, suivi de l'exécution, coûts,
   taux d'exécution, variation de criticité, réduction de la perte attendue.
4. **5d. Alertes** : règles paramétrables, contrôle quotidien planifié, alertes à prendre en
   charge, notifications.
5. **5e. Données économiques** : catalogue des variables, sources, jeux de données, import CSV ou
   Excel avec rapport d'erreurs, validation, arbitrage, donnée retenue, indicateurs dérivés
   (croissance, inflation, change, solde et dette en % du PIB).
6. **5f. Transmissions, simulations et tests de résistance** : variables et coefficients,
   modèles, hypothèses, chocs et profils, exécution, versions figées, résultats, validation.
7. **5g. Passifs éventuels** : garanties, PPP, contentieux, engagements conditionnels ;
   exposition attendue.
8. **5h. Tableaux de bord, rapports et DRB** : indicateurs généraux, financiers, de mesures et de
   circuit ; sélection des risques pour la DRB selon des critères paramétrables ; production de
   la DRB, puis validation humaine avant toute diffusion.

## 3. Modèle de données proposé (schéma `pigrb`)

Mêmes conventions que le noyau : `id` interne, `uuid` exposé, colonnes d'audit et `version`
(verrou optimiste), `id_ancien` pour la reprise, montants en `numeric`, horodatages UTC. Les
noms de colonnes anciens, en français et clairs, sont gardés (`horizon_temporel`,
`facteurs_declencheurs`, `canaux_transmission`, `probabilite`, `niveau_probabilite`,
`score_criticite`, `impact_pib`…). Les renommages sont listés à l'annexe A.

**Référentiels** (codes `^[A-Z0-9_]{1,30}$`) : `famille_risque` (R1 à R7), `categorie_risque`,
`sous_categorie_risque` (chacune liée à son parent : l'API refuse une sous-catégorie qui
n'appartient pas à la catégorie choisie), `nature_risque` (trois axes distincts : origine,
mode, caractère), `variable_economique`, `unite`, `institution`.

**Paramètres méthodologiques** : `parametre_methode`, une version par ensemble de règles (bornes
de probabilité, bornes d'impact, formule et classes de criticité, règle de l'impact retenu,
alerte exceptionnelle, arrondis), avec une date d'effet et un statut (PROVISOIRE, VALIDE). Chaque
calcul enregistre la version utilisée.

**5a. Registre**
- `fiche_risque` : référence (RB-AAAA-NNNN), intitulé, description, date d'identification,
  agent responsable, structure concernée, origine de l'identification, famille, catégorie,
  sous-catégorie, natures, horizon (1, 3 ou 5 ans), dates de début et de fin d'exposition,
  période de référence, tendance (hausse, stable, baisse), statut du risque (actif, inactif,
  clôturé), statut du circuit, facteurs déclencheurs, canaux de transmission, variables
  concernées.
- `fiche_source` : type (en ligne, document, import) ; institution, adresse web, date de
  consultation ; ou document, date, version ; ou import, date, lignes lues, acceptées, rejetées,
  rapport d'erreurs ; commentaire et auteur. Fichiers par `noyau.document`.
- `fiche_commentaire` (observation, demande de correction, réponse, validation) et
  `fiche_historique` (transitions, ancienne et nouvelle valeur, motif).

**5b. Évaluation** : les tables filles 1:1 de l'ancienne base sont regroupées dans une seule table.
- `evaluation` : fiche, numéro de version, type (initiale, annuelle, événementielle), période,
  date, événement déclencheur, version de la méthode ; **brut** : probabilité (%), méthode
  d'estimation, source, niveau de confiance, justification, niveau de probabilité, niveau
  d'impact retenu, score et classe ; **résiduel** : les mêmes, plus la justification de chaque
  composante ; perte potentielle, perte attendue brute et résiduelle, chacune avec son unité,
  son statut de calcul (CALCULE, NON_CALCULABLE) et sa raison ; statut.
- `evaluation_impact` (plusieurs par évaluation) : nature (recettes, dépenses, solde, dette,
  trésorerie), secteur, variable, montant en milliards de CDF, PIB utilisé et sa période, impact
  en % du PIB, niveau, sens (défavorable, favorable, mixte), délai, transmission, hypothèses.
- `evaluation_source`, `evaluation_historique`.

**5c. Mesures** : `mesure_attenuation` (référence, risque, intitulé, description, objectif,
responsable, dates de début, de fin prévue et de fin réelle, coûts estimé et exécuté avec devise,
période et source, indicateur de résultat, avancement en %, statut, résultats, commentaires),
justificatifs par `noyau.document`.

**5d. Alertes** : `regle_alerte` et `alerte`, notifications par `noyau.notification`.

**5e. Données** : `source_donnees`, `jeu_donnees`, `observation` (variable, période, fréquence,
valeur, unité, nature, source, jeu, statut), `arbitrage` (observation retenue pour une variable
et une période, justification, analyste), historique de validation.

**5f. Simulations** : `coefficient` (source, cible, type : niveau, élasticité, sensibilité ;
valeur, retard, modèle, justification, source, statut), `modele`, `simulation` (référence, type,
périodes, fréquence, horizon, moteur, statut), `hypothese`, `choc`, `version_simulation` (copie
figée des hypothèses, chocs, modèles, coefficients, paramètres et sources), `resultat` (version,
variable, période, unité, valeurs, écarts, statut de calcul), `validation_simulation`.

**5g. Passifs** : `passif_eventuel` (nature, bénéficiaire, institution, montant maximal,
probabilité d'appel, exposition estimée, échéance, source, risque lié, statut, historique).

**5h. Rapports** : `critere_selection_drb` (paramétrable), `drb` (période, version, auteur,
statut, sources, références des validations) et `drb_risque` (risques retenus, motif).

## 4. Règles

### 4.1 Calculs (référence, sections 4 à 10 et 17)

- Toutes les formules vivent dans un service de calcul unique côté API. Chaque fonction vérifie
  les entrées (présence, type, unité, période, dénominateur), rend soit une valeur, soit « Non
  calculable » avec la raison, et précise la formule et la version de méthode utilisées. Une
  valeur manquante n'est **jamais** remplacée par zéro.
- L'écran peut pré-calculer pour l'affichage ; l'API recalcule et c'est sa valeur qui est
  enregistrée.
- Chaque formule a ses tests unitaires, avec les exemples de la référence (500 / 100 000 → 0,5 %
  du PIB ; 20 % × 500 → 100 ; criticité de 20 à 10 → réduction de 50 %).
- Les agrégations (tableaux de bord, simulations) ne portent que sur des montants comparables :
  même devise, même période, même périmètre. Les effets ne sont additionnés que si le modèle les
  déclare additifs.

### 4.2 Circuit de validation

- Statuts du registre (réf. 15) : brouillon → soumis → à corriger ou validé techniquement →
  validé → clôturé. L'étape « validé techniquement » vient de l'ancienne application et
  correspond à la validation technique de la référence.
- Motif obligatoire pour une demande de correction, un rejet ou une clôture.
- Une évaluation validée n'est plus modifiable : on en crée une nouvelle version. Toute
  modification d'une donnée validée est tracée (utilisateur, date, ancienne valeur, nouvelle
  valeur, motif) dans le journal d'audit du noyau.
- Séparation des fonctions : personne ne valide sa propre fiche ou sa propre évaluation, et les
  validations technique et finale sont faites par deux personnes différentes.
- Les simulations, les modèles, les coefficients et la DRB ont leurs propres statuts.
- La DRB n'est jamais diffusée automatiquement.

## 5. Rôles et permissions du module

On reprend les rôles de la référence (section 15), qui correspondent aux anciens rôles. Ils sont
attribués comme ceux du noyau, sur un périmètre et pour une période. Décision du 11/12/2026 : le
registre est commun à toute la DEAMB, chaque permission PIGRB vaut pour toutes les fiches quel que
soit le périmètre du rôle (la structure de la fiche reste une information).

| Rôle PIGRB | Ancien rôle | Peut |
| --- | --- | --- |
| PIGRB_LECTEUR | Utilisateur | Consulter le registre, les évaluations validées et les tableaux de bord |
| PIGRB_SAISIE | Agent de saisie | Créer ses fiches, ajouter des sources, soumettre, répondre aux corrections |
| PIGRB_ANALYSTE | Analyste | Saisir des fiches, vérifier, évaluer, demander des corrections, valider techniquement (jamais ses propres fiches), simuler |
| PIGRB_SUPERVISEUR | Superviseur | Valider définitivement, superviser les rapports et la DRB |
| PIGRB_ADMIN | Administrateur | Nomenclatures, paramètres méthodologiques, règles d'alerte, modèles |

Le « Super admin » de l'ancienne application correspond à ADMIN_GENERAL du noyau. Le rôle
PIGRB_VALIDEUR de la version 1 est abandonné : la référence confie la validation finale au
superviseur.

Permissions (les anciennes `fiche_*` sont en annexe A) :
- `pigrb.risque.{consulter,saisir,evaluer,valider_technique,valider,cloturer}` ;
- `pigrb.mesure.gerer`, `pigrb.alerte.{traiter,parametrer}`, `pigrb.donnee.{saisir,valider}` ;
- `pigrb.simulation.{executer,valider}`, `pigrb.drb.{preparer,valider}` ;
- `pigrb.referentiel.gerer`, `pigrb.methode.gerer`, `pigrb.export`.

## 6. Questions à trancher par la DEAMB

Les 15 paramètres de la section 19 de la référence restent à valider. En attendant, on part des
valeurs provisoires du §1.2. Questions propres à la mise en œuvre :

1. **Nomenclature** : les 43 sous-catégories actuelles deviennent-elles les **catégories** du
   nouveau modèle, les sous-catégories restant à définir ? Ou faut-il une liste complète sur trois
   niveaux ?
2. **Probabilité et criticité** : confirmer ou remplacer les bornes provisoires (probabilité
   10 / 30 / 50 / 70 % ; classes 1–4, 5–9, 10–14, 15–25) et la formule P × I.
3. **Impact retenu** : la criticité repose-t-elle sur le plus fort impact défavorable de
   l'évaluation, comme dans l'ancienne application ?
4. **Alerte exceptionnelle** (P = 1 et I = 5) : à garder ?
5. **Validation** : qui tient le rôle d'analyste (validation technique) et celui de superviseur
   (validation finale) ? Par exemple les chefs de bureau de la division RB et le chef de division.
6. **Monnaie** : CDF seulement, ou CDF et USD (avec quel taux, de quelle source) ?
7. **Simulations** : la première version peut-elle se limiter au moteur paramétrique
   (coefficients saisis), les modèles économétriques étant estimés hors de l'application ?
8. **Mesures** : peuvent-elles être rattachées au risque plutôt qu'à une évaluation ?
9. **Reprise** : les fiches, évaluations, données et simulations de l'ancienne base sont-elles à
   reprendre, ou étaient-ce des essais ?
10. **Site public** : à refaire, et dans quel lot ?

## 7. Proposition de démarrage

Commencer par **5a (registre)** puis **5b (évaluation)**, avec les valeurs provisoires
paramétrables : ils donnent tout de suite un registre utilisable, et une réponse de la DEAMB ne
changera que des paramètres, pas le code.

## Annexe A. Correspondance des noms anciens et nouveaux

| Ancien | Nouveau | Raison |
| --- | --- | --- |
| fiches_risques.title | fiche_risque.intitule | Nom anglais |
| fiches_risques.rubrique_code | fiche_risque.famille_id | La « rubrique » est la famille R1 à R7 |
| fiches_risques.sous_rubrique_code | fiche_risque.categorie_id | Les anciennes sous-catégories deviennent des catégories (question 1) |
| fiches_risques.workflow_status | fiche_risque.statut_circuit | Distinguer le circuit du statut du risque |
| fiches_risques.status (0/1) | supprimé | Suppression logique remplacée par le statut du risque |
| categories, sub_categories | famille_risque, categorie_risque | Trois niveaux |
| evaluations_* (1:1) | colonnes de `evaluation` | Une seule table par évaluation |
| evaluations_mesures_attenuation | mesure_attenuation | Rattachée au risque (question 8) |
| donnees_economiques | observation | Terme de la référence (section 9) |
| fiche_creer, fiche_modifier | pigrb.risque.saisir | |
| fiche_verifier, fiche_correction, fiche_valider_technique | pigrb.risque.valider_technique | |
| fiche_valider_finale | pigrb.risque.valider | |
| fiche_cloturer | pigrb.risque.cloturer | |
| fiche_supprimer | supprimé | Un risque n'est jamais supprimé du registre (réf. 1) |
| documents_telecharger, historique_consulter, registre, fiche_consulter | pigrb.risque.consulter | |
| parametres | pigrb.methode.gerer, pigrb.referentiel.gerer | |
