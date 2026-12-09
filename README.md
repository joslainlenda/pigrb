# PIGRB — Plateforme intégrée du Ministère du Budget

Plateforme de la DEAMB (Direction des Enquêtes et Analyses Macro-Budgétaires). Premier lot : le **noyau commun** (structures, référentiels, agents, demandes d'enregistrement, comptes, rôles, audit). Le module PIGRB (gestion des risques budgétaires) suit au lot 2.

## Contenu du dépôt

| Dossier | Contenu |
| --- | --- |
| `api/` | API Laravel 12 (PHP 8.3). Un dossier par module sous `app/Modules/`. |
| `web/` | Application Angular 22. |
| `contrats/` | Contrats OpenAPI, référence commune entre l'API et le front. |
| `infra/` | Docker Compose du poste de développement. |
| `reprise/` | Scripts de reprise des données de l'ancienne application (itération 7). |
| `docs/` | Registre des décisions. |

## Démarrer en local

Prérequis : Docker, Node 22, PHP 8.3 et Composer (pour travailler hors conteneur).

```bash
cp api/.env.example api/.env
docker compose -f infra/docker-compose.yml up -d
docker compose -f infra/docker-compose.yml exec api php artisan key:generate
```

- Front : http://localhost:4200 (les appels `/api` sont relayés vers l'API)
- API : http://localhost:8000/api/v1/noyau/referentiels/grade
- Courriels de test : http://localhost:8025
- Stockage MinIO : http://localhost:9001

Les données chargées sont **uniquement fictives**. Aucune donnée réelle d'agent ne doit être utilisée sur un poste de développement ni sur l'environnement de test.

## Commandes utiles

```bash
# API
cd api && composer install
vendor/bin/pest            # tests
vendor/bin/pint            # mise en forme
vendor/bin/phpstan analyse # analyse statique

# Front
cd web && npm ci
npm start                  # serveur de développement
npm test -- --watch=false  # tests
npm run contrat:types      # régénère les types depuis contrats/noyau.openapi.yaml
```

## Règles du projet

- Le contrat OpenAPI fait foi : une modification de l'API commence par le contrat, puis les types du front sont régénérés.
- Toute modification du modèle ou du contrat est inscrite au registre des décisions (`docs/decisions.md`).
- Aucun secret dans Git : l'intégration continue recherche les secrets à chaque modification.
- Une modification n'est fusionnée que si l'intégration continue passe.

## Hébergement de test

- Front : Vercel (`web/vercel.json`, remplacer `API_LARAVEL_CLOUD` par l'adresse de l'API).
- API : Laravel Cloud, avec PostgreSQL, Redis et un stockage compatible S3.

### Mise en service du module 2 (demandes d'enregistrement)

Variables d'environnement de l'API (aucune valeur secrète dans Git) :

| Variable | Rôle |
| --- | --- |
| `FRONTEND_URL` | Adresse du front (Vercel) : base des liens d'activation et de complément envoyés par courriel |
| `NOYAU_DISQUE_DOCUMENTS` | `s3` : photos et pièces sur le stockage compatible S3 |
| `NOYAU_ANTIVIRUS` | `clamd` (seule valeur admise hors du poste local) |
| `NOYAU_CLAMD_HOTE`, `NOYAU_CLAMD_PORT` | Adresse du démon ClamAV |
| `MAIL_*` | Envoi des courriels (liens, compléments, alertes) |

Étapes :

1. Activer le **planificateur** (scheduler) de l'application sur Laravel Cloud. Il exécute `routes/console.php` :
   `noyau:analyser-documents` toutes les 5 minutes, `noyau:echeances-demandes` chaque jour à 6 h (Kinshasa).
2. Vérifier l'antivirus depuis la console Laravel Cloud : `php artisan noyau:verifier-antivirus`
   (doit répondre « fichier sain accepté, EICAR détecté »).
3. Tant que l'antivirus n'est pas joignable, les photos restent en quarantaine : elles ne sont jamais servies.

Poste local : `docker compose -f infra/docker-compose.yml up clamav` fournit clamd sur `127.0.0.1:3310`
(premier démarrage long : téléchargement des signatures). Sans Docker, `NOYAU_ANTIVIRUS=developpement`
dans `api/.env` déclare les fichiers sains sans analyse ; ce pilote est refusé hors des environnements local et testing.
