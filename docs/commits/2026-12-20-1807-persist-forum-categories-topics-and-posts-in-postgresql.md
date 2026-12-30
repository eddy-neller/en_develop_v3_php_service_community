# Enregistrer le forum

> `dbe8aef` · *Persist forum categories, topics and posts in PostgreSQL*
> dimanche 20 décembre 2026, 18:07 · 21 fichiers, +2618 −1 · sur `main`

## En bref

La page d'accueil affiche, par catégorie, le nombre de sujets, de messages et le dernier message. Les recalculer à chaque visite
serait lent : ils sont rangés, et mis à jour dans la **même transaction** que chaque message.

## À retenir

Les lignes sont toujours bloquées dans le même ordre : le sujet, puis les catégories. Sans cet ordre, deux écritures pourraient
s'attendre l'une l'autre, et PostgreSQL en ferait échouer une.

---

[← précédent](2026-12-20-1758-add-the-forum-domain-categories-topics-and-posts.md) · [index](README.md) · [suivant →](2026-12-20-2028-add-the-forum-use-cases-categories-topics-posts-and-reads.md)
