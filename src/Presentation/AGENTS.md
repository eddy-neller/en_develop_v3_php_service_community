# Presentation Layer – API / HTTP

> **But** : exposer l'API, valider, sécuriser et transformer les données.
> Couche `src/Presentation/`. Règles transverses : voir `AGENTS.md` racine.

---

## Rôle & dépendances

- Gère : ressources API Platform, DTOs d'entrée (Input), Processors / Providers, Presenters, validators, sécurité.
- Peut dépendre de :
  - `CommandBusInterface`, `QueryBusInterface`, DTOs Application (Commands/Queries/Outputs),
  - Domain uniquement pour les **constantes publiques** de Value Objects,
  - Symfony (validation, sécurité, sérialisation), API Platform.
- Ne doit **pas** dépendre de : repositories Doctrine, services `src/Infrastructure/*` (cache, FS, …), implémentations concrètes des Ports.
  - **Exception** : `stateOptions: new Options(entityClass: ...)` dans `#[ApiResource]` peut référencer une entité Doctrine — couplage imposé par l'ORM bridge d'API Platform, acceptable **uniquement** pour ce paramètre `entityClass`.
- Vérifié par `DependencyRule` (`make stan`), trois règles :
  - `testPresentationTalksToApplicationThroughBuses` — d'Application, seuls `Shared\CQRS`, les Commands/Queries
    (pas leurs handlers), les read models et sept Ports : `FileInterface` (le fichier téléversé traverse
    la Command), `SiteImageUrlResolverInterface`, `MemberUserbarUrlResolverInterface`,
    `PartnerImageUrlResolverInterface`, `GalleryImageUrlResolverInterface`,
    `SongAudioUrlResolverInterface` et `ArticleImageUrlResolverInterface` (les presenters
    construisent l'URL publique d'un fichier, comme dans shop et identity). Le read model porte le **nom**
    du fichier, jamais son URL : elle dépend du déploiement, et une query mise en cache la garderait après
    un changement d'hôte public. Admettre un autre Port se décide ici et dans la règle, dans le même
    commit. Une constante dont la Presentation a besoin vit sur la Query, pas sur un Port
    (`DisplayList<Ressource>Query::SORT_FIELDS`).
  - `testPresentationIgnoresInfrastructure` — exclut les seuls dossiers `ApiResource/`, pour `entityClass`.
  - `testPresentationNeverBuildsDomainObjects` — du Domain, seuls les `ValueObject` sont visibles. PHPat ne
    distingue pas `LocalizedText::DEFAULT_LOCALE` de `LocalizedText::fromArray()` : l'appel de factory reste à chercher à la
    main (skill `regle-dependance`).

---

## Flux typique

**Écriture** (POST/PUT/PATCH/DELETE) :
```
HTTP Request → Input DTO (validation) → Processor → Command → CommandBus → Handler → Domain/Ports → Read model → Presenter → ressource API
```

**Lecture** (GET/collection) :
```
HTTP Request → Provider → Query → QueryBus → Handler → Read model → Presenter → ressource API
```

---

## Structure recommandée

```text
src/Presentation/
├── <Module>/        # ex. Guestbook, premier module migré
│   ├── ApiResource/   # Ressources API Platform : opérations et propriétés de la réponse
│   ├── Dto/           # Entrées par sous-domaine : *Input (+ validation)
│   ├── State/         # Processors / Providers (CQRS côté API)
│   ├── Presenter/     # Read model → ressource, un presenter par ressource
│   ├── Security/      # Traits & helpers de sécurité
│   └── Validator/     # Validateurs personnalisés Symfony
└── Shared/                    # ce qui sert tous les modules : rien à plat à côté d'eux
    ├── Adapter/               # SymfonyFileAdapter (fichier téléversé → FileInterface)
    ├── Controller/            # HealthController (GET /health), seul contrôleur hors API Platform
    ├── State/                 # Providers/Processors génériques
    └── RouteRequirements.php  # motifs des paramètres de route (UUID)
```

### Préfixe d'URL

