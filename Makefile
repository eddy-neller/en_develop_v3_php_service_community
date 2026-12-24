.DEFAULT_GOAL := help

## Affiche cette aide
.PHONY: help
help:
	@printf "\n \e[1;30m############################################################\e[0m\n\n"
	@printf "\e[1;30m To change the following variables please edit makefile.conf \e[0m\n";
	@printf "\n \e[1;30m############################################################\e[0m\n\n"
	@printf "\n"
	@printf "\e[3m	Usage limited to : E.N Develop v3 Service Community PHP \e[0m\n\n";
	@printf "\n"
	@printf "\e[33m	Usage:\e[0m";
	@printf "   make [option]\n"

	@awk '{ \
			if ($$0 ~ /^.PHONY:/) { \
				helpCommand = substr($$0, index($$0, ":") + 2); \
				if (helpMessage) { \
					printf "\033[32m%-30s\033[0m %s\n", \
						helpCommand, helpMessage; \
					helpMessage = ""; \
				} \
			} else if ($$0 ~ /^##/) { \
				if (helpMessage) { \
					helpMessage = helpMessage"\n                               "substr($$0, 3); \
				} else { \
					helpMessage = substr($$0, 3); \
				} \
			} else { \
				if (helpMessage) { \
					print "\n"helpMessage"\n" \
				} \
				helpMessage = ""; \
			} \
		}' \
		$(MAKEFILE_LIST)
	@printf "\n\n"

#!make
include makefile.conf
export COMPOSE_BAKE = true

# Les replicas HTTP sont desservis par nginx. Surcharge ponctuelle possible :
# `make up APP_REPLICAS=4`.
APP_REPLICAS ?= 2

# Image des jobs GitLab : etape `ci` de docker/app/Dockerfile.
CI_IMAGE ?= registry.gitlab.com/en-develop-v3/back-php/serv-community:ci

## Install Project
.PHONY: install
install:
	@echo "$(YELLOW)** Starting installation... **$(RESET)"
	@echo "$(YELLOW)** Update Git Repository **$(RESET)"
	@git f && git plr
	@echo "$(YELLOW)** Destroy Docker Containers **$(RESET)"
	@make down-hard
	@echo "$(YELLOW)** Update Docker Images **$(RESET)"
	@docker pull php:8.4-fpm && docker pull nginx:1-alpine && docker pull postgres:18-alpine && docker pull redis:8-alpine && docker pull rabbitmq:4-management-alpine
	@echo "$(YELLOW)** Build & Load Docker Containers **$(RESET)"
	make binc && make up
	@echo "$(YELLOW)** Load composer install & dump-autoload **$(RESET)"
	@make ci && make cda
	@echo "$(YELLOW)** Cle publique de l'emetteur **$(RESET)"
	@make jwt-public-key
	@echo "$(YELLOW)** Manage DEV database **$(RESET)"
	@$(APP) sh -c "bin/console doctrine:database:create --if-not-exists && \
		bin/console doctrine:migrations:migrate --no-interaction"
	@make fixtures
	@echo "$(YELLOW)** Manage TEST database **$(RESET)"
	@$(APP) sh -c "bin/console doctrine:database:create -e test --if-not-exists && \
		bin/console doctrine:migrations:migrate -e test --no-interaction"
	@echo "$(YELLOW)** Load composer outdated & symfony:recipes **$(RESET)"
	@make co && make cr
	@echo "$(GREEN)** Installation completed!!! **$(RESET)"

# Ce service VALIDE les tokens, il n'en emet pas : il ne detient que la cle publique de
# service_identity. Ne jamais copier `private.pem` ni `JWT_PASSPHRASE` ici (back_php/AGENTS.md).
#
# Ecart connu, partage avec service_shop : la cle est recopiee, donc un changement de cle chez
# l'emetteur impose de relancer cette cible (back_php/ARCHITECTURE.md, « Vers JWKS »).

## Copie la cle PUBLIQUE de l'emetteur depuis service_identity (jamais la cle privee)
.PHONY: jwt-public-key
jwt-public-key:
	@if [ -f ../service_identity/config/jwt/public.pem ]; then \
		cp ../service_identity/config/jwt/public.pem config/jwt/public.pem && \
		printf "$(GREEN)** Cle publique de l'emetteur copiee **$(RESET)\n"; \
	else \
		printf "$(RED)** ../service_identity/config/jwt/public.pem absente : lancer d'abord make -C ../service_identity jwt-keys **$(RESET)\n"; \
	fi

