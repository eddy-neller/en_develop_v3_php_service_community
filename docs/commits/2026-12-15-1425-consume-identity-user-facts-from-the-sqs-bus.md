# Écouter les comptes créés par Identity

> `4eb487e` · *Consume identity user facts from the SQS bus*
> mardi 15 décembre 2026, 14:25 · 27 fichiers, +1925 −8 · sur `main`

## En bref

Identity annonce « un compte a été créé ». Ce service reçoit l'annonce sur sa file SQS et pourra créer un membre. Il n'appelle
jamais Identity directement.

| Message reçu | Ce qui se passe |
|---|---|
| connu | traité |
| type inconnu | noté dans le journal, puis oublié : Identity a le droit d'en ajouter |
| illisible | mis de côté pour être examiné |
| bus arrêté | on attend, sans limite |

## Fichier par fichier

- `Event/Integration/Identity/` *(nouveau)* : la traduction du message à l'entrée du service.
- `messenger.yaml` : la file, et `failed_user_events` pour les échecs.
- `docker-compose.override.yaml` : seul le `worker` rejoint le réseau du bus.

---

[← précédent](2026-12-14-1418-add-the-portfolio-module-skip-ci.md) · [index](README.md) · [suivant →](2026-12-15-1425-add-the-member-context-provisioned-by-identity-facts-skip-ci.md)