Chaque `#[ApiResource]` déclare `routePrefix: '/community'` : toutes les routes du service vivent sous
`/api/community/…`, préfixe que la passerelle route vers ce service sans recouvrement avec
`/api/shop`, `/api/auth`, `/api/users`, `/api/util` (`back_php/AGENTS.md`). C'est la convention du
shop (`routePrefix: '/shop'`).

---

## Providers / Processors (State)

- Valider le type de `$data` (ou la présence des `$uriVariables`) et lever `LogicException(PresentationErrorCode::INVALID_INPUT->value)` si incohérent.
- Construire un `...Command` / `...Query` et dispatcher via les Buses (`CommandBusInterface` / `QueryBusInterface`) — **jamais** d'appel direct à `handle()`.
- Convertir le read model renvoyé par le Bus en ressource via son Presenter (ex. `<Ressource>Presenter::toResource()`).
- Presentation ne crée ni n'injecte de Handlers.
- La logique de **rendu** (mapping/formatage) se fait ici (Presenter), **pas** dans un handler Application.

---

## Validation & Sécurité

- Validation dans les DTOs Presentation (`Assert\*`, validators custom) — côté HTTP uniquement, **pas de logique métier**.
- Une contrainte `Assert\Collection` sur des textes commence par `new Assert\Type('string')` pour chaque valeur : PHP ne vérifie que `array`, et `Length` accepte un nombre, qui ferait ensuite échouer le Domain (500 au lieu de 422). Dans un `Assert\All`, elle est précédée de `new Assert\NotNull()` : elle ignore un élément `null`, avec le même 500.
- Un texte du corps qui n'est pas en UTF-8, ou qui porte un caractère de contrôle, tabulation et retours à la ligne exceptés, est refusé au décodage (422), pour tous les champs de tous les modules : `ControlCharacterGuard` (Infrastructure), appelé par le décodeur JSON et par `MultipartDecoder`. PostgreSQL couperait le texte au caractère nul, sans erreur, et répondrait par une erreur 500 à un texte mal encodé. Rien à ajouter dans un Input ni dans un Value Object.
- Un message de contrainte écrit à la main (`message:`, `minMessage:`, `maxMessage:`…) est en anglais et reçoit sa traduction française dans `translations/validators.fr.xlf`, en `trans-unit` d'`id` `community.…` : la violation arrive dans la langue de la requête. `ValidationTranslationsTest` (suite `pres.translations`) casse sinon.
- Les Value Objects Domain ne sont autorisés dans Presentation **que pour leurs constantes publiques** : rôles dans les expressions de sécurité, choix Symfony (`Assert\Choice`) ou valeurs par défaut API. Presentation ne construit, ne type ni ne transporte jamais une instance de VO Domain (`new`, `from*()`, propriété/paramètre/retour typé VO).
- Les Inputs et les `Command`/`Query` restent scalaires (sauf exception transverse explicitement admise, comme `Pagination`) ; la conversion scalaire → VO et la validation des invariants métier se font dans le handler Application.
- Sécurité : `security` / `security_post_denormalize` sur les opérations API Platform ; `Security` Symfony dans les Processors/Providers si besoin.
- Endpoints `/me` : passer par la classe `Security/` du module (modèle : `Contact/Security/CurrentMember`, qui lève l'`AccessDeniedException` de Symfony, donc un 401/403 correct par l'entry point JWT) — ne pas lever d'exception HTTP directe.
- Rôles : ceux du JWT émis par service_identity (`ROLE_USER`, `ROLE_MODERATEUR`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`, hiérarchie dans `config/packages/security.yaml`). Ce service n'a pas de `RoleSet` : les centraliser en constantes le jour où plusieurs ressources les citent.
- L'identité vient **uniquement** des claims du token (`sub`, `roles`) : `JwtAuthenticatedUser` ne lit aucune base. Le `sub` est l'`userAccountId` de service_identity, seule donnée d'identité que ce service conserve.

---

## API Platform

- `shortName` sur `#[ApiResource]`, `name` stable sur chaque `Operation`.
- UUID : `App\Presentation\Shared\RouteRequirements::UUID` pour les paramètres `{id}`. Dans un Input, `Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)` : sans `versions`, il laisse passer v6 à v8, que le Domain refuse en citant sa propre classe. Un identifiant facultatif porte aussi `Assert\NotBlank(allowNull: true)`, car `Assert\Uuid` ignore une chaîne vide.
- Un identifiant dans la requête (`?question=`, `?category=`) se déclare en `QueryParameter` dans `parameters:` de l'opération, avec les mêmes contraintes (`NotBlank` en plus s'il est obligatoire), et non en `Model\Parameter` : ce dernier ne fait que documenter, et le Domain refuserait la valeur en citant sa propre classe (« Invalid QuestionId »).
- **Variable d'URI ≠ identifiant de la ressource** : si l'`uriTemplate` a une variable qui ne correspond pas à l'identifiant (ex. `/contacts/with/{userAccountId}` sur `ContactResource`, identifiée par `id`), API Platform génère par défaut une `uriVariable` nommée `id` → `InvalidIdentifierException` → **404 « Invalid uri variables »**. Déclarer alors explicitement : `uriVariables: ['userAccountId' => new Link(fromClass: self::class, identifiers: ['userAccountId'])]`. La propriété (`userAccountId`) n'existant pas sur la ressource, aucune transformation n'est tentée et la valeur brute (string) arrive dans le Processor/Provider. Ajouter aussi `read: false` quand l'opération n'a ni `provider` ni `stateOptions` (cible résolue par le Processor, ex. via le compte courant).
- Endpoints sécurisés : `security` + OpenAPI `security: [['JWT' => []]]`.
- Pagination : `PaginatedCollectionProvider` → attributs Request `_total_items` / `_total_pages` → `PaginationHeaderListener` produit `X-Total-Count` / `X-Total-Pages`. **Ne pas recalculer/poser manuellement** ces headers.
- Pas d'endpoints hors API Platform si `ApiResource` + `Provider/Processor` suffit.
  - **Seule exception : `GET /health`** (`Shared/Controller/HealthController`), contrôleur Symfony.
    Une sonde doit dépendre du moins de choses possible : hors préfixe `/api`, hors OpenAPI, sans
    sérialiseur ni provider, sans aucune dépendance d'infrastructure. Même contrat dans `service_shop`.
    Test : suite `api.health`, qui n'hérite pas de `BaseTest`.

