# Garder le nom et l'objet du formulaire de contact sur une ligne

> `2fbf378` · *Keep the name and subject of the contact form on one line*
> mardi 29 décembre 2026, 18:17 · 9 fichiers, +81 −4 · sur `main`

## En bref

Dans un e-mail, chaque ligne d'en-tête est une instruction. Le nom et l'objet du formulaire sont destinés à ces
en-têtes. Un visiteur qui y glisse un retour à la ligne peut donc en écrire une de plus :

```text
Objet saisi :  Une question⏎Bcc: bob@example.com

Subject: Une question
Bcc: bob@example.com          ← un destinataire caché, ajouté par le visiteur
```

Aucun e-mail ne part encore de ce formulaire : c'est une protection posée **avant** le service qui les enverra.

## Fichier par fichier

### `SenderName.php` et `Subject.php`

Une vérification après le `trim()` : `/\R/u` reconnaît toutes les formes de retour à la ligne, y compris le
séparateur Unicode. Le texte est **refusé**, pas nettoyé en silence.

La règle est dans le Domain, pas dans le DTO : elle vaut pour tout ce qui construira un message.

### Les autres

| Fichier | Ce qui change |
|---|---|
| `InvalidSenderNameException.php`, `InvalidSubjectException.php` | `severalLines()` |
| `translations/exceptions.fr.yaml` | « Le nom doit tenir sur une seule ligne », et pour le sujet |
| `docs/contact_form.md` | la règle et sa raison |

L'adresse e-mail n'a pas besoin de cette règle : sa propre validation refuse déjà une seconde ligne. Le corps du
message, lui, garde ses retours à la ligne.

## Les tests

Quatre formes de retour à la ligne pour chacun des deux champs. Le même test vérifie qu'un retour à la ligne **à
la fin** passe : il est retiré avec les espaces.

---

[← précédent](2026-12-29-1812-cover-the-contact-form-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1819-ignore-the-spaces-around-the-fields-of-the-contact-form.md)
