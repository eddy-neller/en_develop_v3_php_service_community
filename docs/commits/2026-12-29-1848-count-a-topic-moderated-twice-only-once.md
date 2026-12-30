# Compter une seule fois un sujet modéré deux fois

> `4030cb4` · *Count a topic moderated twice only once*
> mardi 29 décembre 2026, 18:48 · 3 fichiers, +7 −5 · sur `main`

## Le changement : `ModerateTopicsCommandHandler.php`

Un modérateur agit sur plusieurs sujets à la fois, et la réponse dit combien. Les doublons étaient retirés
**avant** de lire les identifiants, donc en comparant des textes :

```php
// avant : retire les textes égaux, puis lit les identifiants
array_map(TopicId::fromString(...), array_values(array_unique($command->topicIds)))

// après : lit les identifiants, puis retire ceux qui sont égaux
array_values(array_unique(array_map(TopicId::fromString(...), $command->topicIds)))
```

`TopicId` met tout en minuscules : une fois lus, les deux textes sont le même identifiant. Avant, le sujet était
compté et affiché deux fois.

## Les tests

Le test unitaire et celui de l'API ajoutent l'identifiant en majuscules à une liste où il figurait déjà deux
fois. Le compte attendu ne change pas : 1.

---

[← précédent](2026-12-29-1847-ignore-the-spaces-around-the-forum-texts.md) · [index](README.md) · [suivant →](2026-12-29-1849-correct-what-the-search-of-the-topics-covers.md)