---

## Contrat HTTP : la ressource est la réponse

La classe `#[ApiResource]` d'un sous-domaine (dans service_identity : `Auth`, `Onboarding`, `Account/Me`, `UserManagement`…)
porte ses opérations **et** les propriétés de sa réponse, pour l'item comme pour la collection. Ce que
le client envoie vit dans `Dto/<sous-domaine>/*Input`.

### Groupes de sérialisation

`AutoGroup` (`src/Infrastructure/ApiPlatform/Serializer/ContextBuilder/`) pose dans chaque contexte des
groupes dérivés du `shortName` (en snake_case) et de l'opération : `{short}:read` / `{short}:write`,
`{short}:item:read` / `{short}:col:read`, et des variantes au nom d'opération. Le sérialiseur ignore
toute propriété qui n'en porte aucun, **sans erreur**.

- Propriété de ressource : `{short}:read` ; réservée à l'item, `{short}:item:read` (identity : `nbLogin`,
  absent de la liste admin).
- Propriété d'Input : `{short}:write`, objets imbriqués compris.
- **Jamais de groupe au nom d'une opération** (`{short}:item:{operation}`). Renommer l'opération vide
  alors en silence l'Input ou la réponse — vécu dans service_identity : `users-register-*` → `users-onboarding-*`, 422
  « should not be blank », vu par la seule suite `api.user`.
- Une forme propre à **une seule opération** = **une autre ressource** : dans identity, les avatars renvoient
  `avatarUrl` seul, donc `POST /users/me/avatar` vit dans `MeAvatarResource` et
  `POST /users/{id}/avatar` dans `UserAvatarResource`, à côté de `MeResource` et de
  `UserManagementResource`. Leur `tags` OpenAPI les garde rangés sous `Me` et `UserManagement`.
