# Mesurer la couverture avec PCOV

> `46f1697` · *Measure coverage with PCOV instead of Xdebug*
> jeudi 17 décembre 2026, 14:00 · 10 fichiers, +38 −38 · sur `main`

## Le changement

OPcache est coupé pendant la mesure, car il cachait des lignes. Les deux outils voient alors exactement la même chose.
`XDEBUG_MODE` quitte `.env.dist`.

---

[← précédent](2026-12-17-1202-receive-one-sqs-message-at-a-time-on-user-events.md) · [index](README.md) · [suivant →](2026-12-17-1503-add-once-to-the-inbox-and-use-it-in-the-bus-handlers.md)
