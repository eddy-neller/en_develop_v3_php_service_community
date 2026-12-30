# Ajouter le portfolio

> `08d79f0` · *Add the Portfolio module [skip ci]*
> lundi 14 décembre 2026, 14:18 · 153 fichiers, +8756 −27 · sur `main`

## En bref

| Sujet | Choix |
|---|---|
| traductions | une colonne par champ, `{"en": …, "fr": …}` ; on lit dans la langue du visiteur, sinon en anglais |
| images | dans un stockage S3 propre au service |
| compteur de clics | une seule requête SQL, « + 1 », pour ne pas perdre deux clics simultanés |
| site non publié | 404 pour tous, sauf l'administrateur |

## Fichier par fichier

- `src/Domain/Portfolio/`, `src/Application/Portfolio/`, `src/Presentation/Portfolio/` *(nouveaux)*.
- `docker-compose.override.yaml` : l'émulateur S3, sur le réseau privé du service.
- `docker/nginx/dev.d/` : en développement, nginx va chercher les images. En production, ce sera un CDN.
- `assets/images/portfolio/` : les vingt captures d'écran de démonstration.

---

[← précédent](2026-12-14-1418-stop-declaring-make-variables-as-phony-targets.md) · [index](README.md) · [suivant →](2026-12-15-1425-consume-identity-user-facts-from-the-sqs-bus.md)
