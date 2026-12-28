# Gestion des exceptions → statuts HTTP

> Référence technique. Les règles font foi dans les `AGENTS.md` (`src/Domain/AGENTS.md` § « Exceptions métier »).
> Ce document explique **le mécanisme** : où vit le mapping, comment API Platform résout le statut, et
> comment ajouter une exception sans alourdir la configuration.

---

## TL;DR

- Une exception du Domain qui remonte jusqu'à l'API est convertie en statut HTTP par
  **`config/packages/api_platform.yaml`** → clé `api_platform.exception_to_status`.
  ⚠️ **Pas** dans `config/routes/api_platform.yaml` (celui-ci ne fait que déclarer la route sous `/api`).
- Le mapping ne se fait **plus classe par classe**. Quatre **interfaces marqueur** sémantiques portent les
  catégories ; chaque exception `implements` la sienne et hérite du statut.
- Une exception hors catégorie (401, 423, 429…) recevrait une ligne explicite. **Il n'y en a aucune
  aujourd'hui** : toutes les exceptions de ce service entrent dans une catégorie.

---

## Où vit quoi

| Fichier | Rôle |
|---|---|
| `config/routes/api_platform.yaml` | Déclare la route API Platform (`prefix: /api`). **Rien à voir avec les exceptions.** |
| `config/packages/api_platform.yaml` → `exception_to_status` | Table exception/interface → code HTTP. |
| `src/Domain/SharedKernel/Exception/` | `DomainException` (base) + les 4 interfaces sémantiques. |
| `src/Domain/<Module>/Exception/` | Bases par module (`GuestbookDomainException`, …) + feuilles ciblées. |
| `src/Infrastructure/ApiPlatform/State/TranslatedErrorProvider.php` | Traduit le `detail` d'une erreur métier dans la langue de la requête. |
| `translations/exceptions.fr.yaml` | Traductions françaises des messages métier (clé : le message anglais). |

---

## Les deux axes

Une exception métier se classe selon **deux axes indépendants**, portés par deux mécanismes PHP différents :

```text
                      DomainException (SharedKernel)  ── fallback 400
                              ▲
                              │                             axe « module »
                   GuestbookDomainException                  (héritage de classe)
                              ▲
   SignatureNotFoundException ── implements EntityNotFoundInterface ──▶ 404   axe « sémantique »
                                                                             (interface marqueur)
```

- **Axe module** = *chaîne d'héritage*. `SignatureNotFoundException extends GuestbookDomainException extends
  DomainException`. Il sert au regroupement par module, et fournit le **fallback 400**.
- **Axe sémantique** = *interface marqueur*. La feuille `implements` la catégorie décrivant **ce qui s'est
  passé**, quel que soit le module. C'est cet axe qui pilote le statut 4xx.

Pourquoi deux mécanismes ? L'héritage simple de PHP ne permet qu'**un** parent : il est déjà pris par le module.
Les catégories transverses (« introuvable », « conflit », « argument invalide », « refusé ») traversent tous les modules → elles
sont donc modélisées en **interfaces**, qu'une classe peut cumuler avec son héritage. API Platform matche les
deux via `is_a()` (voir plus bas), donc une interface dans `exception_to_status` fonctionne exactement comme une
classe.

### Les 4 catégories sémantiques

| Interface (`SharedKernel\Exception\…`) | Statut | Sens métier |
|---|---|---|
| `InvalidArgumentInterface` | **422** | Invariant violé, valeur refusée par un VO/agrégat |
| `EntityNotFoundInterface` | **404** | Agrégat/entité recherché introuvable |
| `ConflictInterface` | **409** | Unicité violée, limite atteinte, état qui interdit l'action |
| `ForbiddenInterface` | **403** | L'appelant a le bon rôle, mais pas sur **cette** ressource |

Les interfaces ne mentionnent **aucun** code HTTP : le Domain ignore HTTP, la correspondance code↔catégorie
n'existe que dans le yaml.

`ForbiddenInterface` ne remplace pas le contrôle de rôle, qui reste à la Presentation (`security:`).
Elle sert quand il faut d'abord charger la ressource pour décider : corriger le commentaire d'un autre
membre (`CommentEditDeniedException`), par exemple.

---

## Comment API Platform résout le statut

`ApiPlatform\Symfony\EventListener\ErrorListener::getStatusCode()` itère la table dans
**l'ordre déclaré** et renvoie le statut du **premier** `is_a()` vrai :

```php
foreach ($exceptionToStatus as $class => $status) {
    if (is_a($exception::class, $class, true)) {   // matche classes ET interfaces, parents inclus
        return $status;                            // 1er match gagne → l'ordre est significatif
    }
}
```

Deux conséquences :

1. **`is_a(..., allow_string: true)` matche l'héritage ET les interfaces.** On peut donc mapper une interface
   (`InvalidArgumentInterface`) et toutes ses implémentations héritent du statut, sans être listées.
2. **Le premier match gagne** → il faut classer **du plus spécifique au plus générique** :
   cas particuliers d'abord s'il y en a, catégories ensuite, `DomainException: 400` **en dernier**.

Si aucune ligne ne matche, API Platform retombe sur son comportement par défaut (500 pour une exception non
mappée) — c'est voulu pour les erreurs techniques (voir `src/Domain/AGENTS.md` § « Exception vs Error »).

---

## Ordre du fichier (invariant à préserver)

```yaml
# config/packages/api_platform.yaml
exception_to_status:
    # 1. Catégories sémantiques (interfaces, match par is_a)
    App\Domain\SharedKernel\Exception\InvalidArgumentInterface: 422
    App\Domain\SharedKernel\Exception\ConflictInterface: 409
    App\Domain\SharedKernel\Exception\EntityNotFoundInterface: 404
    App\Domain\SharedKernel\Exception\ForbiddenInterface: 403
    # 2. Fallback : toute DomainException non catégorisée (inclut les bases par module)
    App\Domain\SharedKernel\Exception\DomainException: 400
    # 3. Erreurs de forme du corps, levées par le sérialiseur (copie des défauts d'API Platform)
    Symfony\Component\Serializer\Exception\ExceptionInterface: 400
    ApiPlatform\Metadata\Exception\InvalidArgumentException: 400
