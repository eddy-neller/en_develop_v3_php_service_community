# Construire l'adresse des images au dernier moment

> `ffe572f` · *Resolve image URLs in the presenters, not the handlers*
> mercredi 16 décembre 2026, 15:41 · 32 fichiers, +132 −111 · sur `main`

## En bref

L'adresse publique d'une image dépend du serveur. Calculée trop tôt, elle était gardée une heure en cache, et aurait survécu à
un changement de serveur d'images.

## Le changement

Les réponses internes ne portent plus que le **nom** du fichier. `SiteResourcePresenter` et `MemberResourcePresenter` en font
une adresse. Cinq handlers perdent une dépendance.

---

[← précédent](2026-12-16-1420-document-why-the-cqrs-bus-interfaces-live-in-application.md) · [index](README.md) · [suivant →](2026-12-16-1557-add-a-demo-userbar-and-test-a-failed-userbar-upload.md)
