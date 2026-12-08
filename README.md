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
