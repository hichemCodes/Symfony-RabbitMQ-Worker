# Event Processing Service

Ce projet est une API Symfony 7.4 qui reçoit des événements métier, les persiste dans PostgreSQL puis délègue leur traitement asynchrone à un worker Symfony Messenger via RabbitMQ. Il illustre une base professionnelle et volontairement compacte : statuts consultables par API, résultat enregistré, traitement idempotent, retry avec backoff, Dead Letter Queue (DLQ), logs JSON, tests et intégration continue.

## Architecture

```text
                         RabbitMQ
Client                    events.async                 Worker Messenger
  | POST /events              |                              |
  |-------------------------->|  message ProcessEvent       |
  |       API Symfony         |----------------------------->|
  |          |                |                              | traitement
  |          v                |                              v
  |      PostgreSQL <---------+------------------------- PostgreSQL
  |   Event: PENDING       retry: 1s, 2s, 4s          Event: PROCESSED
  |                                                      ou erreur
  |                            |
  |                            v (apres 3 retries)
  |                       events.dlq
  |                            |
  |                      Event: FAILED
  |
  | GET /events/{event_id} -> statut, dates, erreur, resultat
```

## Stack Technique

- PHP 8.3 dans Docker, compatible avec l'exigence PHP 8.2+
- Symfony 7.4 LTS, Messenger avec transport AMQP
- Doctrine ORM et Doctrine Migrations
- PostgreSQL 16
- RabbitMQ 3.13 avec interface de gestion
- Nginx pour exposer l'API
- PHPUnit et PHP-CS-Fixer
- GitHub Actions

## Démarrage Local

Prérequis : Docker Desktop avec Docker Compose, et `make` si vous souhaitez utiliser les raccourcis du `Makefile`.

```bash
docker compose up -d
make migrate
make consume
```

Au premier lancement, Compose construit automatiquement l'image manquante. Utilisez `make up` pour forcer une reconstruction après une modification de l'image ou des dépendances. Le dernier appel démarre le worker au premier plan : gardez ce terminal ouvert et lancez les requêtes HTTP dans un second terminal.

Sans `make`, les commandes équivalentes sont :

```bash
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console messenger:consume async -vv --time-limit=3600
```

Services disponibles :

| Service | URL / port | Identifiants |
| --- | --- | --- |
| API | `http://localhost:8080` | - |
| RabbitMQ UI | `http://localhost:15672` | `app` / `app` |
| PostgreSQL | `localhost:5432` | `app` / `app`, base `events` |

## API

### Vérifier la santé

```bash
curl http://localhost:8080/health
```

Réponse :

```json
{"status":"ok"}
```

### Publier un événement

```bash
curl -i -X POST http://localhost:8080/events \
  -H "Content-Type: application/json" \
  -d '{"type":"invoice.created","payload":{"invoice_id":42,"amount":1250}}'
```

Réponse `202 Accepted` :

```json
{"event_id":"019...","status":"PENDING"}
```

Sous PowerShell :

```powershell
$event = Invoke-RestMethod -Method Post -Uri http://localhost:8080/events `
  -ContentType 'application/json' `
  -Body '{"type":"invoice.created","payload":{"invoice_id":42,"amount":1250}}'
$event
```

### Consulter le statut

```bash
curl http://localhost:8080/events/<event_id>
```

Après traitement par le worker :

```json
{
  "event_id": "019...",
  "type": "invoice.created",
  "status": "PROCESSED",
  "created_at": "2026-05-26T10:00:00+00:00",
  "processed_at": "2026-05-26T10:00:01+00:00",
  "error": null,
  "result": {
    "payload_checksum": "...",
    "field_count": 2,
    "processed": true
  }
}
```

## Retry Et DLQ

Le transport `async` consomme la file RabbitMQ `events.async`. La configuration Messenger autorise `3` retries après le premier échec, avec un délai exponentiel approximatif de `1 s`, `2 s`, puis `4 s` (un léger jitter évite que plusieurs messages repartent ensemble).

Après épuisement des tentatives :

- Messenger transfère le message vers le transport d'échec `failed`, stocké dans la file `events.dlq`.
- Le subscriber `FailedProcessEventSubscriber` passe l'événement en statut `FAILED`.
- L'erreur finale reste consultable via `GET /events/{event_id}`.

Pour observer ce comportement volontairement :

```bash
curl -X POST http://localhost:8080/events \
  -H "Content-Type: application/json" \
  -d '{"type":"report.generate","payload":{"simulate_failure":true}}'
```

L'interface RabbitMQ permet ensuite de voir le message arrivé dans `events.dlq`.

## Idempotence Et Persistance

Chaque requête `POST /events` crée un UUID v7 côté serveur et une ligne `events` en statut `PENDING`. Lors de la consommation, le handler recharge cette ligne dans une transaction et prend un verrou d'écriture PostgreSQL :

- si elle est déjà `PROCESSED`, le message dupliqué est ignoré ;
- sinon le résultat calculé est persisté avec `processed_at` et le statut `PROCESSED` ;
- en cas d'exception, le texte de l'erreur est enregistré avant de relancer l'exception pour activer le retry Messenger.

Les événements peuvent ainsi être livrés plusieurs fois par le broker sans exécuter deux fois un traitement déjà terminé.

## Logs

Monolog écrit des logs JSON sur la sortie standard des conteneurs avec `event_id` pour corréler le parcours d'un événement :

```bash
make logs
```

Les étapes journalisées incluent `event.created`, `event.dispatched`, `event.consumed`, `event.processed`, `event.processing_failed` et l'envoi final vers la DLQ.

## Tests Et Qualité

```bash
make test
make lint
```

Les tests utilisent SQLite et les transports Messenger en mémoire afin d'être rapides et indépendants de RabbitMQ. Ils couvrent :

- la validation de l'API et la publication du message ;
- la transition `PENDING` vers `PROCESSED` ;
- l'idempotence lors d'une seconde livraison ;
- l'enregistrement d'une erreur puis le passage à `FAILED`.

Le workflow [`.github/workflows/ci.yml`](.github/workflows/ci.yml) exécute sur chaque push et pull request :

1. validation de `composer.json` et installation des dépendances ;
2. vérification PHP-CS-Fixer ;
3. validation du conteneur Symfony ;
4. tests PHPUnit.

## Commandes Utiles

```bash
make up        # construit et démarre les services
make migrate   # applique les migrations PostgreSQL
make consume   # lance le worker asynchrone
make logs      # suit les logs Docker
make test      # exécute PHPUnit
make lint      # vérifie style et conteneur Symfony
make down      # arrête les services
```

## Arborescence Principale

```text
src/Controller/          Endpoints REST et healthcheck
src/Entity/              Entite Doctrine Event
src/Message/             Contrat du message asynchrone
src/MessageHandler/      Consommation et traitement idempotent
src/EventSubscriber/     Statut FAILED apres les retries
migrations/              Schema PostgreSQL versionne
tests/                   Tests fonctionnels et handler
docker/                  Configuration Nginx
```

## Publication Sur GitHub

Après avoir créé un dépôt vide sur GitHub, depuis ce dossier :

```bash
git init -b main
git add .
git commit -m "Create Symfony RabbitMQ event processing service"
git remote add origin https://github.com/VOTRE-COMPTE/event-processing-service.git
git push -u origin main
```

Ne versionnez pas de secrets réels : utilisez `.env.local` pour toute valeur propre à votre machine ou à un déploiement.
