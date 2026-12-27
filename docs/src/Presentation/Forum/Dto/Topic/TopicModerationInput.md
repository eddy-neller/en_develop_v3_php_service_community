# TopicModerationInput

Fichier documenté : `src/Presentation/Forum/Dto/Topic/TopicModerationInput.php`.

Corps de la modération en lot : une action (`open`, `close`, `pin`, `unpin`) et les sujets concernés.

### À traiter plus tard : borner le lot dans le Domain

**Décidé le 2026-12-27, pas encore fait.** Un modérateur peut envoyer jusqu'à 100 sujets d'un coup,
contre 6 dans l'API en_develop_v2 (`SujetModerateInput`). La borne n'existe que dans ce DTO : une
commande `ModerateTopicsCommand` construite ailleurs que dans l'API n'en a aucune. Or chaque sujet du
lot est verrouillé (`findByIdsForUpdate()`) jusqu'à la fin de la transaction.

**La cible** : 30 sujets au plus, vérifiés dans le Domain, comme la messagerie.

| Où | Travail |
|---|---|
| `src/Domain/Forum/ValueObject/` | un `TopicBatch`, sur le modèle de `ReceivedMessageBatch` (`MAX_SIZE = 30`), et son exception |
| `ModerateTopicsCommandHandler` | construire le lot avant d'ouvrir la transaction |
| ce DTO | `Assert\Count` lit la constante du Domain au lieu de 100 |

**Pourquoi pas 6**, la borne de la v2 : c'est la taille d'une page de sujets du front
(`TOPICS_PER_PAGE`), pas une règle du forum. 30 laisse le front agrandir ses pages.

**À trancher en l'écrivant** : un sujet envoyé deux fois. Le handler retire les doublons en silence,
alors que `ReceivedMessageBatch` les refuse.

**Quand ça devient nécessaire** : rien ne presse. La route est réservée aux modérateurs, et le front
n'envoie que les sujets cochés sur la page affichée, donc 6 au plus.
