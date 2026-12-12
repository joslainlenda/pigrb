# Contexte du projet PIGRB pour Claude Code

Plateforme intégrée du Ministère du Budget (RDC), pour la DEAMB : Direction des Enquêtes et Analyses Macro-Budgétaires (7 divisions, 21 bureaux, environ 482 agents, 10 utilisateurs au plus par module).
Toujours répondre et commenter en **français**. Développeur unique, qui maîtrise Laravel et Angular.

## Méthode de travail retenue (08/12/2026)

- Backend d'abord, module par module ; chaque module est branché sur Angular dès qu'il est prêt, puis on passe au suivant.
- GitHub sert de sauvegarde. Commits petits et fréquents, messages en français.
- Avant de coder : lire `contrats/noyau.openapi.yaml` (le contrat fait foi) et `docs/decisions.md`.
- Toute modification du modèle ou du contrat : mettre à jour le contrat, régénérer les types du front (`cd web && npm run contrat:types`), ajouter une ligne au registre `docs/decisions.md`.
- Ne jamais supposer une colonne ou une méthode qui n'existe pas : vérifier dans le code ou le contrat.
- Données de test **uniquement fictives**. Aucune donnée réelle d'agent dans le dépôt ni sur l'environnement de test.
- Aucun secret dans Git.

## Ordre des modules

1. **Utilisateurs et accès** (terminé le 08/12/2026, voir les points reportés ci-dessous) : comptes, connexion, activation, rôles, permissions, périmètres, journal d'audit. Comme un compte appartient toujours à un agent, ce module inclut le minimum nécessaire : les 29 structures et une fiche agent simplifiée alimentée par des agents fictifs.
2. Formulaire public d'enregistrement et traitement des demandes (fait le 09/12/2026, hébergement de l'antivirus à prévoir).
3. Gestion complète des agents (affectations, transferts, famille, rémunération, comptes bancaires chiffrés).
4. Reprise des données de l'ancienne application.
5. Module PIGRB (lot 2) : gestion des risques budgétaires.

## Pile technique

- API : Laravel 12, PHP 8.3, PostgreSQL 16, Redis, MinIO (stockage S3), Laravel Sanctum en mode SPA (cookies + XSRF).
- Front : Angular 22 (composants autonomes, signaux, Vitest), proxy `/api` vers l'API en développement.
- Chaque module Laravel vit dans `api/app/Modules/<Module>/` avec ses migrations, routes, modèles, contrôleurs, politiques et tests. Le provider du module charge migrations et routes sous `api/v1/<module>`.
- Tests : Pest (API, sur PostgreSQL réel), Vitest (front). Analyse statique Larastan niveau max, mise en forme Pint.
- Hébergement de test : API sur Laravel Cloud, front sur Vercel (`web/vercel.json`).

## Conventions du modèle de données

- Schémas PostgreSQL : `reference` (référentiels), `noyau` (métier), `audit` (traces en ajout seul), `pigrb` (module PIGRB), `messagerie` (messagerie interne).
- Clés : `id` bigint interne, `uuid` exposé dans l'API ; `code` pour les référentiels (format `^[A-Z0-9_]{1,30}$`).
- Toutes les tables métier ont `cree_le`, `cree_par`, `modifie_le`, `modifie_par`, `version` (macro `$table->colonnesAudit()`). Verrou optimiste : ETag = version, `If-Match` requis en modification, 412 si conflit.
- Historique daté par `date_debut` / `date_fin` avec index uniques partiels (une seule ligne en cours).
- Ancien identifiant conservé dans `id_ancien` pour la reprise.
- Erreurs de l'API au format RFC 9457 (`application/problem+json`), voir `api/app/Support/Probleme.php`.
- Horodatages en UTC (`timestamptz`), affichage en heure de Kinshasa.

## Modèle validé (28 tables)

