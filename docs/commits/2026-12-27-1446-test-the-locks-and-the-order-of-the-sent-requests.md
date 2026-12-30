# Tester les blocages des contacts

> `865cbf8` · *Test the locks and the order of the sent requests*
> dimanche 27 décembre 2026, 14:46 · 4 fichiers, +97 −2 · sur `main`

## Les tests

| Cas | Ce qu'il prouve |
|---|---|
| compter avant de bloquer | refusé |
| bloquer deux membres | toujours dans le même ordre |
| trier les demandes envoyées | par date d'envoi : la date de réponse trahirait celles qui sont ignorées |

---

[← précédent](2026-12-27-1433-hide-from-its-author-that-a-request-was-ignored.md) · [index](README.md) · [suivant →](2026-12-27-1519-compare-uuids-regardless-of-case.md)