```

> Une ligne explicite, le jour où il en faut une, se place **avant** le fallback, et en tête par
> lisibilité.

### Cette liste remplace celle d'API Platform

`exception_to_status` n'est **pas fusionné** avec les valeurs par défaut d'API Platform : le déclarer
les efface. Le groupe 3 en est la copie. Sans lui, tout corps mal formé répondait **500** — JSON
invalide, objet ou nombre à la place d'une chaîne. Le trou a été trouvé et corrigé dans
`service_identity` et `service_shop` le 2026-12-11 ; ce service est né avec le correctif.

- **400, pas 422** : ce sont des erreurs de forme, levées avant tout cas d'usage ; aucune règle
  métier n'a été évaluée. Messages génériques : « The input data is misformatted. », « Syntax error ».
- **La règle « Exception vs Error » tient** : une exception SPL brute (`\UnexpectedValueException`,
  `\InvalidArgumentException`) reste en 500 ; seules les classes qui implémentent l'interface du
  sérialiseur, ou la sous-classe d'API Platform, sont visées.
- **Le prix** : l'interface couvre aussi les échecs de *normalisation* ; un bug qui empêcherait de
  sérialiser une réponse répondrait 400 au lieu de 500. C'est le défaut d'API Platform, accepté.
- La 3ᵉ valeur par défaut, `Doctrine\ORM\OptimisticLockException: 409`, est omise : aucune entité ne
  porte `#[ORM\Version]`. **À rajouter le jour où une entité en porte une.**

Vérification : `make unit-suite s=api.guestbook`, cas `Author is not a string` (400) à côté de
`Blank author` (422) dans `SignatureTest`. Même paire dans `ContactFormTest` (`api.contact_form`).

---

## Ajouter une exception : arbre de décision

```mermaid
flowchart TD
    A[Nouvelle exception métier] --> B{Peut-elle remonter à l'API ?}
    B -- Non, erreur technique interne --> Z[Exception SPL brute non mappée → 500 + log critical]
    B -- Oui --> C{Entre-t-elle dans une catégorie ?}
    C -- "Valeur/invariant refusé (422)" --> D[implements InvalidArgumentInterface]
    C -- "Introuvable (404)" --> E[implements EntityNotFoundInterface]
    C -- "Conflit / unicité / limite (409)" --> F[implements ConflictInterface]
    C -- "Pas sur cette ressource (403)" --> I[implements ForbiddenInterface]
    C -- "Aucune (401/423/429…)" --> G[Ligne explicite dans exception_to_status, avant le fallback 400]
    D --> H[Rien à changer dans le yaml]
    E --> H
    F --> H
    I --> H
```

En pratique, pour une exception qui entre dans une catégorie :

```php
final class CategoryTitleAlreadyUsedException extends GalleryDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A gallery category already has this title.',   // message métier, jamais de code HTTP
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
```

→ 409 automatiquement, aucune modification de configuration.

---

## Table de référence (état courant)

La liste qui fait foi est dans le code (`src/Domain/*/Exception/`) :

