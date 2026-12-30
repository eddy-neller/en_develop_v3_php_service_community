# Séparer un message d'erreur de ses valeurs

> `063ecf1` · *Keep the template and values of a domain exception message*
> mardi 22 décembre 2026, 13:27 · 48 fichiers, +171 −88 · sur `main`

## En bref

« au moins 2 caractères » et « au moins 5 caractères » sont le même message. Collés à leur valeur, ils n'avaient pas de clé
commune.

## Le changement

`DomainException` garde le modèle (« at least %min% characters ») et la valeur à part. 88 messages suivent. Le texte anglais ne
change pas.

---

[← précédent](2026-12-22-1120-stop-grumphp-from-waiting-for-an-answer-on-a-fixable-failure.md) · [index](README.md) · [suivant →](2026-12-22-1327-translate-the-detail-of-a-domain-error-into-the-request.md)
