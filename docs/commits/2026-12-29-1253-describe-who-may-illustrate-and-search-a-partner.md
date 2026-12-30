# Décrire qui peut illustrer et chercher un partenaire

> `e21d224` · *Describe who may illustrate and search a partner*
> mardi 29 décembre 2026, 12:53 · 1 fichier, +6 −4 · sur `main`

## Le changement : `src/Presentation/Partner/ApiResource/PartnerResource.php`

Commentaire seulement. Il disait l'image « réservée à l'administrateur » et la recherche limitée au titre. Le
code fait autre chose, et les tests de `c164a4b` le vérifient :

- le propriétaire **peut** changer l'image, tant que son partenaire est en attente ;
- la recherche porte sur le titre, la description et l'adresse, et pour l'admin sur le pseudo du propriétaire.

---

[← précédent](2026-12-29-1252-refuse-every-invalid-identifier-with-the-same-message.md) · [index](README.md) · [suivant →](2026-12-29-1312-run-the-pipeline-before-a-merge-not-after-it.md)
