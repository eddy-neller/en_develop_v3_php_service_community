# Poser le squelette du service communautaire

> `315ed94` · *Add service_community skeleton*
> dimanche 13 décembre 2026, 13:22 · 187 fichiers, +30895 −0 · sur `main`

## En bref

L'ancienne application `en_develop_v2` faisait tout. Ce nouveau service va reprendre ses fonctions une par une : livre d'or,
galerie, forum… Les comptes restent dans `service_identity`.

## Fichier par fichier

| Partie | Contenu |
|---|---|
| `src/` | les couches Domain, Application, Infrastructure et Presentation, comme dans les autres services |
| `config/` | Messenger, cache Redis, API sous `/api/community` |
| `docker-compose.yaml`, `docker/` | la pile : PHP, worker, nginx, PostgreSQL, Redis |
| `Makefile`, `.gitlab-ci.yml` | les commandes et les contrôles |

## À retenir

Le service **vérifie** les jetons, il n'en fabrique pas. Il n'a que la clé publique, copiée par `make jwt-public-key`. La clé
privée du dossier `config/jwt/test/` ne sert qu'aux tests.

---

[← précédent](2026-12-13-1321-initial-commit.md) · [index](README.md) · [suivant →](2026-12-13-1507-add-the-guestbook-context.md)
