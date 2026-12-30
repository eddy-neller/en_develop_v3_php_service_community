# Ajouter un RabbitMQ au service

> `9e7c43c` · *Add an async transport on the service's own RabbitMQ*
> mardi 22 décembre 2026, 15:57 · 20 fichiers, +776 −30 · sur `main`

## Le changement

Chaque service garde une file pour ses futurs traitements lourds. `BrokerOutageTolerantTransport.php` *(nouveau)* : si RabbitMQ
s'arrête, le programme attend au lieu de mourir.

---

[← précédent](2026-12-22-1538-add-the-blank-line-rector-expects-in-a-translations-test.md) · [index](README.md) · [suivant →](2026-12-22-1606-move-the-contact-form-from-identity-to-community.md)