- **Pas de propriété partagée entre sous-domaines**, même à l'identique (ni trait, ni classe parente,
  ni ressource commune) : la réponse admin évolue sans fuir dans `/me` ou dans l'inscription publique.
- Pas de groupe `{short}:admin` : une ressource réservée aux admins se protège par `security` sur
  l'`#[ApiResource]`, un champ par `#[ApiProperty(security: ...)]`.
- **Garde-fou** : `AutoGroupCoverageTest` (suite `infra.api_platform`) rejoue le vrai `AutoGroup` sur
  chaque opération déclarée. Il échoue si une propriété d'Input ou de ressource n'est atteinte par
  aucun groupe, si une opération renvoie un corps vide, ou si une opération déclare un `output:` autre
  que `false` (réponse 204).
- **Un Presenter par ressource**, dans `Presenter/<sous-domaine>/`, méthode `toResource()`.

### Le schéma OpenAPI, comparé par le front à ses fixtures

`GET /api/docs.jsonopenapi` (dev et test seulement) décrit chaque réponse. Le front en garde une copie
et y compare ses fixtures : un champ renommé, retiré ou devenu facultatif s'y voit. Deux décorateurs de
`src/Infrastructure/ApiPlatform/JsonSchema/` le rendent fidèle, sans rien changer aux réponses :

- `AutoGroupSchemaFactory` applique les groupes d'`AutoGroup` : un schéma pour le détail
  (`<ShortName>-item`), un pour la liste (`<ShortName>-col`) ;
- `PhpDocPropertyMetadataFactory` lit le `@var` des propriétés `array` et marque `required` ce qui est
  toujours envoyé. Une propriété à `null` est absente de la réponse, donc jamais `required`.

Le `@var` d'une propriété `array` fait donc partie du contrat : `list<…>` ou `array{champ: type}`,
**jamais** `array<string, mixed>`. `OpenApiSchemaTest` échoue sinon.

### Décision : pas d'Output DTO pour les réponses (2026-12-02)

C'est le patron que recommande la documentation d'API Platform 4, **« DTO as a Resource »**
(*Using Data Transfer Objects*) : la classe marquée `#[ApiResource]` **est** le DTO, et devient le
contrat de l'API. Les *General Design Considerations* la décrivent comme un POPO qui porte la **forme
publique** de l'endpoint (approche *design-first*), sans lien avec la persistance, hydratée par un
**state provider** et lue par un **state processor**, et dont API Platform tire la documentation
OpenAPI. C'est déjà ce qui découple ici le contrat HTTP du modèle interne. Les `input:` / `output:` y
sont des options pour une opération qui s'écarte de cette forme. L'exemple de la doc (`GetCollection`
avec `output: BookCollection::class`) repose sur `stateOptions` et l'ObjectMapper vers une entité
Doctrine, ce qui ne correspond à aucun des deux services. Un Output n'est donc pas « la façon propre »
de contrôler ce qui sort : les groupes de la ressource le font, sans perdre ce que la ressource apporte.

Des Output DTO (`output:` sur chaque opération, un `*Output` par forme, plus aucun groupe) ont été en
place du commit `e64027d` au retour de ce modèle, puis abandonnés, ici comme dans `service_shop`, dont
le `src/Presentation/AGENTS.md` détaille l'essai. **Ne pas reproposer cette migration** sans répondre
d'abord à ces points :

- **Sécurité.** `#[ApiProperty(security)]` ne s'applique pas à un Output : un champ réservé aux admins
  passe dans le code des providers, une fois par opération.
- **IRI.** API Platform ne sait pas situer un Output : il lui donne une IRI aléatoire
  (`/.well-known/genid/…`), y compris dans `Location` après une création. Avec la ressource,
  `POST /users` renvoie `Location: /api/users/{id}`.
