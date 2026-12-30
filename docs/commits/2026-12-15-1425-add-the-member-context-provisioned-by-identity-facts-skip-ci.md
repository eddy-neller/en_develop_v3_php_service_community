# Un membre par compte, quel que soit l'ordre d'arrivée

> `b4527b5` · *Add the Member context provisioned by identity facts [skip ci]*
> mardi 15 décembre 2026, 14:25 · 59 fichiers, +2758 −61

## En bref

La file livre les annonces **sans garantir l'ordre**, et parfois en double. Il faut donc que le résultat final soit le même dans tous
les cas. C'est tout l'intérêt de ce commit.

```text
Reçu dans l'ordre    créé « ana » → renommé « bob » → supprimé
Reçu à l'envers      supprimé → renommé « bob » → créé « ana »
Résultat             supprimé, dans les deux cas
```

## Fichier par fichier

### `src/Domain/Member/Model/Member.php` *(nouveau)*

Deux règles font tout le travail.

**Le pseudo le plus récent gagne**, d'après l'heure du fait **chez l'émetteur**, pas l'heure de réception :

```php
if ($this->usernameAsOf instanceof DateTimeImmutable && $asOf < $this->usernameAsOf) {
    return;   // un fait plus ancien, arrivé en retard
}
```

Un détail subtil : un pseudo **identique** mais plus récent avance quand même la date. Sans cela, pour des renommages A, B, A reçus
dans l'ordre 1, 3, 2, le B en retard effacerait le A final.

**La suppression est définitive.** Elle laisse une « pierre tombale » : une ligne qui dit « ce compte a existé, ne le recrée pas ». Reçue
avant la création, elle la pose directement.

### Les trois cas d'usage *(nouveaux)*

`ProvisionMember`, `RenameMember`, `DeleteMember`. Ils choisissent seulement entre créer et mettre à jour. Un renommage reçu avant la
création crée le membre : le compte existe forcément, puisqu'il a été renommé.

Deux messages simultanés peuvent lire tous les deux « ce membre n'existe pas ». La clé primaire départage : le perdant échoue, est
rejoué, et trouve le membre.

### `MemberUsername.php` *(nouveau)*

Ses règles sont plus **larges** que chez l'émetteur, exprès. Refuser un pseudo que l'autre a déjà validé bloquerait un membre pour
rien.

### `MemberMapper.php` *(nouveau)* : le bug trouvé en chemin

La date du pseudo est enregistrée en **UTC**. PHP tourne à l'heure de Paris et la colonne ne garde pas le fuseau : l'aller-retour la
décalait d'une heure. Un renommage plus ancien aurait pu gagner.

### `Version20261215090000.php` *(nouveau)*

La table `member`. Et `processed_domain_event` devient `processed_event`, avec un identifiant plus long : l'inbox reçoit maintenant
aussi des identifiants venus d'ailleurs.

### `DependencyRule.php`

L'infrastructure n'a pas le droit de connaître les cas d'usage. Une exception est écrite, et une seule : les réactions au bus peuvent
nommer une **commande**, jamais son traitement.

## Une décision qui n'est pas technique

Le pseudo voyage sur le bus. C'est la seule information personnelle qui y circule. Elle est publique par nature : c'est le nom sous
lequel quelqu'un signe ses messages.

## Noté pour plus tard

L'inbox n'est jamais vidée. La marche à suivre est écrite dans `docs/domain_events.md`.

---

[← précédent](2026-12-15-1425-consume-identity-user-facts-from-the-sqs-bus.md) · [index](README.md) · [suivant →](2026-12-15-1855-add-the-public-profile-of-a-member.md)
