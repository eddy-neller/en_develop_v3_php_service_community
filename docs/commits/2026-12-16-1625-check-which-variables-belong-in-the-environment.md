# Vérifier ce qui a sa place dans `.env`

> `c373d8b` · *Check which variables belong in the environment*
> mercredi 16 décembre 2026, 16:25 · 3 fichiers, +264 −2 · sur `main`

## Les tests : `EnvironmentVariablesTest.php` *(nouveau)*

Il échoue si une variable lue n'est pas déclarée, si une variable déclarée ne sert à rien, ou si une règle du produit s'y
cache. Ce service respectait déjà tout.

---

[← précédent](2026-12-16-1604-forbid-the-application-from-resolving-public-file-urls.md) · [index](README.md) · [suivant →](2026-12-16-1710-say-what-the-userbar-replacement-test-proves-about-the-cache.md)