- `reference` (6) : grade, niveau_etudes, position_administrative, etat_civil, banque, type_element_remuneration. **Faits.**
- `noyau` (20) : structure, agent, agent_affectation, agent_transfert, agent_enfant, agent_element_remuneration, agent_compte_bancaire, document, demande_enregistrement, demande_piece, demande_historique, compte_utilisateur, jeton_compte, module, permission, role, role_permission, attribution_role, notification, parametre.
- `audit` (2) : evenement (chaîné par empreinte, partitionné par année), connexion.
- `messagerie` (4, ajouté le 12/12/2026) : conversation, participant, message, piece_jointe.

Les colonnes exactes de chaque opération sont dans le contrat OpenAPI.

## Règles métier validées par la DEAMB

- Grades (10) : DIRECTEUR, CD, CB, ATA1, ATA2, AGA1, AGA2, AA1, AA2, HUISSIER. La fonction se confond avec le grade ; DIRECTEUR, CD et CB ont `responsable_structure = true`. Le responsable d'une structure est l'agent qui y est affecté avec le grade correspondant (DIRECTEUR pour la DEAMB, CD pour une division, CB pour un bureau).
- Matricule : 6 ou 7 chiffres (`XXX XXX` ou `X XXX XXX`, chiffres uniquement), ou `N.U` pour un agent sans matricule (`matricule_statut` = ATTRIBUE ou NON_ATTRIBUE).
- Statut d'agent : ACTIF, INACTIF (ancien `status = 0`), etc.
- Ville et pays = lieu de naissance (`ville_naissance`, `pays_naissance`) ; la résidence est dans l'adresse.
- Éléments de rémunération : SALAIRE_BASE, PRIME_DIRECTION (Prime DEAMB), PRIME_ETAT (Prime de rétro spécifique, État unique), PRIME_ANALYSE_MACRO (dite « AJOUT »), FRAP. On enregistre seulement si l'agent les perçoit.
- Codes des structures : `DEAMB`, `DIV-<sigle>`, `BUR-<sigle division>-<sigle bureau>`. Liste complète des 29 codes ci-dessous.
- Comptes : un compte appartient toujours à un agent ; l'identifiant est le matricule (ou NU-…). Pas de mot de passe envoyé : lien d'activation valable **24 heures**. Verrouillage de **15 minutes après 5 échecs**. Mots de passe hachés Argon2id. Statuts : EN_ATTENTE_ACTIVATION, ACTIF, DESACTIVE, REVOQUE.
- Demandes publiques : alerte après **10 jours** sans traitement, clôture automatique des demandes incomplètes après **20 jours**, lien de complément valable 20 jours, purge des données des demandes rejetées après **3 mois**. Motif obligatoire pour un rejet ou une demande de complément.
- Séparation des fonctions : personne ne s'attribue un rôle à soi-même ; le rôle Auditeur ne se cumule pas avec un rôle de gestion ; une décision sur une demande ne peut pas être prise par la personne qui l'a saisie.

## Rôles du noyau (8) et permissions (16)

Rôles : ADMIN_GENERAL, ADMIN_TECHNIQUE, ADMIN_FONCTIONNEL, GEST_AGENTS, GEST_UTILISATEURS, DCS (Directeur-Chef de Service), CHEF_DIVISION, AUDITEUR. Un rôle est attribué sur un périmètre (DEAMB, une division ou un bureau) et pour une période.

Permissions : `noyau.demande.{consulter,traiter,decider}`, `noyau.agent.{consulter,gerer,consulter_sensible,gerer_sensible,exporter}`, `noyau.compte.{consulter,gerer}`, `noyau.role.{attribuer,definir}`, `noyau.structure.gerer`, `noyau.referentiel.gerer`, `noyau.parametre.gerer`, `noyau.audit.consulter`. Chaque route protégée du contrat porte son `x-permission`.

Les 6 rôles de l'ancienne application (Super admin, Utilisateur, Agent de saisie, Analyste, Superviseur, Administrateur) sont repris plus tard comme rôles du module PIGRB, pas du noyau.

## Les 29 structures

