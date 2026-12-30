# Couvrir l'API du formulaire de contact, cas exacts et cas limites

> `9daa6b7` · *Cover the contact form API with exact and edge cases*
> mardi 29 décembre 2026, 18:12 · 1 fichier, +205 −55 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change.

Le formulaire répond 204, sans contenu, et n'enregistre rien dans une table : le message part dans l'outbox (la
file des événements à traiter). Une réponse 204 ne prouve donc presque rien. Les tests vont maintenant lire
**l'événement lui-même** : ses quatre champs et sa date.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Textes | bornes, accents, plusieurs lignes, émojis, gardés tels quels |
| E-mail | alias et sous-domaine acceptés ; deux adresses, un nom, une seconde ligne : refusés |
| Refus | aucun événement dans l'outbox ; en français aussi |
| Jeton | un membre peut écrire ; un jeton **expiré** est refusé, même si la route est publique |

---

[← précédent](2026-12-29-1805-count-the-received-messages-in-several-states.md) · [index](README.md) · [suivant →](2026-12-29-1817-keep-the-name-and-subject-of-the-contact-form-on-one-line.md)
