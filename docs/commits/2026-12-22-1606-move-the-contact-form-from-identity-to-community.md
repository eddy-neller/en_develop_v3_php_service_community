# Reprendre le formulaire de contact du site

> `2dc0988` · *Move the contact form from identity to community*
> mardi 22 décembre 2026, 16:06 · 45 fichiers, +1850 −5 · sur `main`

## En bref

`POST /api/community/send-mail`. Le message n'est pas rangé dans une table : son événement attend dans la boîte d'envoi, puis le
worker le traite.

## À retenir

**Aucun e-mail ne part encore.** Le service qui les enverra n'existe pas. Le journal ne garde que les identifiants, jamais
l'adresse ni le texte.

---

[← précédent](2026-12-22-1557-add-an-async-transport-on-the-services-own-rabbitmq.md) · [index](README.md) · [suivant →](2026-12-22-1636-log-the-contact-form-event-in-its-handler.md)