| Code | Libellé | Parent |
| --- | --- | --- |
| DEAMB | Direction des Enquêtes et Analyses Macro-Budgétaires | — |
| DIV-SSEI | Enquêtes Secteurs Souveraineté, Économie et Infrastructures | DEAMB |
| BUR-SSEI-SOUV | Secteur de souveraineté | DIV-SSEI |
| BUR-SSEI-ECO | Secteur Économie | DIV-SSEI |
| BUR-SSEI-INFRA | Secteur Infrastructures | DIV-SSEI |
| DIV-OPCS | Enquêtes Organismes Publics, Comptes Spéciaux et Services déconcentrés | DEAMB |
| BUR-OPCS-OP | Secteur organismes publics | DIV-OPCS |
| BUR-OPCS-CS | Secteur comptes spéciaux | DIV-OPCS |
| BUR-OPCS-SDEC | Secteur Services déconcentrés | DIV-OPCS |
| DIV-SSDA | Enquêtes Secteurs Sociaux, Diplomatie et Administration | DEAMB |
| BUR-SSDA-SOC | Secteurs sociaux | DIV-SSDA |
| BUR-SSDA-DIPLO | Secteur diplomatie | DIV-SSDA |
| BUR-SSDA-ADMIN | Secteur administration générale | DIV-SSDA |
| DIV-SR | Sources des Recettes | DEAMB |
| BUR-SR-PRIM | Secteur primaire | DIV-SR |
| BUR-SR-SEC | Secteur secondaire | DIV-SR |
| BUR-SR-TERT | Secteur tertiaire | DIV-SR |
| DIV-AMB | Analyses Macro-Budgétaires | DEAMB |
| BUR-AMB-FIN | Bureau secteur financier | DIV-AMB |
| BUR-AMB-REEL | Bureau secteur réel | DIV-AMB |
| BUR-AMB-DEP | Bureau dépenses | DIV-AMB |
| BUR-AMB-REC | Bureau recettes | DIV-AMB |
| DIV-RB | Risques Budgétaires | DEAMB |
| BUR-RB-MACRO | Bureau risques macro-économiques | DIV-RB |
| BUR-RB-SPEC | Bureau risques budgétaires spécifiques | DIV-RB |
| BUR-RB-INST | Bureau risques budgétaires institutionnels | DIV-RB |
| BUR-RB-MODEL | Bureau risques modèles et outils économétriques | DIV-RB |
| DIV-SD | Secrétariat de Directions | DEAMB |
| BUR-SD-SEC | Secrétariat de Direction | DIV-SD |

## Interface (style validé le 08/12/2026, revu le même jour sur une nouvelle référence)

