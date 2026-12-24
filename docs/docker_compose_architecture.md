# Architecture Docker Compose

`docker-compose.yaml` décrit le workload portable de `service_community`. Il ne contient que les
processus et données nécessaires au service ; le poste de développement est décrit séparément dans
`docker-compose.override.yaml`, chargé automatiquement par Docker Compose en local.

## Topologie

```text
gateway Kong
    |
service-community (edge)
    |
nginx ──> app (PHP-FPM)
            |
            +── database (PostgreSQL)
            +── redis
            +── s3 (émulateur, dev seulement)

worker ─────┘
```

`nginx` est le seul service rejoint au réseau externe `en_develop_v3_php_edge`, dans l'override local. Il
porte l'alias `service-community`, que Kong vise pour `/api/community`, `/uploads/images/community` et `/uploads/audio/community`. Les
services de données restent sur le réseau Compose `default` : ni la passerelle ni les autres services
ne peuvent les joindre.

`community-nginx` est un alias privé sur `default`, réservé à un éventuel proxy interne. Il ne doit
pas être confondu avec l'alias public `service-community` du réseau `edge`.

Le `worker`, et lui seul, rejoint aussi le réseau externe `en_develop_v3_php_bus`, dans l'override : c'est
par lui qu'il joint la brique `aws_local` et consomme la file SQS `community-user-events`
([`integration_events.md`](integration_events.md)). Il liste `default` à côté, faute de quoi il
perdrait Postgres et Redis. En production, il n'y a pas de réseau Docker à rejoindre : le bus est
AWS, joint par l'egress normal.

## Services

| Service | Rôle | Démarrage |
|---|---|---|
| `database` | PostgreSQL du bounded context Community, tous modules confondus | singleton avec volume `database_data` |
| `redis` | cache de queries et verrous, dédiés à ce service | singleton avec volume `redis_data` |
| `rabbitmq` | broker du transport Messenger `async`, vhost `en_develop_v3_community` | singleton avec volume `rabbitmq_data` |
| `app` | PHP-FPM, trafic HTTP | attend les trois dépendances saines |
| `worker` | consommateurs de l'outbox `domain_events`, de la file SQS `user_events` et du transport `async` | même image que `app`, attend les mêmes dépendances |
| `nginx` | proxy FastCGI vers les replicas `app` | attend `app` |
| `s3` | **override seulement** : émulateur S3 (Adobe S3Mock) du bucket des images | singleton, volume `s3_data` ; en production, un bucket S3 ([`image_storage.md`](image_storage.md)) |

Les healthchecks de PostgreSQL, Redis et RabbitMQ forment une vraie barrière pour `app` et `worker`.

RabbitMQ porte le transport `async`, où **rien n'est routé** aujourd'hui : chaque service de la
pile a le sien, sur son propre broker, prêt pour un traitement lourd (décision du 2026-12-22). Les
e-mails n'y passeront pas : ils iront au futur service Notification, par le bus SNS/SQS.

## Une image, deux rôles

`app` et `worker` réemploient la même ancre de build et la même image
`en_develop_v3_php_service_community_app:latest`. La variable `SUPERVISOR_ROLE` sélectionne les processus :

- `web` démarre PHP-FPM ;
- `worker` démarre deux consommateurs `domain_events`, un consommateur `user_events` — un seul,
  la file standard pouvant livrer le même message à deux processus avant son acquittement — et un
  consommateur `async`.

### Pas de cron dans le worker

Le worker est **répliqué** : une tâche planifiée qui y vivrait s'exécuterait une fois par réplique.
Une tâche récurrente, le jour où il y en aura une, tourne **en une seule instance** : un CronJob
Kubernetes, ou à défaut un conteneur dédié non répliqué. Jamais dans `worker`.

### Arrêter le worker sans couper un message

Trois réglages se tiennent, et un seul qui manque suffit à tuer le worker en plein message :

- **`pcntl`** dans l'image : sans lui, `messenger:consume` ne voit pas SIGTERM et PHP meurt dès le
  signal. Avec lui, la commande finit le message en cours, puis sort ;
- **`stopwaitsecs=50`** côté Supervisor, qui transmet SIGTERM et attend ;
- **`stop_grace_period: 60s`** sur `worker`, dans `docker-compose.yaml` : Docker tue à 10 s par
  défaut, quoi que promette Supervisor.

Un arrêt brutal reste possible (`docker kill`, mémoire épuisée, machine perdue). Le message réservé
revient alors au bout du `redeliver_timeout` de l'outbox, **300 s**.

Cette séparation permet de mettre le web et les consommateurs à l’échelle indépendamment, tout en
garantissant qu’ils exécutent le même artefact.

## Base et override

Le fichier de base ne publie aucun port, ne monte pas le code de l'hôte et utilise la cible Docker
`prod`. L'override local ajoute les ports publiés, les bind mounts, la cible `dev` et le réseau
`edge`. Seul nginx est publié sur toutes les interfaces ; Postgres et Redis ne le sont que sur
`127.0.0.1`, sans quoi les conteneurs des autres services les joindraient par la passerelle du bridge
Docker. Une image de production peut donc être déployée avec le seul fichier de base, sans emporter
PCOV ou une dépendance au système de fichiers du développeur.

## Ports (hôte)

| Port | Service |
|---|---|
| 20920 | nginx (toutes interfaces) |
| 20922 | PostgreSQL (`127.0.0.1`) |
| 20923 | Redis (`127.0.0.1`) |
| 20924 | émulateur S3 (`127.0.0.1`, dev seulement) |
| 20925 | RabbitMQ, AMQP (`127.0.0.1`) |
| 20926 | RabbitMQ, interface d'administration (`127.0.0.1`) |

Plage réservée à ce service : 20920–20929 (identity 20900–20909, shop 20910–20919).
