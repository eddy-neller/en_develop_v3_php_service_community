# Écrire « une seule fois » à un seul endroit

> `cd67068` · *Add once() to the inbox and use it in the bus handlers*
> jeudi 17 décembre 2026, 15:03 · 12 fichiers, +188 −128 · sur `main`

## En bref

Chaque handler répétait : vérifier, agir, noter. Inverser les deux dernières étapes aurait perdu des messages sans bruit.
`once()` garde cet ordre pour tous.

## À retenir

Un commentaire est corrigé. Il ne faut pas entourer l'appel d'une transaction : le cache serait vidé et les fichiers effacés
avant l'enregistrement réel.

---

[← précédent](2026-12-17-1400-measure-coverage-with-pcov-instead-of-xdebug.md) · [index](README.md) · [suivant →](2026-12-17-1643-add-the-partner-domain.md)
