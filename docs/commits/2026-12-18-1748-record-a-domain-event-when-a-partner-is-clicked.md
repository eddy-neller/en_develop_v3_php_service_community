# Un clic sur un partenaire se voit tout de suite

> `2161cd7` · *Record a domain event when a partner is clicked*
> vendredi 18 décembre 2026, 17:48 · 11 fichiers, +237 −20

## En bref

Chaque visite d'un partenaire ajoute un au compteur. Le chiffre était juste en base, mais **la page gardait l'ancien pendant une
heure**, car rien ne disait au cache que quelque chose avait changé.

C'était un choix écrit : un événement par clic semblait trop cher pour un simple compteur. Il est renversé ici.

```text
Avant   clic → + 1 en base                             → page à jour au bout d'une heure au plus
Après   clic → + 1 en base et « cliqué » (ensemble)    → cache vidé → page à jour
```

## Fichier par fichier

### `src/Domain/Partner/Model/Partner.php`

`recordClick()` enregistre le fait et refuse un partenaire non publié : pour un visiteur, il n'existe pas. Il ne touche ni au compteur
ni à la date de modification. Un clic n'est pas une correction de la fiche.

### `RecordPartnerClickCommandHandler.php`

L'essentiel est ce qui n'a **pas** changé : le compteur est toujours écrit par

```sql
UPDATE … SET click_count = click_count + 1
```

et jamais par la sauvegarde de l'objet. Deux clics simultanés auraient lu 10 tous les deux, puis écrit 11 tous les deux.

L'événement part dans la même transaction. Si le partenaire est dépublié entre la lecture et l'écriture, tout s'annule, l'événement
aussi.

### `PartnerClickedEvent.php` *(nouveau)*

Il ne dit **rien** du visiteur : ni compte, ni adresse.

### `DomainEventCacheTags.php`

Aucune règle ajoutée : ce fait appartient au module partenaires, donc il vide déjà ses pages.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| comptage et publication | les deux sont dans la même transaction |
| partenaire en attente | refusé, rien compté |
| dépublié entre-temps | rien compté, aucun fait |
| `testRecordClickRecordsTheFactWithoutRevisingThePartner` | compteur et date intacts dans l'objet |

## Le prix accepté

Une lecture et une ligne d'événement par clic. La limite de fréquence de la passerelle en borne le nombre. Le revers apparaîtra sur
d'autres modules : vider trop large pour un simple compteur (`13ebec3`).

---

[← précédent](2026-12-18-1747-expose-the-jukebox-api.md) · [index](README.md) · [suivant →](2026-12-18-1749-record-a-domain-event-when-a-portfolio-site-is-clicked.md)