# La paire de test est versionnee : cette cible ne sert qu'a la renouveler volontairement.

## (Re)genere la paire de cles DEDIEE AUX TESTS (jamais celle de production)
.PHONY: jwt-test-keys
jwt-test-keys:
	@echo "$(YELLOW)** Generation de la paire JWT de test **$(RESET)"
	@# Dossier cree cote hote : cree par le conteneur (root), il deviendrait inaccessible a
	@# `jwt-public-key`, qui copie depuis l'hote.
	@mkdir -p config/jwt/test
	@$(APP) sh -c "\
		openssl genpkey -algorithm RSA -out config/jwt/test/private.pem -pkeyopt rsa_keygen_bits:2048 2>/dev/null && \
		openssl pkey -in config/jwt/test/private.pem -out config/jwt/test/public.pem -pubout 2>/dev/null && \
		chmod 644 config/jwt/test/private.pem config/jwt/test/public.pem && \
		chown $(shell id -u):$(shell id -g) config/jwt/test/private.pem config/jwt/test/public.pem"
	@echo "$(GREEN)** Paire de test generee **$(RESET)"

## Re-install databases (dev + test) without rebuilding the containers
.PHONY: reinstall
reinstall:
	@echo "$(YELLOW)** Starting re-installation... **$(RESET)"
	@echo "$(YELLOW)** Manage DEV database **$(RESET)"
	@$(APP) sh -c "bin/console doctrine:database:drop --force --if-exists && \
		bin/console doctrine:database:create --if-not-exists && \
		bin/console doctrine:migrations:migrate --no-interaction"
	@make fixtures
	@echo "$(YELLOW)** Manage TEST database **$(RESET)"
	@$(APP) sh -c "bin/console doctrine:database:drop -e test --force --if-exists && \
		bin/console doctrine:database:create -e test --if-not-exists && \
		bin/console doctrine:migrations:migrate -e test --no-interaction"
	@echo "$(GREEN)** Re-installation completed!!! **$(RESET)"

## Charge les donnees de developpement (livre d'or). Purge la base dev au passage, d'ou le
## groupe `dev`, jamais joue ailleurs : les tests posent leur propre jeu (src/Infrastructure/AGENTS.md).
## Les fixtures ecrivent sans passer par le bus : aucun evenement ne purge le cache des queries,
## qu'il faut donc vider, sinon l'API sert encore l'etat d'avant.
.PHONY: fixtures
# `member` et `processed_event` ne sont pas purgées : elles reflètent les faits reçus d'identity, et
# les vider ferait perdre leur membre aux comptes existants, que le bus ne republiera pas.
# `MemberFixtures` retire seulement de `member` les pierres tombales et les anciens membres de démonstration.
fixtures: ## Charge les fixtures de dev (purge la base dev, sauf les membres actifs et l'inbox, et le cache des queries)
	@$(APP) sh -c "bin/console doctrine:fixtures:load --no-interaction --group=dev --purge-exclusions=member --purge-exclusions=processed_event && \
		bin/console cache:pool:clear cache.tag"
	@echo "$(GREEN)** Fixtures de developpement chargees **$(RESET)"

## Execute bin/console dans le container app (Ex: make console c="debug:router")
.PHONY: console
console:
	@$(APP) sh -c "bin/console ${c}"

##--------------------------------- Docker -----------------------------------

## Execute docker compose
.PHONY: dc
dc:
	@$(DOCKER)

## Crée les réseaux de la passerelle et du bus s'ils n'existent pas (idempotent)
##   Déclarés `external` dans docker-compose.override.yaml : absents, `docker compose
##   up` échoue. Les créer ici plutôt que de dépendre de la passerelle ou de la brique
##   `aws_local` préserve la propriété « le service démarre seul » (cf. AGENTS.md).
.PHONY: network
network:
	@docker network create en_develop_v3_php_edge 2>/dev/null || true
	@docker network create en_develop_v3_php_bus 2>/dev/null || true

## Crée et demarre les containers (plusieurs instances de `app`)
##   Surcharge du nombre d'instances : make up APP_REPLICAS=4
.PHONY: up
up: network
	@$(DOCKER) up -d --remove-orphans --scale app=$(APP_REPLICAS)

## Stop et détruits les containers
.PHONY: down
down:
	@$(DOCKER) down --remove-orphans

## Stop et détruits les containers
.PHONY: down-hard
down-hard:
	@$(DOCKER) down --rmi all -v --remove-orphans