- **Une seule règle pour la pile PHP.** Dans le shop, un Output ne porte aucun `Cache-Tags` : Varnish
  ne purge plus ce qu'il sert. Ce service n'a plus de cache HTTP, mais le problème reviendrait avec un
  cache, et les deux services suivent la même règle.
- **L'OpenAPI précise des collections**, seul gain des Outputs, s'obtient sans eux : « Le schéma
  OpenAPI », ci-dessus.

---

## Uploads & fichiers (multipart)

Modèle de service_identity et du shop : `MultipartDecoder` (Infrastructure) décode le
`multipart/form-data`, `UploadedFileDenormalizer` remet l'`UploadedFile` dans l'Input, et le
Processor l'adapte en `FileInterface` par `Shared/Adapter/SymfonyFileAdapter` **avant** de dispatcher.
`UploadedFile` n'entre jamais dans Application ni Domain.

- **`FileInterface` est le seul Port admis en Presentation** (exception de
  `testPresentationTalksToApplicationThroughBuses`, `tests/Architecture/DependencyRule.php`) : c'est
  une forme de donnée portée par la Command, pas un service appelé. Les Commands restent scalaires,
  à cette exception près.
- L'Input ne vérifie que la présence du fichier : type, poids et dimensions relèvent du validateur
  Infrastructure (`SiteImageValidatorInterface`), qui relit le contenu au lieu de croire le
  `Content-Type` du client.
- Les fichiers vont dans le bucket S3 du service, jamais sur le disque (`docs/image_storage.md`).

---

## Tests Presentation

Suites : `pres.state.guestbook`, `pres.state.shared` ; API (exécutables si la stack Docker tourne, cf. `AGENTS.md` racine) : `api.guestbook`, `api.health`, `api.jwt`.

- `tests/Presentation/Api/BaseTest.php` est repris du shop, sur Doctrine ORM : tokens forgés avec la paire de test (`test.jwt_encoder`, pas de login), utilisateurs `user_admin`, `user_moder`, `user_member`, `user_member_1`. Pas de remise à zéro de la base : DAMA annule chaque test. Ne jamais le modifier pour faire passer un test API spécifique : ce helper est transverse.
- `api.jwt` vise le `DELETE` d'une signature, réservé à `ROLE_MODERATEUR` : chaque cas est tranché avant le Processor, sans toucher la base.
- Tests API : ne pas utiliser `ApiTestCase::findIriBy()` pour résoudre l'IRI d'une fixture quand les `ApiResource` Presentation sont séparées des entités Doctrine (`stateOptions: entityClass`). API Platform reçoit alors l'entité Doctrine, qui n'est pas une ressource exposée, et peut générer une IRI Skolem (`/.well-known/genid/...`). Résoudre l'entité avec `getInstance(...)`, asserter son type, puis construire l'IRI attendue depuis la route API réelle (`self::URL_API_OPE . '/' . $entity->getId()->toString()`). `findIriByHttp()` reste réservé aux cas où la valeur recherchée dépend réellement du rendu HTTP, notamment les champs traduits.

### Conventions de test (à suivre pour tout nouveau test)

Tout nouveau test de State **doit** reproduire les conventions ci-dessous (modèles : `tests/Presentation/Unit/State/` de service_identity et du shop). Ne pas réinventer un autre style.