```bash
grep -rl 'implements ConflictInterface' src/Domain    # idem pour les trois autres
```

**422 — `InvalidArgumentInterface`** : la catégorie la plus fournie. Tous les `Invalid…Exception` de chaque
module et du SharedKernel, plus :

| Module | Exceptions |
|---|---|
| Contact | `ContactWithSelfException`, `UnknownContactMemberException` |
| Forum | `CategoryDepthException` |
| Gallery | `CategoryCycleException` |
| Jukebox | `CategoryCycleException` |
| Mailbox | `UnknownMailboxMemberException` |

**404 — `EntityNotFoundInterface`**

| Module | Exceptions |
|---|---|
| Contact | `ContactNotFoundException` |
| Forum | `CategoryNotFoundException`, `PostNotFoundException`, `TopicNotFoundException` |
| Gallery | `CategoryNotFoundException`, `ImageNotFoundException` |
| Guestbook | `SignatureNotFoundException` |
| Jukebox | `CategoryNotFoundException`, `SongNotFoundException` |
| Mailbox | `MessageNotFoundException` |
| Member | `MemberNotFoundException` |
| News | `ArticleNotFoundException`, `CommentNotFoundException` |
| Partner | `PartnerNotFoundException` |
| Portfolio | `SiteNotFoundException` |
| Survey | `AnswerNotFoundException`, `QuestionNotFoundException` |

**409 — `ConflictInterface`**

| Module | Exceptions |
|---|---|
| Contact | `ContactAlreadyAnsweredException`, `ContactAlreadyExistsException`, `ContactLimitReachedException` |
| Forum | `CategoryNameAlreadyUsedException`, `CategoryNotEmptyException`, `InitialPostDeletionException`, `TopicClosedException` |
| Gallery | `CategoryNotEmptyException`, `CategoryTitleAlreadyUsedException` |
| Jukebox | `CategoryNotEmptyException`, `CategoryTitleAlreadyUsedException` |
| Mailbox | `MailboxFullException` |
| News | `ArticleImageRequiredException`, `ArticleTitleAlreadyUsedException` |
| Partner | `PartnerImageRequiredException`, `PartnerTitleAlreadyUsedException` |
| Portfolio | `SiteTitleAlreadyUsedException` |
| Survey | `QuestionTitleAlreadyUsedException`, `SurveyAnswersFrozenException` |

**403 — `ForbiddenInterface`**

| Module | Exceptions |
|---|---|
| Contact | `ContactAnswerDeniedException`, `ContactRemovalDeniedException` |
| Forum | `ForumEditDeniedException` |
| News | `ArticleEditDeniedException`, `ArticlePublicationDeniedException`, `CommentEditDeniedException` |
| Partner | `PartnerImageEditDeniedException` |

**400 — erreurs de forme (sérialiseur, API Platform)** :
`Symfony\Component\Serializer\Exception\ExceptionInterface`, `ApiPlatform\Metadata\Exception\InvalidArgumentException`.

**400 — fallback `DomainException`** : une exception du Domain sans catégorie, ou une base de module levée
directement (`throw new <Module>DomainException(...)`). Aucun cas aujourd'hui : c'est un filet.

---

## Langue du détail

API Platform recopie le message de l'exception dans le `detail` de la réponse. Le message reste en
anglais dans le code ; `TranslatedErrorProvider` (décorateur de `api_platform.state.error_provider`)
le traduit dans la langue de la requête (`Accept-Language`, anglais par défaut) :

- la **clé** est le gabarit du message (`DomainException::getMessageTemplate()`), dans le domaine
  `exceptions` ;
- ses **valeurs** viennent de `getMessageParameters()` : un message qui en porte les nomme
  (`%min%`) et les passe à part, `new self('… %min% …', parameters: ['%min%' => $min])`. Avec un
  `sprintf`, la clé changerait à chaque valeur et ne serait jamais trouvée ;
- sans traduction, le message anglais reste.

`ExceptionTranslationsTest` relève les messages des sources et casse quand l'un manque dans
`translations/exceptions.fr.yaml`, quand une traduction ne sert plus, ou quand elle perd une valeur.
Une erreur technique (500) n'est pas une `DomainException` : son détail n'est pas traduit.

Un fichier de traduction ajouté n'est vu qu'à la compilation du conteneur : après en avoir créé un,
vider le cache de test (`bin/console cache:clear --env=test`).

---

## Voir aussi

- `src/Domain/AGENTS.md` § « Exceptions métier » et § « `Exception` métier vs `Error` technique ».
- `ApiPlatform\Symfony\EventListener\ErrorListener` (vendor) pour la résolution effective du statut.
