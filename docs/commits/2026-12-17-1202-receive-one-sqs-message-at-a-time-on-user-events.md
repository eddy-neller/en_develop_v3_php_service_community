# Recevoir un seul message à la fois

> `c670e40` · *Receive one SQS message at a time on user_events*
> jeudi 17 décembre 2026, 12:02 · 4 fichiers, +96 −1 · sur `main`

## En bref

Le worker recevait les messages par neuf. Après chacun, Symfony remettait tout à zéro et rendait les huit autres à la file. Au
bout de cinq fois, SQS les jugeait défectueux et les écartait, **sans erreur dans le journal**.

## Le changement : `messenger.yaml`

`buffer_size: 1`. Mesuré avec une rafale : 12 messages perdus sur 30 avant, aucun après.

## Les tests

`UserEventsTransportBufferTest.php` *(nouveau)* lit le vrai fichier de configuration, car en test la file est simulée.

---

[← précédent](2026-12-16-1807-record-that-the-member-module-is-done.md) · [index](README.md) · [suivant →](2026-12-17-1400-measure-coverage-with-pcov-instead-of-xdebug.md)