- **Test unitaire pur** : `final class …Test extends PHPUnit\Framework\TestCase` (pas de `KernelTestCase`/conteneur). Namespace = miroir de `src/` (cf. règle d'arborescence ci-dessous).
- **Doubles** :
  - **Mocker** les Buses (`CommandBusInterface`, `QueryBusInterface`) et l'`Operation`.
  - **Instancier les vrais `Presenter`** (ne **pas** les mocker) : ils font partie du comportement à vérifier.
  - `Security` mocké/stub ; pour les endpoints `/me`, son `getUser()` rend l'utilisateur du scénario (modèle : `MemberProfileProcessorTest`).
  - `createMock(...)` quand on pose des attentes ; `createStub(...)` sur les chemins négatifs où le collaborateur ne doit pas être sollicité.
  - Verrou systématique dans `setUp()` : `$this->operation->expects($this->never())->method('getName');`.
- **Assertions sur le dispatch** : via `willReturnCallback`, vérifier dans la closure (1) `assertInstanceOf(…Command|…Query::class, $arg)`, (2) l'égalité des Value Objects avec `->equals(…)` (jamais `assertSame` sur deux VOs), (3) `assertSame` sur les scalaires. Quand un même Bus reçoit plusieurs messages (ex. une lecture préalable, puis la requête métier), brancher sur `instanceof` et `exactly(N)`.
- **Cas couverts par State** : au minimum le **chemin nominal** (résultat = bonne `Resource` + champs clés mappés) **et** chaque **chemin d'erreur** levant `LogicException(PresentationErrorCode::INVALID_INPUT->value)` (`expectException` + `expectExceptionMessage`). Sur les chemins d'erreur, asserter que les Buses **ne sont pas** appelés (`expects($this->never())->method('dispatch')`).
- **Garde d'`uriVariable` identifiante** : valider l'identifiant brut avec `!is_string($raw) || '' === $raw` (rejette à la fois le non-string **et** la chaîne vide), puis le réutiliser pour construire le VO. Tester les **deux** rejets : variable absente (`[]` → `null`) et chaîne vide (`['id' => '']`). Ne pas se contenter d'un seul `!is_string(...)`, qui laisse passer `''`.
- **Données de test** : UUID littéraux fixes et lisibles ; construire les modèles Domain via `reconstitute(...)` (arguments nommés) et les read models via leur constructeur (arguments nommés). Factoriser la création d'un agrégat dans une méthode privée `create…()` du test (cf. `createSignature`, `createPartner`).
- **Retour `void`** (Delete/Clear) : appeler `process(...)` sans capturer le retour ni `assertNull` (PHPStan rejette `assertNull` sur `void`) ; la couverture vient des attentes sur les mocks (`expects(...)`) et des assertions dans les callbacks. Pour un Processor retournant `?object`, en revanche, `assertNull($result)` reste valide.

### Couverture garantie (garde-fou)

La présence d'un test par **State** (Provider/Processor API Platform) est **vérifiée automatiquement** :
`StateTestCoverageTest` (suite `pres.state.shared`) scanne `src/Presentation/**/State` et casse le build
dès qu'un Provider/Processor est livré sans test.

- Tout nouveau Provider/Processor doit donc être accompagné de son test, sinon `pres.state.shared` échoue.
- Les **Presenters ne sont pas garde-fous** : ils sont exercés indirectement par les tests des States qui les consomment.
- L'arborescence des tests **reflète `src/`**, en remontant le segment `State` :
  `src/<Context>/State/<rest>/<Name>.php` → `tests/Unit/State/<Context>/<rest>/<Name>Test.php`
  (ex. `Guestbook/State/SignaturePostProcessor` → `State/Guestbook/SignaturePostProcessorTest`).
- Le code pas encore branché peut être listé dans `StateTestCoverageTest::EXCLUDED` (FQCN + commentaire) ;
  **retirer l'entrée dès qu'il est implémenté**.

---

## Checklist Presentation

- [ ] Aucune dépendance vers les repos / services de `src/Infrastructure/`.
- [ ] Communication avec Application **uniquement** via `CommandBusInterface` / `QueryBusInterface`.
- [ ] Input HTTP → Input DTO → Command/Query — pas de Domain direct dans les endpoints.
- [ ] Output Application/Domain → Presenter → Resource API ; pas d'autre `output:` que `false`.
- [ ] Chaque propriété exposée porte un groupe `{short}:read` / `{short}:write`, jamais un groupe au nom d'une opération (`AutoGroupCoverageTest`).
- [ ] Chaque State (Provider/Processor) a son test (garde-fou `StateTestCoverageTest`, suite `pres.state.shared`), conforme aux **conventions de test** (Buses mockés, Resolver/Presenter réels, chemins nominal + erreur).
- [ ] Validation & sécurité gérées ici, pas dans Application/Infra.