- Écrans authentifiés, sur le modèle de la référence « liste dense » fournie par la DEAMB : fond blanc, menu latéral clair pleine hauteur (sélecteur du compte en tête, entrées avec icône, entrée active sur fond gris très clair, sections « Administration » et « Modules », carte « Environnement de test » et icônes en pied). Chaque page commence par une barre de titre (titre, description courte, action principale à droite), puis une barre d'outils (« Tableau », « Filtrer » avec menu « Où … est … », recherche à droite).
- Bandeau tricolore (10/12/2026) : aussi en haut de tous les écrans authentifiés (6 px, fixe, couleurs `--pg-drapeau-*` de `styles.scss`).
- Ressources Angular : importer `rxResource` de `web/src/app/ui/ressource.ts`, pas d'`@angular/core/rxjs-interop` ; sa `value()` rend `undefined` au lieu de lever une exception quand la ressource est en erreur (une ressource secondaire en échec bloquait tout l'écran).
- Coque (09/12/2026) : barre supérieure dans la zone principale (bascule du menu, recherche des écrans ⌘K, bouton du thème, notifications à venir) ; menu latéral repliable en rail d'icônes, panneau superposé sous 860 px. Mode sombre réservé aux écrans authentifiés : la coque pose `data-theme="sombre"` sur `<html>` et le retire en sortant ; toute couleur passe par un jeton de `styles.scss`, jamais en dur.
- Listes : tableau en grille aux séparateurs très clairs, en-têtes avec icône, lignes de 40 px, puces grises pour les rôles et étiquettes, avatar devant les noms, statut = point coloré + libellé souligné en pointillés, ligne dépliée en jaune pâle (`#FDF6E3`), pagination centrée.
- Action principale en noir (`--pg-action`) dans l'application ; le bleu de la charte `#006E9E` reste pour les liens, la mise en évidence et les écrans publics. Boutons de 32 px dans l'application (cible minimale WCAG 2.2 de 24 px), 44 px sur les écrans publics.
- Graphiques (10/12/2026) : Apache ECharts via le composant `pg-graphique` (`web/src/app/ui/graphique.ts`), modules importés un à un, couleurs des séries dans les jetons `--pg-serie-1` à `-5` (ordre fixe), données toujours reprises en texte ou en tableau.
- Exports (12/12/2026) : tout tableau ou graphique porte un bouton « Exporter » (`pg-exporter`, `web/src/app/ui/exporter.ts`) : xlsx et CSV lus dans le `<table>` affiché (attributs `data-export` et `data-export-ignorer` pour ajuster) ou chargés par une fonction pour les listes paginées (`toutesLesPages`), PNG et SVG pour les graphiques (`Graphique.image`). Rien n'est envoyé à un service externe.
- Icônes : composant `pg-icone` (`web/src/app/ui/icone.ts`), tracés SVG embarqués, aucune dépendance ni service externe. Avatars : composant `pg-avatar` (`web/src/app/ui/avatar.ts`), silhouette par défaut fournie par la DEAMB pour qui n'a pas de photo.
- Écrans publics (formulaire d'enregistrement, suivi, connexion, activation) : logo officiel centré et bandeau tricolore (cyan `#00AEEF`, jaune `#FFF200`, rouge `#ED1C24`), fond gris `#EEEFF1`. Les classes du cadre public sont préfixées `cadre__` pour ne pas subir les styles des pages.
- Police Inter servie avec l'application (`@fontsource-variable/inter`). Textes en français, contraste minimal 4,5:1.
- Jetons CSS dans `web/src/styles.scss` ; cadre commun dans `web/src/app/coque/`.

## État au 08/12/2026

- Fait : socle du dépôt, Docker Compose, CI GitHub Actions, schémas, 6 référentiels avec leurs valeurs, écran Angular des référentiels + tests Vitest.
- API exécutée et testée (PHP 8.3 visé ; `composer.lock` résolu avec `config.platform.php = 8.3.0`).
- Module « Utilisateurs et accès », partie API faite : 29 structures, fiche agent simplifiée (482 agents fictifs hors production), comptes, connexion Sanctum, activation 24 h, verrouillage, 8 rôles et 16 permissions avec périmètre, journal d'audit chaîné. Tests Pest dans `api/tests/Feature/Noyau/`.
- Angular : connexion, activation, garde de route, intercepteur (401 → connexion), déconnexion, menus selon les permissions, écran des comptes (liste, actions motivées, création, attribution et fin des rôles), rôles et permissions (lecture), journal d'audit (filtres, détail avant/après, contrôle d'intégrité) et changement de son mot de passe faits. Styles des listes communs dans `web/src/styles.scss`.
- Module 1 clos. Reportés à plus tard : double authentification (`/auth/mfa`), création et modification des rôles et des structures.
- Module 2, volet public fait (API et Angular) : `/enregistrement` (7 étapes, anti-robot par preuve de travail résolue dans le navigateur, envoi idempotent), `/enregistrement?jeton=…` (complément), `/suivi`. Tests dans `api/tests/Feature/Noyau/DemandePubliqueTest.php`.
- Module 2, traitement interne fait (09/12/2026, contrat 0.4.0) : liste et détail des demandes (`/demandes`), corrections et transitions avec If-Match, complément (lien 20 jours par courriel), acceptation CREATION/FUSION, rejet, séparation des fonctions, doublons, lien signé des documents, antivirus clamd (`noyau:analyser-documents`, toutes les 5 minutes), tâche quotidienne `noyau:echeances-demandes` (clôture 20 jours, purge 3 mois, alerte 10 jours). Tests dans `api/tests/Feature/Noyau/DemandeTraitementTest.php`.
- Module 2 clos côté code (09/12/2026). En test, les photos restent en quarantaine faute de ClamAV (décision du 09/12/2026) ; sur le poste local (`APP_ENV=local`), le pilote « developpement » est pris par défaut et les fichiers sont déclarés sains dès le dépôt (10/12/2026) ; avant la production : héberger un ClamAV et vérifier avec `php artisan noyau:verifier-antivirus`. Sur Laravel Cloud, activer le planificateur (voir README). Décisions « à valider DEAMB » en attente dans le registre.
- Module 3, gestion complète des agents (09/12/2026, contrat 0.5.0) : fiche complète (carrière, formation, position, famille et enfants, éléments perçus, comptes bancaires chiffrés avec empreinte HMAC, transferts, photo), reprise de toute la demande à l'acceptation, API (saisie RH, modification par blocs sous If-Match, statut qui désactive les comptes, affectations, données sensibles, numéro en clair journalisé, export CSV / xlsx sans données sensibles) et écrans Angular `/agents` et `/agents/:uuid` (onglets, sensibles seulement si l'API les renvoie). Services dans `api/app/Modules/Noyau/Agents/`, tests dans `api/tests/Feature/Noyau/AgentGestionTest.php`. Styles des fiches de détail communs sous `pg-coque` dans `web/src/styles.scss`.
- Module 4, reprise des données (09/12/2026) : `php artisan noyau:reprise <dump.sql> [--correspondances=fichier.json] [--rapport=rapport.json] [--executer]` lit le dump MySQL de l'ancienne base (agents, divisions, offices, enfants), à blanc par défaut, idempotente par `id_ancien`. Code dans `api/app/Modules/Noyau/Reprise/`, dump fictif et tests dans `api/tests/Fixtures/reprise/` et `api/tests/Feature/Noyau/RepriseAncienneTest.php`. Le vrai dump reste hors du dépôt et ne va jamais sur l'environnement de test ; à faire : un essai à blanc sur le vrai dump, puis le fichier de correspondances.
- Module 5, PIGRB (10/12/2026) : proposition validée dans `docs/pigrb-proposition.md` (référence fonctionnelle de la DEAMB, cartographie de l'ancienne application, 8 étapes 5a à 5h). Étape 5a, API faite : registre des risques (schéma `pigrb`, contrat `contrats/pigrb.openapi.yaml`, types `web/src/app/api/pigrb.ts` générés par `npx openapi-typescript ../contrats/pigrb.openapi.yaml -o src/app/api/pigrb.ts`), nomenclature, fiches, sources, commentaires, circuit, 5 rôles PIGRB. Code dans `api/app/Modules/Pigrb/`, tests dans `api/tests/Feature/Pigrb/`. Écrans Angular de l'étape 5a faits (10/12/2026) : `/risques` (liste filtrable), `/risques/nouveau` et `/risques/:uuid/modifier` (formulaire, listes en cascade famille → catégorie → sous-catégorie), `/risques/:uuid` (onglets Fiche, Sources, Commentaires, Historique ; boutons du circuit selon les `actions` renvoyées par l'API, motif dans une fenêtre) ; code dans `web/src/app/pigrb/registre/`, types dans `web/src/app/api/types-pigrb.ts`. Les tests chargent `Database\Seeders\SoclePlateformeSeeder` (noyau + PIGRB). Aucune borne méthodologique inventée : valeurs provisoires paramétrables tant que la DEAMB n'a pas validé.
- Étape 5b, évaluation et cartographie (10/12/2026, contrat pigrb 0.4.0) : méthode versionnée (`PROVISOIRE_2026`, valeurs paramétrables à valider par la DEAMB), service unique de calcul (valeur ou NON_CALCULABLE avec la raison, jamais zéro), évaluations brute et résiduelle versionnées avec circuit et comparaison, cartographie. API dans `api/app/Modules/Pigrb/Evaluation/`, tests dans `api/tests/Unit/Pigrb/CalculRisqueTest.php` et `api/tests/Feature/Pigrb/EvaluationRisquesTest.php`. Écrans `/cartographie`, `/risques/:fiche/evaluations/nouvelle`, `/evaluations/:uuid` (et `/modifier`), onglet « Évaluations » de la fiche ; code dans `web/src/app/pigrb/evaluation/` et `web/src/app/pigrb/cartographie/`. Les classes et leurs libellés viennent de l'API (méthode appliquée), jamais écrits en dur ; rampe de criticité `--pg-criticite-1` à `-4`. Formulaire d'évaluation en sept rubriques (11/12/2026), mesures d'atténuation dans `pigrb.evaluation_mesure`. Registre commun à toute la DEAMB (11/12/2026) : une permission PIGRB vaut pour toutes les fiches, quel que soit le périmètre du rôle ; seuls l'auteur et la séparation des fonctions restreignent les actions.
- Étape 5c, mesures d'atténuation (11/12/2026, contrat pigrb 0.7.0) : mesures rattachées au risque (`pigrb.mesure_attenuation`, référence `<fiche>-M01`), points de suivi qui seuls changent statut, avancement et coût exécuté, justificatifs, synthèse (avancement moyen, taux d'exécution, réduction de la perte attendue d'après la dernière évaluation validée), permission `pigrb.mesure.gerer` (SAISIE, ANALYSTE). L'évaluation relie sa photo des mesures par `mesure_uuid`. API dans `api/app/Modules/Pigrb/Mesures/`, tests dans `api/tests/Unit/Pigrb/CalculMesureTest.php` et `api/tests/Feature/Pigrb/MesuresTest.php`.
- Étape 5d, alertes (11/12/2026, contrat pigrb 0.8.0, noyau 0.9.0) : règles paramétrables de six types (`pigrb.regle_alerte`, valeurs provisoires), alertes à clé unique par situation (`pigrb.alerte`, historique), contrôle quotidien `pigrb:controler-alertes` à 06:30 et à la demande, levée automatique, traitement motivé sous If-Match, permissions `pigrb.alerte.traiter` et `pigrb.alerte.parametrer`, notifications internes du noyau (`noyau.notification`). API dans `api/app/Modules/Pigrb/Alertes/`, tests dans `api/tests/Feature/Pigrb/AlertesTest.php`. Écrans `/alertes` (onglets de statut avec compteurs, filtres, contrôle à la demande), `/alertes/:uuid` (actions renvoyées par l'API, commentaire), `/alertes/regles` (réglage en ligne) dans `web/src/app/pigrb/alertes/` ; cloche des notifications dans la barre supérieure (`web/src/app/noyau/notifications/`).
- Étape 5e, données économiques (11/12/2026, contrat pigrb 0.9.0) : catalogue provisoire des variables et sources, jeux de données saisis ou importés (CSV, xlsx, rapport d'erreurs) avec circuit de validation, donnée retenue (d'office ou par arbitrage motivé), indicateurs dérivés annuels non calculables plutôt que faux. Permissions `pigrb.donnee.saisir` et `pigrb.donnee.valider`. API dans `api/app/Modules/Pigrb/Donnees/`, tests dans `api/tests/Feature/Pigrb/DonneesEconomiquesTest.php`. Écrans `/donnees` (données retenues avec arbitrage dans la ligne dépliée, onglet des indicateurs avec graphique et tableau, « n.c. » avec la raison), `/donnees/jeux`, `/donnees/jeux/nouveau`, `/donnees/jeux/:uuid` (valeurs modifiables en brouillon, import avec rapport, circuit) dans `web/src/app/pigrb/donnees/`.
- Étape 5f, simulations et tests de résistance (12/12/2026, contrat pigrb 0.10.0) : modèles de transmission (`pigrb.modele_simulation`, coefficients élasticité, sensibilité, multiplicateur ou direct, avec retard, sans valeur par défaut, sous `pigrb.methode.gerer`), simulations (chocs, hypothèses, risques liés) exécutées en versions figées par un moteur pur (`MoteurSimulation`), référence = hypothèse sinon donnée retenue sinon non calculable, ratios au PIB, circuit de validation, permissions `pigrb.simulation.executer` et `pigrb.simulation.valider`. API dans `api/app/Modules/Pigrb/Simulations/`, tests dans `api/tests/Unit/Pigrb/MoteurSimulationTest.php` et `api/tests/Feature/Pigrb/SimulationsTest.php`. Écrans `/simulations` (liste, filtres), `/simulations/nouvelle` et `/simulations/:uuid/modifier` (chocs, hypothèses, risques liés), `/simulations/:uuid` (graphique référence / simulée, tableaux par variable et ratios au PIB avec export, version affichée, paramètres figés, circuit), `/simulations/modeles` et `/simulations/modeles/:uuid` (coefficients modifiables par `pigrb.methode.gerer`) dans `web/src/app/pigrb/simulations/`. Après une mise à jour qui ajoute des permissions, rejouer `php artisan db:seed --class='App\Modules\Pigrb\Database\Seeders\PigrbSeeder'` (idempotent).
- Étape 5g, passifs éventuels (12/12/2026, contrat pigrb 0.11.0) : garanties, PPP, contentieux et engagements conditionnels (`pigrb.passif_eventuel`, référence PE-AAAA-NNNN, montants en Mds CDF), encours, exposition attendue (encours × probabilité d'appel, non calculable sans probabilité), part du PIB retenu, statuts ACTIF, APPELE, ETEINT sans circuit, appels cumulés, extinction et réactivation commentées, synthèse par nature, permission `pigrb.passif.gerer` (ANALYSTE). API dans `api/app/Modules/Pigrb/Passifs/`, tests dans `api/tests/Unit/Pigrb/CalculPassifTest.php` et `api/tests/Feature/Pigrb/PassifsTest.php`. Écrans `/passifs` (synthèse en cartes, répartition par nature, liste filtrable, « n.c. » plutôt que zéro, exports), `/passifs/nouveau` et `/passifs/:uuid/modifier` (montant appelé saisi à la création seulement), `/passifs/:uuid` (exposition, part du PIB ou sa raison, appel, extinction et réactivation commentés, historique) dans `web/src/app/pigrb/passifs/`.
- Étape 5h, tableau de bord et DRB (12/12/2026, contrat pigrb 0.12.0) : `GET /tableau-de-bord` (indicateurs généraux, financiers, de mesures et de circuit), critères de sélection paramétrables (`pigrb.critere_drb`, provisoires, sous `pigrb.methode.gerer`), DRB par exercice (`pigrb.drb`, DRB-AAAA-NN) : risques proposés par les critères, ajouts ou exclusions motivés, production d'un document figé, validation par une autre personne, diffusion par action humaine seulement. Permissions `pigrb.drb.preparer` (ANALYSTE) et `pigrb.drb.valider` (SUPERVISEUR). API dans `api/app/Modules/Pigrb/Drb/` et `api/app/Modules/Pigrb/TableauDeBord/`, tests dans `api/tests/Feature/Pigrb/DrbTest.php`. Écrans `/pilotage` (tableau de bord : chiffres clés, « À traiter » relié aux écrans de décision, criticité brute et résiduelle avec tableau, premiers risques, mesures, pertes par période), `/drb` (liste par statut et exercice), `/drb/criteres` (réglage en ligne), `/drb/nouvelle` et `/drb/:uuid/modifier`, `/drb/:uuid` (sélection avec ajouts ou exclusions motivés, document figé, circuit, diffusion par mention), `/drb/:uuid/document` (version imprimable, `window.print`, règles `@media print` de `styles.scss`) dans `web/src/app/pigrb/drb/` et `web/src/app/pigrb/pilotage/`.
- Notifications de tâches et utilisateurs connectés (12/12/2026, contrat noyau 0.10.0) : service `Taches` (`api/app/Modules/Noyau/Notifications/Taches.php`) appelé par chaque circuit (fiches, évaluations, jeux, simulations, DRB, demandes publiques) ; cloche seulement, destinataires choisis par la permission de l'étape suivante, auteur prévenu des corrections et décisions, jamais l'acteur ni les comptes écartés par la séparation des fonctions. `derniere_activite_le` notée par `compte.actif` (une fois par minute, sans changer la version), « en ligne » si activité dans les 5 dernières minutes ; bouton « Connectés maintenant » de l'écran `/comptes`. Tests dans `api/tests/Feature/Noyau/NotificationsTachesTest.php`. Envoi du lien d'activation par WhatsApp reporté ; à la place, le lien est remis en code QR (12/12/2026, contrat noyau 0.11.0) : fenêtre `pg-lien-qr` (`web/src/app/noyau/comptes/lien-qr.ts`) après la création d'un compte ou un nouveau lien, image dessinée par l'API (`api/app/Modules/Noyau/Acces/CodeQr.php`), montrée une fois, remise journalisée ; un agent sans courriel peut avoir un compte. Avatar du menu = sa photo (`GET /auth/moi/photo`, `photo_url` de la session) si saine.
- Agent de saisie limité au registre (12/12/2026, contrat pigrb 0.13.0) : permission `pigrb.analyse.consulter` (LECTEUR, ANALYSTE, SUPERVISEUR, ADMIN) exigée par la cartographie, les alertes, les données économiques, les simulations, les passifs, la DRB et le tableau de bord, côté API, routes Angular et menus ; PIGRB_SAISIE perd `pigrb.donnee.saisir` et `pigrb.passif.gerer`. Structures, Référentiels et le tableau de bord général réservés aux rôles du noyau (`exigeModule('noyau.')`, `accueilGuard` qui renvoie les autres vers `/pilotage` ou `/risques`). La fiche de risque affiche l'auteur de la saisie.
- Messagerie interne (12/12/2026, contrat messagerie 0.1.0) : module `api/app/Modules/Messagerie/` (schéma `messagerie`, ajouté au `search_path` de `config/database.php`), conversations entre comptes actifs, messages en ajout seul, pièces jointes passées à l'antivirus, lecture et archivage par participant, réservée aux participants (administration comprise), contenu hors du journal d'audit. Écran `/messagerie` et `/messagerie/:uuid` (deux volets, fenêtre « Nouveau message ») dans `web/src/app/messagerie/`, pastille des non-lues dans le menu. Types : `npx openapi-typescript ../contrats/messagerie.openapi.yaml -o src/app/api/messagerie.ts`, alias dans `web/src/app/api/types-messagerie.ts`. Tests dans `api/tests/Feature/Messagerie/`.
- Jeu de démonstration (11/12/2026) : `php artisan pigrb:demonstration` charge 20 risques fictifs avec évaluations, mesures, alertes et trois jeux de données économiques, un modèle de transmission, deux simulations, cinq passifs éventuels et une DRB validée (hors production, une seule fois ; les parties apparues depuis sont ajoutées à un jeu déjà chargé). Code dans `api/app/Modules/Pigrb/Demonstration/`.
- Premier compte : `php artisan migrate --seed`, puis `php artisan noyau:compte-initial <matricule>`, qui affiche le lien d'activation. Premiers rôles PIGRB (l'Administrateur général n'en a pas d'office) : `php artisan pigrb:role <matricule> <ROLE> [--structure=DEAMB]`.
- Sécurité : l'ancienne application avait exposé une clé Google et des identifiants de base ; leur révocation est confirmée. Ne rien reprendre de l'ancien code ni de sa configuration.