## Stoppe les containers SANS les détruire (Ex: make stop s=app)
.PHONY: stop
stop:
	@$(DOCKER) stop ${s}

## Redémarre les containers stoppés (Ex: make start s=app)
.PHONY: start
start:
	@$(DOCKER) start ${s}

## Redémarre les containers (Ex: make restart s=app)
.PHONY: restart
restart:
	@$(DOCKER) restart ${s}

## Build les containers
.PHONY: bi
bi:
	@$(DOCKER) build

## Build les containers sans cache
.PHONY: binc
binc:
	@$(DOCKER) build --no-cache

## Connection au ssh du container app
.PHONY: bash-app
bash-app:
	@$(DOCKER) exec app bash

## Connection au ssh du container nginx
.PHONY: bash-nginx
bash-nginx:
	@$(DOCKER) exec nginx sh

## Connection au ssh du container db
.PHONY: bash-db
bash-db:
	@$(DOCKER) exec database bash

## Connection au ssh du container redis
.PHONY: bash-redis
bash-redis:
	@$(DOCKER) exec redis sh

## Affiche les logs des containers (Ex: make logs s=app)
.PHONY: logs
logs:
	@$(DOCKER) logs -f ${s}

## Build the GitLab CI image (target `ci` of docker/app/Dockerfile)
.PHONY: ci-image
ci-image:
	docker build --pull --target ci -f docker/app/Dockerfile -t $(CI_IMAGE) .

## Build and push the GitLab CI image (requires `docker login registry.gitlab.com`)
.PHONY: ci-image-push
ci-image-push: ci-image
	docker push $(CI_IMAGE)

##--------------------------------- Composer -----------------------------------

## Execute composer
.PHONY: c
c:
	@$(APP) sh -c "composer"

## Execute composer install
.PHONY: ci
ci:
	@$(APP) sh -c "composer install"
	@$(APP) sh -c "find vendor/bin -name '*.bat' -delete"

## Execute composer install
.PHONY: ci-dry
ci-dry:
	@$(APP) sh -c "composer install --dry-run"

## Execute composer update
.PHONY: cu
cu:
	@$(APP) sh -c "composer update"
	@make console c="cache:clear -e test"

## Execute composer update dry-run
.PHONY: cu-dry
cu-dry:
	@$(APP) sh -c "composer update --dry-run"

## Execute composer outdated
.PHONY: co
co:
	@$(APP) sh -c "composer outdated"

## Execute composer dump-autoload
.PHONY: cda
cda:
	@$(APP) sh -c "composer dump-autoload"

## Execute composer require
.PHONY: creq
creq:
	@$(APP) sh -c "composer require ${p}"

## Execute composer require --dev
.PHONY: creqdev
creqdev:
	@$(APP) sh -c "composer require --dev ${p}"

## Execute composer remove
.PHONY: crem
crem:
	@$(APP) sh -c "composer remove ${p}"

## Execute composer recipes
.PHONY: cr
cr:
	@$(APP) sh -c "composer recipes"

## List outdated composer recipes
.PHONY: cro
cro:
	@$(APP) sh -c "composer recipes --outdated"

## Install a composer recipe (Ex: make cri p=stripe/stripe-php)
.PHONY: cri
cri:
	@$(APP) sh -c "composer recipes:install ${p}"

## Update a composer recipe (Ex: make cru p=stripe/stripe-php)
.PHONY: cru
cru:
	@$(APP) sh -c "composer recipes:update ${p}"

## Execute composer version
.PHONY: cv
cv:
	@$(APP) sh -c "composer -V"

##--------------------------------- Symfony -----------------------------------

## Affiche les logs applicatifs (php-fpm + workers Messenger)
.PHONY: serve-log
serve-log:
	@$(DOCKER) logs -f app

## Redémarre php-fpm (supervisor du conteneur app)
.PHONY: serve-restart
serve-restart:
	@$(APP) sh -c "supervisorctl restart all"

## Consomme l'outbox des Domain Events (transport domain_events)
.PHONY: messenger-consume-events
messenger-consume-events:
	@$(APP) sh -c "bin/console messenger:consume domain_events -vv --time-limit=3600 --memory-limit=256M --limit=100 --failure-limit=5"

## Consomme le transport async (RabbitMQ du service). Rien n'y est route aujourd'hui.
.PHONY: messenger-consume-async
messenger-consume-async:
	@$(APP) sh -c "bin/console messenger:consume async -vv --time-limit=3600 --memory-limit=128M --limit=200 --failure-limit=5"

