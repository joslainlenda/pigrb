# Registre des décisions

| Date | Décision | Origine |
| --- | --- | --- |
| 07/12/2026 | Un seul périmètre : la DEAMB, ses 7 divisions et 21 bureaux | DEAMB |
| 07/12/2026 | Angular + Laravel + PostgreSQL, API modulaire découpable ; migration future vers Spring Boot module par module | DEAMB |
| 07/12/2026 | Le formulaire public conserve tous ses champs ; rémunération et comptes bancaires en tables séparées | DEAMB |
| 08/12/2026 | Ville et pays = lieu de naissance ; la résidence figure dans l'adresse | DEAMB |
| 08/12/2026 | Grades « Agent » et « Attaché » supprimés ; 10 grades de DIRECTEUR à HUISSIER | DEAMB |
| 08/12/2026 | `agents.status = 0` signifie agent inactif (statut INACTIF) | DEAMB |
| 08/12/2026 | Les 6 rôles actuels sont repris comme rôles du module PIGRB (lot 2) ; le noyau a 8 rôles | DEAMB |
| 08/12/2026 | Délais : alerte à 10 jours, clôture des demandes incomplètes à 20 jours, purge des rejets à 3 mois | DEAMB |
| 08/12/2026 | Lien d'activation valable 24 heures ; verrouillage de 15 minutes après 5 échecs | DEAMB |
| 08/12/2026 | Codes des structures au format DEAMB, DIV-…, BUR-…-… | DEAMB |
| 08/12/2026 | La fonction se confond avec le grade ; plus de référentiel des fonctions (28 tables) | DEAMB |
| 08/12/2026 | Éléments de rémunération : salaire de base, Prime de Direction, Prime de rétro spécifique, Prime d'analyses macro-budgétaires ; FRAP conservé | DEAMB |
| 08/12/2026 | Style des écrans validé ; hébergement de test sur Laravel Cloud ; dépôt sur GitHub | DEAMB |
| 08/12/2026 | La police Inter est servie avec l'application (aucun appel à Google Fonts) | Équipe projet |
| 08/12/2026 | Contrat : `ValeurReferentiel.attributs` accepte les colonnes propres de chaque référentiel | Équipe projet |
| 08/12/2026 | Répartition des 16 permissions entre les 8 rôles du noyau (`Acces/Catalogue.php`) : proposition à valider | Équipe projet, à valider DEAMB |
| 08/12/2026 | Anti-escalade : un rôle donnant une permission d'administration (rôles, comptes, paramètres, structures, référentiels, audit) ne peut être attribué que par quelqu'un qui la détient | Équipe projet, à valider DEAMB |
| 08/12/2026 | Un agent n'a qu'un compte non révoqué ; `motif_exception` est réservé (second compte refusé, 409) | Équipe projet, à valider DEAMB |
| 08/12/2026 | Attributions : pas de date de début passée ; la date de fin est incluse (fin immédiate = veille) ; la révocation d'un compte clôt ses attributions | Équipe projet |
| 08/12/2026 | Mot de passe : 12 caractères au moins, avec au moins une lettre et un chiffre | Équipe projet, à valider DEAMB |
| 08/12/2026 | Identifiant d'un agent sans matricule : `NU-` suivi de son numéro interne sur 6 chiffres | Équipe projet |
| 08/12/2026 | Premier administrateur créé par `php artisan noyau:compte-initial {matricule}`, refusé dès qu'un administrateur général existe | Équipe projet |
| 08/12/2026 | Contrat 0.2.0 : codes d'erreur précisés (400, 404, 422, 429), réponses Compte et Attribution, `Agent.administratif` et `Agent.compte_utilisateur` détaillés | Équipe projet |
| 08/12/2026 | Module 1 « Utilisateurs et accès » clos (API et écrans : comptes, rôles en lecture, journal d'audit, changement de mot de passe). Reportés : double authentification (`/auth/mfa`), création et modification des rôles (`POST`/`PATCH /roles`) et des structures (`POST`/`PATCH /structures`) ; ces opérations restent au contrat | Équipe projet |
| 08/12/2026 | Changer son mot de passe garde la session en cours et ferme les autres sessions du compte | Équipe projet |
| 08/12/2026 | Formulaire public : anti-robot auto-hébergé par preuve de travail (défi signé, 30 minutes, usage unique) et champ piège ; aucun service tiers. Contrat 0.3.0 : champ `defi` renvoyé avec `solution_defi`, réponse 400 sans `Idempotency-Key` | Équipe projet |
| 08/12/2026 | `type_element_remuneration.exige_compte` ajouté (attendu par le contrat) : vrai pour le salaire de base et les trois primes, faux pour le FRAP ; un élément perçu qui l'exige impose au moins un compte bancaire | Équipe projet, à valider DEAMB |
| 08/12/2026 | Demande publique : numéros de compte chiffrés (clé de l'application) dans `donnees`, seuls les 4 derniers chiffres en clair ; photo rangée sur le disque des documents, `EN_ATTENTE` d'analyse antivirus ; agent de 16 ans au moins | Équipe projet |
| 08/12/2026 | Suivi public : statut et motif seulement, même réponse 404 si le numéro est inconnu ou la date de naissance fausse ; 10 essais par minute et par adresse IP | Équipe projet |
| 08/12/2026 | Écrans authentifiés refaits sur la référence « liste dense » fournie par la DEAMB (menu latéral avec icônes, barre d'outils et menu de filtres, tableau en grille, action principale en noir) ; écrans publics inchangés (bleu de la charte, bandeau tricolore) | DEAMB |
| 08/12/2026 | Cibles tactiles : 32 px dans l'application (WCAG 2.2 AA, 24 px minimum), 44 px conservés sur les écrans publics | Équipe projet, à valider DEAMB |
| 08/12/2026 | Icônes dessinées pour le projet et embarquées (`pg-icone`), sans bibliothèque ni service externe | Équipe projet |
| 09/12/2026 | Coque : barre supérieure (bascule du menu, recherche des écrans ⌘K, thème), menu latéral repliable en rail d'icônes (panneau superposé sur petit écran) ; préférences gardées dans le navigateur | DEAMB |
| 09/12/2026 | Mode sombre pour les écrans authentifiés seulement (jetons redéfinis sous `data-theme="sombre"`), choix initial selon le système ; écrans publics toujours clairs | DEAMB |
| 09/12/2026 | Silhouette fournie par la DEAMB (`web/public/images/avatar-defaut.png`) pour les utilisateurs sans photo, à la place des initiales | DEAMB |
| 09/12/2026 | Formulaire public : photo prise directement avec la caméra (fenêtre modale, recadrage portrait 4:5, JPEG ≤ 960 px de haut, rien n'est envoyé avant la soumission) ; appareil photo du téléphone si la caméra du navigateur est indisponible | DEAMB |
| 09/12/2026 | Traitement des demandes (contrat 0.4.0) : périmètre = bureau de la demande ; ETag/If-Match sur les corrections et transitions (428 sans en-tête, 412 si version dépassée) ; historique des corrections avec valeurs avant/après | Équipe projet |
| 09/12/2026 | Séparation des fonctions : ne décide (accepter, rejeter) ni qui a pris en charge, corrigé ou demandé un complément sur la demande, ni le demandeur lui-même (même matricule ou même courriel) | Équipe projet, à valider DEAMB |
| 09/12/2026 | Acceptation CREATION : fiche agent (identité, matricule, grade, affectation au bureau) sans compte utilisateur ; FUSION : complète une fiche existante sans écraser ses valeurs, refusée si les matricules diffèrent. Formation, famille, rémunération et comptes restent dans la demande jusqu'au module Agents | Équipe projet, à valider DEAMB |
| 09/12/2026 | Doublons : matricule (0,5), nom proche sans accents ni ordre des mots (0,25), date de naissance (0,15), téléphone (0,15), courriel (0,1) ; signalé à partir de 0,3 | Équipe projet |
| 09/12/2026 | Documents servis par lien signé de 5 minutes, seulement s'ils sont déclarés SAIN ; antivirus ClamAV (clamd, analyse toutes les 5 minutes), fichier infecté effacé ; pilote « developpement » réservé au poste local. Hébergement d'un clamd pour l'environnement de test à prévoir | Équipe projet |
| 09/12/2026 | Tâche quotidienne (6 h, Kinshasa) : clôture des demandes à compléter après expiration du lien (rejet avec motif automatique), purge des demandes rejetées depuis 3 mois (demande, historique, pièces et fichiers ; le journal d'audit garde le numéro de suivi), récapitulatif aux gestionnaires des demandes en attente depuis plus de 10 jours | Équipe projet |
| 09/12/2026 | Environnement de test sans ClamAV : les photos y restent en quarantaine (reçues et stockées, jamais servies) ; un ClamAV sera hébergé avant la production. Client clamd vérifié sur le poste local avec le vrai ClamAV (fichier sain accepté, EICAR détecté, photo servie à l'identique par lien signé) ; contrôle de déploiement `noyau:verifier-antivirus` | Développeur |
| 09/12/2026 | Fiche agent complète (module 3) : colonnes de carrière, formation, famille et position sur `noyau.agent` ; tables `agent_transfert`, `agent_enfant`, `agent_element_remuneration` (perçu ou non, par période, jamais de montant ; seuls les éléments perçus sont enregistrés), `agent_compte_bancaire` (numéro chiffré, 4 derniers chiffres lisibles, empreinte HMAC pour repérer un numéro rattaché à un autre agent, un seul compte principal ouvert) | Équipe projet |
| 09/12/2026 | L'acceptation d'une demande reporte désormais toute la saisie dans la fiche (formation, famille et enfants, position, éléments perçus, comptes, arrêté de transfert, photo). En FUSION rien n'est écrasé ; un compte déjà rattaché à un autre agent bloque l'acceptation (409). Remplace la ligne « restent dans la demande jusqu'au module Agents » | Équipe projet, à valider DEAMB |
| 09/12/2026 | Agents fictifs enrichis (formation, famille, enfants, éléments perçus, compte FBN au numéro inventé préfixé 9999) ; toujours aucune donnée réelle | Développeur |
| 09/12/2026 | API des agents (contrat 0.5.0) : saisie RH (mêmes règles que le formulaire public ; téléphone et courriel facultatifs), modification par blocs entiers sous If-Match, bureau changé seulement par une nouvelle affectation datée (la précédente close la veille), statut hors ACTIF qui désactive les comptes, photo en quarantaine (PUT ou POST multipart), arrêtés de transfert | Équipe projet |
| 09/12/2026 | Données sensibles : famille (ETag = version de la fiche), rémunération historisée (ligne close la veille de la date d'effet ; même jour = correction), comptes bancaires (premier compte principal d'office, un nouveau principal retire le statut à l'ancien, clôture datée, affichage du numéro en clair journalisé ; le journal ne garde que les 4 derniers chiffres) | Équipe projet, à valider DEAMB |
| 09/12/2026 | Export des agents (CSV pour Excel en français ou .xlsx produit sans dépendance) : matricule, nom, postnom, prénom, sexe, grade, structure, date d'affectation, statut ; ni coordonnées ni données sensibles ; chaque export journalisé avec ses filtres | Équipe projet, à valider DEAMB |
