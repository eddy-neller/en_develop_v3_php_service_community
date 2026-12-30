# Créer un membre pour chaque compte

> `b4527b5` · *Add the Member context provisioned by identity facts [skip ci]*
> mardi 15 décembre 2026, 14:25 · 59 fichiers, +2758 −61 · sur `main`

## En bref

Les messages peuvent arriver dans le désordre. Le module le prévoit :

- deux pseudos reçus à l'envers : le plus **récent** gagne, d'après sa date ;
- une suppression reçue avant la création laisse une marque, et le membre n'est pas créé ensuite.

## Fichier par fichier

- `src/Domain/Member/`, `src/Application/Member/` *(nouveaux)* : créer, renommer, supprimer.
- `Version20261215090000.php` *(nouveau)* : la table `member`. La liste des messages déjà traités prend le nom
  `processed_event`.
- `docs/integration_events.md` *(nouveau)*.

## À retenir

Les dates sont enregistrées en UTC. PHP tourne à l'heure de Paris : une heure d'écart suffisait à faire gagner un ancien pseudo.

---

[← précédent](2026-12-15-1425-consume-identity-user-facts-from-the-sqs-bus.md) · [index](README.md) · [suivant →](2026-12-15-1855-add-the-public-profile-of-a-member.md)
