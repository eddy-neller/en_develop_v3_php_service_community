# Limiter la taille des envois à 4 Mio

> `ef5742e` · *Size the upload limits on the largest upload, and answer 413 in JSON*
> mercredi 16 décembre 2026, 17:23 · 5 fichiers, +190 −3 · sur `main`

## En bref

| Barrière | Limite | Réponse au-delà |
|---|---|---|
| nginx et PHP | 4 Mio | 413, en JSON |
| validateur | 2 Mio (site), 200 Kio (bannière) | 422, avec la limite exacte |

nginx acceptait 20 Mo et répondait par une page HTML. `UploadLimitsTest.php` *(nouveau)* vérifie que ces limites restent dans
le bon ordre.

---

[← précédent](2026-12-16-1710-say-what-the-userbar-replacement-test-proves-about-the-cache.md) · [index](README.md) · [suivant →](2026-12-16-1746-cover-the-two-guards-the-coverage-check-found-untested.md)
