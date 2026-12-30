# Donner des photos aux partenaires et aux articles

> `919df3e` · *Give demo partners and articles picsum images*
> dimanche 20 décembre 2026, 15:30 · 5 fichiers, +164 −8 · sur `main`

## Le changement

`PicsumImages.php` *(nouveau)* les télécharge en parallèle pendant `make fixtures`. Une même graine donne toujours la même
photo. Si le site ne répond pas, les données se chargent sans image, avec un avertissement.

---

[← précédent](2026-12-20-1528-let-fixtures-upload-partner-and-article-images-by-name.md) · [index](README.md) · [suivant →](2026-12-20-1531-expose-the-subcategory-count-in-the-gallery-category-list.md)