## Depile les evenements d'integration recus de service_identity (SQS). S'execute dans `worker`,
## seul conteneur a rejoindre le reseau du bus, donc seul a resoudre `aws-local`.
.PHONY: consume-user-events
consume-user-events:
	@$(DOCKER) exec worker bin/console messenger:consume user_events -vv

## Demande l'arrêt propre des workers Messenger après leur message en cours
.PHONY: messenger-stop-workers
messenger-stop-workers:
	@$(APP) sh -c "bin/console messenger:stop-workers"

##--------------------------------- Tests -----------------------------------

## Run grum tests
.PHONY: grumphp
grumphp:
	@$(APP) sh -c "vendor/bin/grumphp run --no-interaction"

## Run GrumPHP on staged files
.PHONY: grumphp-cm
grumphp-cm:
	@$(APP) sh -c "vendor/bin/grumphp git:pre-commit --no-interaction"

## Run phpunit tests
.PHONY: unit
unit:
	@$(APP) sh -c "vendor/bin/phpunit --configuration phpunit.dist.xml --display-warnings --display-deprecations --display-phpunit-deprecations --display-notices"

## Run tests for a method or class (Ex: make unit-filter f=AuthenticationFailureListenerTest)
.PHONY: unit-filter
unit-filter:
	@$(APP) sh -c "vendor/bin/phpunit --configuration phpunit.dist.xml --filter ${f} --display-warnings --display-deprecations --display-phpunit-deprecations --display-notices"

## Execute a suite of tests, by setting testsuite name (Ex: make unit-suite s=api.health)
.PHONY: unit-suite
unit-suite:
	@$(APP) sh -c "vendor/bin/phpunit --configuration phpunit.dist.xml --testsuite ${s} --display-warnings --display-deprecations --display-phpunit-deprecations --display-notices"

## Run PHPUnit with code coverage (generates HTML report in coverage/)
.PHONY: unit-coverage
unit-coverage:
	@$(APP) sh -c "php -d pcov.enabled=1 -d opcache.enable_cli=0 vendor/bin/phpunit --configuration phpunit.dist.xml --coverage-html coverage/"

## Run the whole suite with coverage, then fail if src/ is less covered than coverage-baseline.json allows
.PHONY: coverage-check
coverage-check:
	@$(APP) sh -c "bin/coverage"

## Rewrite coverage-baseline.json from the last run (lower it once tests are added; never to hide a regression)
.PHONY: coverage-baseline
coverage-baseline:
	@$(APP) sh -c "bin/coverage --update-baseline"

## Run phpstan tests
.PHONY: stan
stan:
	@$(APP) sh -c "vendor/bin/phpstan analyse"

## Run phpcs tests
.PHONY: phpcs
phpcs:
	@$(APP) sh -c "vendor/bin/phpcs"

## Run phpcs tests with details
.PHONY: phpcs_det
phpcs_det:
	@$(APP) sh -c "vendor/bin/phpcs -s"

## Run phpspec tests summary
.PHONY: phpcs_sum
phpcs_sum:
	@$(APP) sh -c "vendor/bin/phpcs --report-summary"

## Run phpcsfixer tests
.PHONY: phpcsfixer
phpcsfixer:
	@$(APP) sh -c "vendor/bin/php-cs-fixer"

## Run phpcsfixer dry-run tests
.PHONY: phpcsfixer_dry
phpcsfixer_dry:
	@$(APP) sh -c "vendor/bin/php-cs-fixer fix --dry-run --diff"

## Run phpcsfixer fix tests
.PHONY: phpcsfixer_fix
phpcsfixer_fix:
	@$(APP) sh -c "vendor/bin/php-cs-fixer fix ${f}"

## Run phpmd tests
.PHONY: phpmd
phpmd:
	@$(APP) sh -c "php -d 'error_reporting=E_ALL & ~E_DEPRECATED' vendor/bin/phpmd src text ruleset.xml"

## Run rector
.PHONY: rector
rector:
	@$(APP) sh -c "vendor/bin/rector"

## Run rector dry-run
.PHONY: rector-dry
rector-dry:
	@$(APP) sh -c "vendor/bin/rector --dry-run"

##--------------------------------- Autres -----------------------------------

## Purge les dossiers cache and logs
.PHONY: purge
purge:
	@$(APP) sh -c "rm -rf var/cache/ var/log/"

%:
	@:
