# Ajouter la bannière d'un membre

> `5004a99` · *Add the userbar of a member*
> mardi 15 décembre 2026, 19:00 · 43 fichiers, +1569 −16 · sur `main`

## Le changement

`POST /members/me/userbar` : PNG, GIF ou JPEG, 200 Ko au plus, exactement 350 × 19 pixels. Le type est lu dans le fichier, pas
dans ce que déclare le navigateur.

Le fichier est rangé **avant** l'écriture en base. Si elle échoue, il est retiré. L'ancienne image n'est effacée qu'après
succès. Supprimer le compte efface aussi la bannière.

---

[← précédent](2026-12-15-1855-add-the-public-profile-of-a-member.md) · [index](README.md) · [suivant →](2026-12-15-1957-remove-the-unused-file-name-and-extension-from-fileinterface.md)
