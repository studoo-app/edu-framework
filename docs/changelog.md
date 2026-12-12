# CHANGELOG

**Présentation des versions du framework Edu Framework**

## v2.21.0 - 12/12/2026

**features**

- [#225](https://github.com/studoo-app/edu-framework/pull/225) Master / slave pour MySQL, MariaDB et PostgreSQL : nouvelle méthode `DatabaseService::getReadConnect()`, une connexion de lecture vers un serveur slave configuré avec `DB_SLAVE_HOST`, `DB_SLAVE_SOCKET`, `DB_SLAVE_USER`, `DB_SLAVE_PASSWORD` et `DB_SLAVE_NAME` (une variable vide reprend la valeur du master). `getConnect()` ne change pas et reste sur le master. `getReadConnect()` retourne le master si aucun slave n'est configuré, pendant une transaction ouverte, avec SQLite, ou si le slave est injoignable (délai de connexion de 2 secondes, erreur écrite dans les logs PHP, une seule tentative par requête). La connexion au slave est ouverte à la première lecture
- `make:entity` : le repository généré lit avec `getReadConnect()` (même comportement sans slave)
- Barre de debug : chaque requête SQL enregistre le serveur qui l'a exécutée (`master` ou `slave`) ; la vue SQL affiche un badge **Lu sur le slave** et l'API `/edu-sql-logs` retourne un champ `server`. L'analyse EXPLAIN est faite sur le serveur qui a exécuté la requête
- Page Environnement : la stack de la base de données indique l'adresse, l'utilisateur, la version et l'état du slave (connecté, ou injoignable avec les lectures sur le master)

**maintenance**

- Nouvelles classes `DatabaseServer` (paramètres de connexion du master et du slave, DSN MySQL et PostgreSQL) et `DatabaseReplicaInterface` ; les pilotes MySQL, MariaDB et PostgreSQL n'ont plus de code en double entre master et slave
- Base des logs : nouvelle colonne `server` dans `serv_sql_logs`, ajoutée automatiquement aux bases existantes
- Tests : nouveau `DatabaseReplicaTest`, tests du serveur enregistré et du slave dans la page Environnement
- Rétro-compatible avec la v2.20 : aucune nouvelle dépendance, `DatabaseInterface` et `getConnect()` ne changent pas, rien ne change sans `DB_SLAVE_HOST`

**documentation**

- mise à jour de [DatabaseService : La gestion des données](build/dataservice.md) : nouvelle section [Lire sur un serveur slave](build/dataservice.md#lire-sur-un-serveur-slave-master-slave), avec l'ajout d'un slave MariaDB répliqué dans Docker (`compose.override.yaml`, réplication GTID, utilisateur en lecture seule)
- mise à jour de [La barre de debug et le profiler](build/debug-bar.md) (serveur des requêtes SQL, EXPLAIN sur le slave, slave dans la page Environnement), de [La commande bin/edu](installation/command-edu.md) (repository de `make:entity`) et des [Fonctionnalités](features.md)
- [#226](https://github.com/studoo-app/edu-framework/pull/226) [Envoyer des e-mails avec Mailpit](build/mail-mailpit.md) : nouvelles captures d'écran

## v2.20.1 - 03/12/2026

**bug Fixes**

- [#223](https://github.com/studoo-app/edu-framework/pull/223) Barre de debug : `TwigCore::render()` n'ajoute plus la barre de debug à ce qu'il génère. En mode dev, tout rendu Twig recevait la barre, y compris le corps d'un e-mail (CSS, JavaScript et liens vers le profiler : le mail de test passait de 1,7 Ko à 32 Ko), et chaque appel à `render()` d'une requête ajoutait sa propre barre. La barre est désormais ajoutée une seule fois par requête par le noyau (`LoadCouchCore`), juste avant le `</body>` de la réponse envoyée au navigateur (nouvelle méthode `studooBarreDebug::inject()`), et ses mesures (temps, mémoire, SQL) couvrent tout le travail du controller. Une réponse sans `</body>` n'a plus de barre
- [#222](https://github.com/studoo-app/edu-framework/pull/222) Profiler : `LogsService::getCodeProfile()` et `LogsService::getSqlQuery()` libèrent le curseur SQLite une fois la ligne lue. Avec Xdebug en mode `develop`, l'ouverture d'un profil corrompu gardait un verrou de lecture sur la base des logs, et les écritures suivantes échouaient avec `database is locked`

**maintenance**

- Tests : nouveau `TwigCoreTest` et tests de `studooBarreDebug::inject()` ; `CodeProfileLoggerTest` n'échoue plus en local avec `database is locked`
- Rétro-compatible avec la v2.20 : aucune nouvelle dépendance

**documentation**

- new [Envoyer des e-mails avec Mailpit](build/mail-mailpit.md) : le protocole SMTP (trajet d'un mail, dialogue SMTP, ports) et la place de Mailpit, un `MailService` basé sur Symfony Mailer, envoi au format texte, HTML et HTML avec la couche vue Twig, formulaire de contact, lecture des mails dans Mailpit, pièce jointe, erreurs fréquentes et production, avec des schémas Mermaid et des captures
- mise à jour de [La barre de debug et le profiler](build/debug-bar.md) : la barre est ajoutée à la page envoyée au navigateur, jamais à un rendu Twig comme le corps d'un e-mail

## v2.20.0 - 02/12/2026

**features**

- [#220](https://github.com/studoo-app/edu-framework/pull/220) Page **Environnement** de la barre de debug (`/_debug/env`, mode dev uniquement) : schéma des stacks techniques et de leurs relations (navigateur, serveur web FrankenPHP / Caddy ou serveur PHP intégré, application PHP, base de données, cache, MongoDB, mail SMTP, base des logs) avec le protocole et le port de chaque connexion, l'état de chaque service (joignable, injoignable, non utilisé) et ses outils d'administration (phpMyAdmin, DbGate, Redis Insight, Mongo Express, Mailpit, profiler)
- Page Environnement : version de chaque stack lue sur le serveur lui-même (MariaDB / MySQL / PostgreSQL / SQLite, Redis, MongoDB, Mailpit, FrankenPHP et Caddy), extensions PHP et paquets Composer installés
- Page Environnement : variables d'environnement regroupées comme dans le `.env`, avec la description du `.env.example`, la valeur lue par l'application et sa source (environnement du processus / Docker > `.env.local` > `.env`, ou déduite de `DATABASE_URL` / `REDIS_URL`) ; les valeurs remplacées sont barrées. Les secrets (mots de passe, clés, jetons, mot de passe d'une URL) ne sont jamais affichés
- Barre de debug : le badge de l'environnement (`DEV`) ouvre la page Environnement ; nouvelle entrée **Environnement** dans la barre latérale du profiler

**maintenance**

- La barre de debug n'est plus injectée sur les routes `/_debug/*` (jusqu'ici seul `/_debug/profiler` était exclu)
- La route `/_debug/env` est enregistrée en mode dev même sans l'extension `pdo_sqlite`
- [#218](https://github.com/studoo-app/edu-framework/pull/218) En-tête de `DatabasePgsql` en docblock (alerte Codacy)
- Rétro-compatible avec la v2.19 : aucune nouvelle dépendance

**documentation**

- mise à jour de [La barre de debug et le profiler](build/debug-bar.md) : nouvelle section [La page Environnement](build/debug-bar.md#la-page-environnement)

## v2.19.0 - 01/12/2026

**features**

- [#215](https://github.com/studoo-app/edu-framework/pull/215) Driver PostgreSQL `DatabasePgsql` : `DatabaseService` se connecte désormais à PostgreSQL avec `DB_TYPE=pgsql` (et avec une `DATABASE_URL` `postgres://` / `postgresql://`, déjà traduite par `ConfigCore`). Nécessite l'extension PHP `pdo_pgsql` ; le port est facultatif (`DB_SOCKET` vide => 5432). Les requêtes sont tracées dans la barre de debug en mode dev, comme pour MySQL et MariaDB. Jusqu'ici `DB_TYPE=pgsql` levait `ErrorDatabaseNotExistException`
- Profiler : libellé PostgreSQL pour le moteur de base de données (l'analyse EXPLAIN reste limitée à MySQL, MariaDB et SQLite)

**maintenance**

- CI : service PostgreSQL 17 et extensions `pdo_pgsql` / `pdo_mysql` pour exécuter les tests d'intégration de `DatabasePgsql` (`EDU_TEST_PGSQL_*`, ignorés sans serveur)
- Rétro-compatible avec la v2.18 : aucune nouvelle dépendance, les drivers MySQL, MariaDB et SQLite sont inchangés

**documentation**

- nouvelle page [Lancer les tests automatiquement avec GitHub Actions (CI)](build/integration-continue.md) : partie débutant (workflow des tests unitaires sur SQLite, pull request en échec, protection de `main`, matrice PHP, couverture, badge) et partie avancée (base de test configurable avec les variables `TEST_*`, conteneurs de service MariaDB, PostgreSQL, Redis et MongoDB)
- mise à jour de [DatabaseService - La gestion des données](build/dataservice.md), [Construire le CRUD](build/dataservice-select.md), [Construire](build/index.md), [Les fonctionnalités](features.md) (PostgreSQL) et [Tester son application (tests unitaires)](build/tests-unitaires.md) (lien vers la page CI)

## v2.18.0 - 30/11/2026

**features**

- [#211](https://github.com/studoo-app/edu-framework/pull/211) `make:entity` : nouveau type de champ `date` (option `--fields` et mode interactif), généré en objet `DateTime` dans l'entité (propriété, paramètre du constructeur, getter et setter) et hydraté avec `new DateTime(...)` dans le repository. L'import `use DateTime;` n'est ajouté que si l'entité possède un champ date
- [#213](https://github.com/studoo-app/edu-framework/pull/213) Profiler, onglet **Code** : zoom horizontal du flamegraph (modes Flamegraph, Chronologique et Comparer) avec les boutons **−** / **+** ou Ctrl/⌘ + molette (pincement du pavé tactile), centré sur le curseur. Le graphe élargi défile horizontalement (barre de défilement toujours visible, axe du temps synchronisé) et le nom des rectangles qui débordent à gauche reste affiché ; un clic sur une fonction ou **Réinitialiser le zoom** revient à la largeur de l'écran

**maintenance**

- [#210](https://github.com/studoo-app/edu-framework/pull/210) `MongoService`, `MongoCollector`, `MongoCommandSubscriber` et `check:config` : corrections des alertes Codacy et DeepSource (conditions, tableaux sur plusieurs lignes, messages d'erreur en constantes)
- `composer.lock` : dépendances en versions stables au lieu de branches de développement (`vlucas/phpdotenv` v5.8.0, `nette/utils` v4.1.6, `psr/log` 3.0.2, `phpstan/phpdoc-parser` 2.4.1, `graham-campbell/result-type` v1.2.0) et PHPUnit 13.4.7
- Rétro-compatible avec la v2.17 : aucune nouvelle dépendance, les types de champs existants de `make:entity` sont générés à l'identique

**documentation**

- mise à jour de [La commande bin/edu](installation/command-edu.md) (type `date` de `make:entity`) et [La barre de debug et le profiler](build/debug-bar.md) (zoom horizontal du flamegraph)

## v2.17.0 - 28/11/2026

**features**

- Base de documents MongoDB `MongoService` : `getCollection()`, `getDatabase()` et `getClient()` avec la bibliothèque officielle [mongodb/mongodb](https://www.mongodb.com/docs/php-library/current/), à côté de la base SQL. Configuration par `MONGODB_URI` (nom utilisé par FrankenDeploy et Symfony) et `MONGODB_DB` (sinon la base de `MONGODB_URI`, sinon `app_db`). La connexion est ouverte à la première commande, avec des délais de connexion et de choix du serveur de 2 secondes
- MongoDB nécessite l'extension PHP `mongodb`, installée dans l'image Docker : avec le serveur local (`php bin/edu start`), une erreur explicite indique que MongoDB est utilisable uniquement dans Docker, et `start` affiche un avertissement quand `MONGODB_URI` est définie
- Barre de debug : nouveau bloc **MongoDB** (commandes envoyées au serveur, documents lus ou écrits, erreurs, temps et détail des commandes ; orange si une commande échoue) et base, serveur sans mot de passe et lien vers Mongo Express dans le panneau du bloc DEV
- `check:config` : nouvelle section **MongoDB check** (extension, bibliothèque, base, serveur joignable et version)
- Docker : extension `mongodb` dans le `Dockerfile`, nouveaux services `mongo` (MongoDB 8) et `mongo-express` dans `compose.yaml` (optionnels : l'application n'en dépend pas)
- `make:deploy` : le fichier `frankendeploy.yaml` généré déclare l'extension `mongodb` et une section `mongodb` désactivée (serveur géré par FrankenDeploy ou `MONGODB_URI` externe)

**maintenance**

- Nouvelles classes `Core\Mongo` : `MongoService`, `MongoCommandSubscriber` (écoute des commandes du pilote, mode dev uniquement) et `MongoCollector` ; nouvelle exception `ErrorMongoException`
- `mongodb/mongodb` est seulement suggérée (`suggest`) : elle exige l'extension `mongodb`, un `composer update` sans l'extension n'échoue donc jamais
- CI : service MongoDB, extension et bibliothèque `mongodb` pour exécuter les tests d'intégration de `MongoService` (`EDU_TEST_MONGODB_URI`, ignorés sans serveur)
- Rétro-compatible avec la v2.16 : aucune nouvelle dépendance obligatoire, aucune connexion à MongoDB tant que le code n'utilise pas `MongoService`

**documentation**

- nouveau tutoriel [Stocker des documents avec MongoDB](build/mongodb.md) : les villes et leurs monuments dans des documents, `ville:import` par upsert, `$push`, Mongo Express et `mongosh`, filtres, opérateurs, index, une agrégation et le comparatif SQL / cache Redis / MongoDB
- nouvelle page [Migrer de la version 2.16 à la version 2.17](migrate/migration-2_16-2_17.md)
- mise à jour de [La barre de debug et le profiler](build/debug-bar.md), [Déployer avec FrankenDeploy](deploy/index.md), [Construire](build/index.md) et [Les fonctionnalités](features.md)

## v2.16.0 - 16/11/2026

**features**

- [#206](https://github.com/studoo-app/edu-framework/pull/206) Cache applicatif `CacheService` : `CacheService::getCache()` retourne le cache choisi par `CACHE_DRIVER` (`redis`, `file` ou `none`) avec `get()`, `set()`, `has()`, `delete()`, `clear()` et `remember()`. Les valeurs sont stockées en JSON (lisible dans Redis Insight ou dans le fichier du cache), avec une durée de vie par défaut `CACHE_TTL` et un préfixe de clés `CACHE_PREFIX` (`edu:`). Le cache est créé à sa première utilisation : une page qui ne l'utilise pas n'ouvre aucune connexion
- Driver Redis avec le client [Predis](https://github.com/predis/predis) (en PHP, aucune extension requise) : `CacheService::getRedis()` donne accès à toutes les commandes Redis (`RENAME`, hash...) avec le même préfixe ; `clear()` ne supprime que les clés du préfixe (`SCAN`, jamais `FLUSHDB`). Un serveur injoignable lève une erreur explicite en mode dev et se comporte comme un cache vide en production
- Prise en charge de `REDIS_URL` (`redis://` et `rediss://`, format FrankenDeploy / Symfony) : les variables `REDIS_*` manquantes en sont déduites
- Barre de debug : nouveau bloc **Cache** (lectures trouvées et absentes, écritures, temps et détail des opérations ; vert si toutes les lectures sont trouvées, orange sinon) et driver du cache, serveur Redis et lien vers Redis Insight dans le panneau du bloc DEV
- `cache:clear` vide aussi le cache applicatif ; nouvelles options `--app-only` et `--files-only`
- `check:config` affiche le driver du cache et vérifie la connexion au serveur Redis
- Docker : nouveaux services `redis` (Redis 8) et `redisinsight` dans `compose.yaml` (optionnels : l'application n'en dépend pas)

**maintenance**

- Nouvelles classes `Core\Cache` : `CacheInterface`, `AbstractCache`, `RedisCache`, `FileCache`, `NullCache`, `TraceableCache`, `CacheCollector`, `CacheFactory`, `CacheService` et `JsonPayload` (conversion des valeurs en JSON) ; nouvelle exception `ErrorCacheException`
- Nouvelle dépendance `predis/predis` ^3.7
- CI : service Redis pour exécuter les tests de `RedisCache` (`EDU_TEST_REDIS_HOST` / `EDU_TEST_REDIS_PORT`, ignorés sans serveur)
- `make:deploy` : le fichier `frankendeploy.yaml` généré explique les options du cache en production (FrankenDeploy ne fournit pas de serveur Redis)
- Rétro-compatible avec la v2.15 : sans configuration, le cache utilise des fichiers ; une `REDIS_URL` d'un autre format est ignorée et une `REDIS_URL` mal formée n'est signalée qu'avec le driver `redis`
- Commentaires d'en-tête de `bin/edu` et `public/index.php` uniformisés (bannière Edu-Framework)
- `composer.json` : mise à jour de l'email de l'auteur Benoit Foujols

**documentation**

- nouveau tutoriel [Mettre des données en cache avec Redis](build/cache-redis.md) : un batch de synchro `ville:sync` écrit par les étudiants, une page servie depuis le cache sans requête SQL, Redis Insight et `redis-cli`, la fraîcheur des données (cron, write-through, `remember()`), `RENAME` atomique et hash
- nouvelle page [Migrer de la version 2.15 à la version 2.16](migrate/migration-2_15-2_16.md)
- mise à jour de [La barre de debug et le profiler](build/debug-bar.md), [Construire](build/index.md) et [Les fonctionnalités](features.md)

## v2.15.0 - 12/11/2026

**features**

- [#201](https://github.com/studoo-app/edu-framework/pull/201) Analyse EXPLAIN des requêtes SQL dans le profiler : un bouton **Analyser le plan (EXPLAIN)** sur chaque requête de la vue SQL ouvre `/_debug/profiler#explain/{token}/{id}`. Elle affiche des axes d'amélioration (index manquant sur une jointure ou un filtre, tri ou table temporaire sans index, sous-requête corrélée, fonction sur une colonne, `LIKE '%…'`, requête N+1, `SELECT *`...) classés par niveau, avec les instructions `CREATE INDEX` à copier, le plan brut annoté, les index de chaque table et un aide-mémoire pour lire le plan
- Modes EXPLAIN (plan estimé) et EXPLAIN ANALYZE (exécution réelle) : arbre `EXPLAIN ANALYZE` de MySQL 8, `ANALYZE` de MariaDB, exécution chronométrée avec SQLite. ANALYZE est réservé aux requêtes `SELECT` et s'exécute dans une transaction annulée
- Les valeurs des paramètres liés (`execute([...])`, `bindValue()`, `bindParam()`) sont enregistrées avec chaque requête SQL, pour la rejouer ; elles sont modifiables dans la vue pour comparer les plans

**maintenance**

- Nouvel endpoint interne `/edu-sql-explain` (mode dev uniquement) : il n'analyse qu'une requête enregistrée par le profiler, désignée par son identifiant, jamais un texte SQL
- Nouvelles classes `SqlQueryInspector`, `SqlExplainer` et `SqlExplainAdvisor` (`Core\Profiler\Sql`)
- Nouvelle colonne `params` dans la table `serv_sql_logs`, ajoutée automatiquement à une base des logs existante ; nouvelle méthode `LogsService::getSqlQuery()` ; `/edu-sql-logs` retourne `has_params` pour chaque requête

**documentation**

- mise à jour de [La barre de debug et le profiler](build/debug-bar.md) (nouvelle section « Analyser une requête SQL (EXPLAIN) » et API d'analyse EXPLAIN)

## v2.14.0 - 11/11/2026

**features**

- [#200](https://github.com/studoo-app/edu-framework/pull/200) `php bin/edu routes:list` affiche une nouvelle colonne **Source** : `routes.yaml` ou `#[Route]` selon l'endroit où la route est déclarée

**maintenance**

- Nouvelle méthode `FastRouteCore::declaredRouteSources()` : source de chaque route déclarée, dans l'ordre de `declaredRoutes()` (`FastRouteCore::SOURCE_YAML`, `SOURCE_ATTRIBUTE` ou `SOURCE_CODE` pour une route ajoutée avec `addRoute()`)

**documentation**

- mise à jour de [La commande bin/edu](installation/command-edu.md) (colonne Source de `routes:list`)

## v2.13.0 - 11/11/2026

**features**

- [#198](https://github.com/studoo-app/edu-framework/issues/198) Routes déclarées avec des attributs PHP : `#[Route('/hello/{name}', methods: ['GET', 'POST'], name: 'hello_name')]` sur une méthode de controller et `#[RouteGroup('/admin', namePrefix: 'admin_')]` sur la classe (attributs de `studoo/edu-route`). Les controllers de `app/Controller` (sous-dossiers compris) sont lus à chaque requête, après `app/Config/routes.yaml` : les deux modes fonctionnent ensemble et `routes.yaml` devient facultatif dès qu'un controller déclare une route
- `getNameToPath()` (Twig et classe `Route`) génère l'URL de toutes les routes nommées, de `routes.yaml` comme des attributs : il s'appuie sur les routes déclarées au moteur de routage au lieu de relire `routes.yaml`
- `php bin/edu routes:list` liste aussi les routes déclarées par attributs

**maintenance**

- `FastRouteCore::loadRoutes()` charge `routes.yaml` puis les attributs (utilisée par `LoadCouchCore` et `routes:list`) ; `FastRouteCore::loadRouteAttributes()` et `FastRouteCore::findAttributeControllers()` sont publiques
- Nouvelles clés de configuration facultatives `controller_path` (défaut : `app/Controller/` sous `base_path`) et `controller_namespace` (défaut : `Controller\`)
- `Route::getRouteInfo()` ne renvoie que les routes nommées (clé, `uri`, `controller`, `httpMethod`, `uri_parse`) ; `Route::loadRoute()` renvoie toujours le contenu brut de `routes.yaml`

**documentation**

- nouvelle page [Déclarer une route avec #[Route]](build/route-attribute.md) ; update [Construire une page](build/controller-edu.md), [Route](build/route.md) et [La commande bin/edu](installation/command-edu.md)

## v2.12.0 - 07/11/2026

**features**

- [#197](https://github.com/studoo-app/edu-framework/pull/197) Nouvelle commande `php bin/edu routes:list` : liste les routes de `app/Config/routes.yaml` (méthode, URI, contrôleur, nom), une ligne par méthode HTTP ; l'option `--method` filtre sur une méthode HTTP

**maintenance**

- Routage : `studoo/edu-route` passe en `^1.1` (liste des routes déclarées). Le nom de la route (clé de `routes.yaml`) est désormais transmis au moteur de routage ; `FastRouteCore::addRoute()` accepte un quatrième paramètre optionnel `$name` et `FastRouteCore::declaredRoutes()` renvoie les routes déclarées

**documentation**

- update [La commande bin/edu](installation/command-edu.md) : commande `routes:list`

## v2.11.0 - 06/11/2026

**maintenance**

- [#187](https://github.com/studoo-app/edu-framework/pull/187) Routage : le framework utilise [`studoo/edu-route`](https://github.com/studoo-app/eduRoute) (`^1.0`), fork modernisé pour PHP 8.4 de `nikic/fast-route`, dont aucune version n'a été publiée depuis la 1.3.0 de 2018. **Aucun changement pour les applications** : le format de `app/Config/routes.yaml`, la syntaxe des URI (`/user/{id:\d+}[/{name}]`), les méthodes HTTP (la casse est conservée : une route `[get]` ne répond pas à une requête `GET`), les pages 404 et 405, les variables de route (`$request->get('id')`) et `getNameToPath()` fonctionnent comme avant
- Dépendances : `studoo/edu-route` remplace `nikic/fast-route` et ajoute `psr/http-message` et `psr/simple-cache` ; il prend en charge PHP 8.4 et 8.5
- Code qui utilise directement le moteur de routage :
    - `FastRouteCore::getDispatcher()` renvoie un `Studoo\EduRoute\Dispatcher` (au lieu de `FastRoute\Dispatcher`) ; son `dispatch()` renvoie un objet `Matched`, `MethodNotAllowed` ou `NotMatched` (propriétés `handler`, `variables`, `allowedMethods`) au lieu d'un tableau : l'accès `$result[0]` fonctionne encore mais est déprécié, utilisez `instanceof`
    - une route invalide (route en double, paramètre répété, groupe capturant) lève `Studoo\EduRoute\BadRouteException` au lieu de `FastRoute\BadRouteException`, avec le même message ; `Route::getNameToPath()` la lève aussi pour une URI invalide. Elle est différente de `Studoo\EduFramework\Core\Exception\BadRouteException` (route inconnue, paramètre manquant), qui ne change pas

**bug Fixes**

- `routes.yaml` : une route mal décrite (clé `uri`, `controller` ou `httpMethod` absente, liste à la place d'un texte) lève une `ErrorConfigException` qui nomme la route (`La route <hello> du fichier routes.yaml est invalide : la clé 'controller' est absente…`, affiché en mode `dev`) au lieu d'une erreur PHP
- `routes.yaml` : une valeur vide (`~` ou tiret orphelin) dans la liste `httpMethod` n'émet plus d'avertissement de dépréciation sous PHP 8.5

**documentation**

- update [Construire une page](build/controller-edu.md) : les trois clés d'une route

## v2.10.1 - 06/11/2026

**bug Fixes**

- Template `base.html.twig` (application et template interne du framework) : le bloc s'appelait `titre` alors que les pages définissent `{% block title %}`, la balise `<title>` restait vide. Le bloc est renommé `title` (même correction dans `studoo/edu-framework-skeleton`)

**maintenance**

- Tests : ajout de tests d'exemple sur les controllers de l'application (`tests/App/Controller`) et mise à jour des empreintes HTML de `FastRouteCoreTest`

**documentation**

- new [Tester son application (tests unitaires)](build/tests-unitaires.md) : démarche, installation et configuration de PHPUnit, tests d'une entité, d'un repository sur une base SQLite de test et d'un controller, DataProvider, erreurs fréquentes et exercices
- update [L'arborescence](build/arborescence.md) : dossier `tests` et fichier `phpunit.xml`

## v2.10.0 - 06/11/2026

**new features**

- Profiler : la page descriptif d'une requête affiche les **variables GET, POST et de session** sous forme de tableaux. `HttpRequestLogger` enregistre `$_GET` et `$_POST` en début de requête et `$_SESSION` en fin de requête (clés `get`, `post` et `session` du log). Les variables sensibles (nom contenant `pass`, `pwd`, `secret`, `mot_de_passe` ou `mdp`) sont masquées, et les objets en session sont enregistrés avec toutes leurs propriétés et une clé `__class`
- Vue **Logs** : les variables GET / POST / session du contexte sont affichées en JSON

**bug Fixes**

- [#174](https://github.com/studoo-app/edu-framework/issues/174) Dépendances Symfony : `symfony/yaml`, `symfony/console`, `symfony/filesystem` et `symfony/process` passent en **7.4 LTS stable** (`^7.4`) au lieu de branches `x-dev`. `composer.json` active `prefer-stable` pour ne plus résoudre de branches de développement quand une version stable existe
- Console `bin/edu` : `Application::add()`, déprécié en Symfony 7.4, est remplacé par `addCommand()`
- Profiler : une erreur pendant l'enregistrement de la session ne peut plus faire échouer la requête

**maintenance**

- Tests : migration de PHPUnit 9 vers **PHPUnit 13** (`phpunit/phpunit: ^13`) et de `phpunit.xml` vers le schéma 13.4 (la section `<coverage><include>` devient `<source><include>`)
- Tests : `HttpErrorControllerTest` remet le code de réponse HTTP à 200 après chaque test, pour ne plus fausser `HttpRequestLoggerTest` selon l'ordre d'exécution

**documentation**

- update [La barre de debug et le profiler](build/debug-bar.md) : description des clés `get`, `post` et `session` du log d'une requête

## v2.9.1 - 05/11/2026

**bug Fixes**

- Correction du package symfony/filesystem[7.2.x-dev]

## v2.9.0 - 21/10/2026

**new features**

- Profiler : **flamegraph intégré** à l'onglet **Code**, sans fichier à télécharger. Trois vues s'ajoutent au tableau des fonctions : **Flamegraph** (appels regroupés, le plus coûteux à gauche, `#code/{token}/flame`), **Chronologique** (ordre des appels avec axe du temps, `#code/{token}/time`) et **Comparer** (flamegraph différentiel de deux requêtes profilées, en rouge ce qui est plus lent et en bleu ce qui est plus rapide, `#code/{token}/diff/{autre}`). Les couleurs indiquent l'origine du code (`app` / `framework` / `vendor`). On peut zoomer d'un clic, remonter par le chemin d'appels ou avec Échap, rechercher une fonction (avec le temps total trouvé), afficher une infobulle et le détail de la fonction, avec un lien vers ses appelants et ses appelés. Les appels de moins de 0,1 % sont regroupés dans « … (autres) »
- Barre de debug : **mini-flamegraph** dans le panneau du bloc **Code** ; un clic l'ouvre en grand dans le profiler
- Endpoint `GET /edu-code-profile` : nouveau `format=flame` avec les paramètres `order` (`heavy` / `time`), `compare` (token de référence), `min` (élagage) et `depth` (profondeur) ; nouvelles méthodes `CodeProfileAggregator::flameTree()` et `CodeProfileAggregator::diffTree()`
- Déploiement sur un serveur Debian / Ubuntu avec [FrankenDeploy](https://yoanbernabeu.github.io/frankendeploy/) : nouvelle commande `php bin/edu make:deploy` qui génère le fichier `frankendeploy.yaml` (options `--domain`, `--name`, `--database=mariadb|mysql|sqlite|none`, `--force`) avec les dossiers partagés entre les déploiements (`.env.local`, `var/logs`, `var/sessions`, `var/sqlite`, `public/upload`)
- `Dockerfile` multi-stage : `frankenphp_base` (socle commun), `frankenphp_prod` (image de production : HTTP sur le port 8080, utilisateur non-root `app`, `php.ini-production`, OPcache sans revalidation, sessions dans `var/sessions`, sans Excimer ni dépendances de dev, healthcheck) et `frankenphp_dev` (image de développement, ciblée explicitement par `compose.yaml`). Nouveau script `docker-entrypoint.sh` qui attend la base de données avant de démarrer FrankenPHP
- Variables d'environnement : nouvelle méthode `ConfigCore::loadEnv()` utilisée par l'application et par `bin/edu`. Les fichiers `.env` et `.env.local` sont optionnels (le `.env.local` est prioritaire sur le `.env`), les variables de l'environnement du processus (Docker) sont prioritaires et lues par `ConfigCore::getEnv()` / `existEnv()` même lorsque `variables_order` ne contient pas `E` (cas de `php.ini-production`). Si `DATABASE_URL` est définie (`mysql://user:pass@host:3306/db`), les variables `DB_*` manquantes en sont déduites ; une `DATABASE_URL` MySQL / MariaDB / PostgreSQL mal formée (Exemple: mot de passe contenant `#` non encodé) lève une `ErrorConfigException` explicite

**bug Fixes**

- `ConfigCore::getEnv()` ne lève plus d'avertissement pour une variable absente (retourne une chaîne vide)
- `bin/edu` démarre sans fichier `.env`
- Tests : `APP_ENV` hérité du shell ou du conteneur de développement n'influence plus les tests (`tests/bootstrap.php`)

**documentation**

- update [La barre de debug et le profiler](build/debug-bar.md) : nouvelles sections « Le flamegraph intégré » et « Comparer deux requêtes » (avec captures d'écran), mini-flamegraph de la barre de debug, paramètres `format=flame`, `order`, `compare`, `min` et `depth` de l'API
- new [Migrer de la version 2.8 à la version 2.9](migrate/migration-2_8-2_9.md) : mise à jour du framework, fichiers Docker (`Dockerfile` multi-stage, `docker-entrypoint.sh`, `.dockerignore`, `target` dans `compose.yaml`), `.gitignore` (`.env.local`, `composer.lock`), `.gitattributes` pour les scripts shell, changements du chargement des variables d'environnement
- new [Déployer son application](deploy/index.md) : préparation du serveur, `make:deploy`, variables d'environnement, déploiement, import de la base, dossiers partagés, commandes du quotidien, image de production
- update [La commande bin/edu](installation/command-edu.md) : commande `make:deploy`
- update [L'application dans Docker](installation/docker.md) : lien vers l'image de production

## v2.8.0 - 20/10/2026

**new features**

- Profiler de code dans la barre de debug : le temps passé dans chaque fonction PHP d'une requête HTTP est mesuré par l'extension [Excimer](https://www.mediawiki.org/wiki/Excimer) (profiler par échantillonnage toutes les 0,1 ms, compatible FrankenPHP en mode classique et worker). Le profilage est **à la demande** (`EDU_PROFILER=trigger` par défaut) : le nouveau bloc **Code** de la barre de debug pose le cookie `edu_profile=1` (ou paramètre `?_profile=1`) et reste actif jusqu'au clic sur **Désactiver** ; `EDU_PROFILER=on` profile chaque requête, `off` désactive le profiler. Le profil est rattaché au token de la requête et stocké compressé dans la table `serv_code_profiles` (`EDU_PROFILER_KEEP` profils conservés, 50 par défaut). Le bloc affiche le temps profilé et le top 3 des fonctions ; le nouvel onglet **Code** du profiler (`/_debug/profiler#code/{token}`) liste toutes les fonctions (temps propre / inclusif, filtre par origine `app` / `framework` / `vendor`), leurs appelants et appelés, et exporte le profil au format Speedscope pour un flamegraph. Nouvel endpoint interne `GET /edu-code-profile` (mode dev uniquement). L'image Docker installe Excimer (argument de build `EDU_PROFILER`, `EDU_PROFILER_BUILD=0` pour l'exclure) et `php bin/edu check:config` signale l'extension comme recommandée
- Profiler : la section de résumé d'une requête n'affiche plus que l'URL ; les informations détaillées (méthode, statut HTTP, IP, SAPI, durée, mémoire, date, token) ont été retirées de l'en-tête pour alléger l'affichage

**documentation**

- new [Les fonctionnalités](features.md) : toutes les fonctionnalités du framework regroupées par thème d'apprentissage, avec la notion travaillée et son équivalent dans Symfony
- new [Migrer de la version 2.3 à la version 2.8](migrate/migration-2_3-2_8.md) : étapes de migration (sauvegarde et passage de MySQL à MariaDB, templates d'erreur, cache Twig, variables du `.env`, fichiers Docker), changements et nouveautés des versions 2.4 à 2.8
- update [La barre de debug et le profiler](build/debug-bar.md) : nouvelle section « Le profiler de code » (installation, modes, lecture du profil avec captures d'écran, lecture du flamegraph avec Speedscope, API)
- update [Installation avec Docker](installation/docker.md) : variables d'environnement `EDU_PROFILER`, `EDU_PROFILER_KEEP` et `EDU_PROFILER_BUILD`
- update [Prérequis](installation/prerequis.md) : installation de l'extension optionnelle `excimer` hors Docker

## v2.7.3 - 17/10/2026

**new features**

- Profiler : la vue Recherche (`/_debug/profiler#search`) gagne les **mêmes onglets de filtrage par famille de statut que la vue des logs** — `Tous / 2xx / 3xx / 4xx / 5xx`, avec le nombre de requêtes par famille en badge. Un clic filtre les résultats sur la famille sélectionnée (l'onglet `Tous` affiche toutes les requêtes), l'onglet actif est mis en évidence et le champ **Statut** du formulaire de recherche est synchronisé ; les compteurs proviennent de l'API `/edu-logs` (calculés côté serveur, ils couvrent l'ensemble des requêtes correspondant aux autres filtres) et restent indépendants du filtre de statut, comme dans la vue des logs

**bug Fixes**

- Barre de debug : correction de l'alignement des colonnes contenant des liens (DbGate, phpMyAdmin, Mailpit) dans le panneau

**documentation**

- update [La barre de debug et le profiler](build/debug-bar.md) : onglets de filtrage par famille de statut documentés pour les vues **Logs** et **Recherche** (clic pour filtrer, onglet actif, synchronisation du champ Statut du formulaire)

## v2.7.2 - 17/10/2026

**bug Fixes**

- Barre de debug : correction finale de l'alignement du bouton de fermeture à droite (styles flex, hauteur et alignement)

## v2.7.1 - 17/10/2026

**bug Fixes**

- Barre de debug : correction du décalage du bouton de fermeture à droite, amélioration du cloisonnement CSS pour les boutons

## v2.7.0 - 17/10/2026

**new features**

- Barre de debug : le bloc **DEV** liste les services de développement avec leurs URLs cliquables (application HTTP/HTTPS, MariaDB, Mailpit et son SMTP, DbGate, phpMyAdmin) — ports lus dans le `.env` (défauts du `compose.yaml`), variables transmises au conteneur `frankenphp`
- Exécution de l'application dans Docker via [FrankenPHP](https://frankenphp.dev){:target="_blank"} : nouveau service web `frankenphp` dans le `compose.yaml` (PHP 8.4, HTTPS et HTTP/3), `Dockerfile` avec les extensions requises par le framework, `Caddyfile` pilotable par `SERVER_NAME`, variables du `.env` transmises au conteneur (surcharges réseau `DB_HOST`, `DB_SOCKET`, `MAILER_DSN`), conteneurs préfixés par `APP_NAME`, ports et `SERVER_NAME` paramétrables dans le `.env` (mode HTTPS local : `SERVER_NAME=localhost`), healthcheck MariaDB — le flux classique `php bin/edu start` reste inchangé

**bug Fixes**

- Profiler : les requêtes servies par FrankenPHP ne s'enregistraient pas dans la base des logs — seul le serveur PHP intégré (`php bin/edu start`) la remplissait, sans indicateur de performance par requête. La nouvelle classe `HttpRequestLogger` journalise désormais **chaque requête traitée par le framework, quel que soit le SAPI** (serveur intégré, FrankenPHP, FPM, ...), avec le serveur à l'origine (`sapi`, affiché et filtrable dans le profiler via le champ **SAPI** et le paramètre `sapi` de l'API `/edu-logs`), le temps d'exécution (`execution_time_ms`) et la mémoire utilisée (`memory_mb`) par requête, mesurés comme la barre de debug. Comme le profiler de Symfony, la ligne est réservée en début de requête puis complétée en fin : le bloc DevTool de la barre de debug affiche le token de la requête et pointe vers la nouvelle page **descriptif de la requête** (`#request/{token}` : statut, méthode, URL, IP, SAPI, durée, mémoire, ligne brute). La commande `php bin/edu start` n'écrit plus dans la base (affichage console uniquement) : seules les requêtes exécutées par PHP sont journalisées (fichiers statiques servis directement par le serveur web exclus), et la base partagée entre les serveurs est protégée contre les verrous (`PRAGMA busy_timeout`). La barre de pagination du profiler est supprimée : la navigation se fait par les filtres, le sélecteur « Résultats » et les raccourcis « 10 derniers » / « Dernier » (le paramètre `page` de l'API reste supporté)

**documentation**

- new [L'application dans Docker](installation/docker.md) : architecture, démarrage/arrêt, variables d'environnement, ports et coexistence de plusieurs projets, mode HTTPS local (certificat auto-signé, limitation `https://127.0.0.1`), vérification des prérequis dans le conteneur, dépannage
- update [Démarrer les services](installation/start-services.md) : MySQL devient MariaDB, service FrankenPHP dans le tableau des ports, commandes par version, corrections de liens
- update [La barre de debug et le profiler](build/debug-bar.md) : collecte de toutes les requêtes par `HttpRequestLogger` quel que soit le serveur (clé `sapi`, temps d'exécution et mémoire par requête), token de la requête dans le bloc DevTool, nouvelle page descriptif d'une requête (`#request/{token}`), profiler disponible sur les deux serveurs (`http://localhost:8042/_debug/profiler` et `https://localhost/_debug/profiler`), limitations (fichiers statiques non journalisés, IP du réseau Docker, mode worker FrankenPHP) ; liste des services de développement (URLs cliquables) dans le bloc DEV

## v2.6.3 - 15/10/2026

**bug Fixes**

- Mise à jour de `zircote/swagger-php` (4.x-dev → 5.8.*) : la librairie n'était pas compatible avec PHP 8.4 et supérieur — la commande `vendor/bin/openapi` affichait l'erreur `Constant E_STRICT is deprecated` et produisait un fichier incomplet

**documentation**

- update [Construire une API](build/controller-edu-api.md) : suppression de la note de contournement (script `generate-openapi.php`), la commande `vendor/bin/openapi` est de nouveau fonctionnelle avec PHP 8.4 et supérieur

## v2.6.2 - 15/10/2026

**documentation**

- new Support [Mermaid](https://mermaid.js.org){:target="_blank"} dans la documentation : les schémas s'adaptent automatiquement au thème clair/sombre et se chargent uniquement sur les pages qui en contiennent
- update [Protéger un formulaire (CSRF)](build/csrf.md) : le schéma ASCII devient un diagramme de séquence Mermaid
- new [Le MVC, c'est quoi ?](build/concept-mvc.md) : flowchart du cycle d'une requête avec les classes réelles (FastRouteCore, Controller, Repository, TwigCore)
- update [Comment faire un controller ?](build/controller-edu.md) : le schéma statique est remplacé par un flowchart du cycle de vie de HelloController
- new [Construire le CRUD](build/dataservice-select.md) : diagramme de classes VilleController / VilleRepository / Ville / DatabaseService
- new [Les erreurs HTTP](build/http-error.md) : flowchart du pipeline d'erreurs avec les branches dev/production
- update [Comment faire un formulaire ?](build/controller-edu-post.md) : diagramme de séquence du pattern PRG (Post/Redirect/Get)
- new [DatabaseService : La gestion des données](build/dataservice.md) : diagramme de classes de la connexion (adaptateurs mysql, mariadb, sqlite)
- new [La barre de debug et le profiler](build/debug-bar.md) : flowchart du flux des logs vers le profiler
- new [Route : générer une URL à partir du nom d'une route](build/route.md) : flowchart de la génération d'URL et de la BadRouteException

## v2.6.1 - 15/10/2026

**new features**

- Migration de MkDocs vers [ProperDocs](https://github.com/ProperDocs/properdocs){:target="_blank"}, le fork maintenu de MkDocs 1.x — MkDocs n'est plus maintenu depuis août 2024 et son dépôt est fermé aux contributions extérieures. ProperDocs est un remplacement direct (drop-in) : le thème Material et tous les plugins restent inchangés, la configuration devient `properdocs.yml` et les commandes `mkdocs build`/`mkdocs serve` deviennent `properdocs build`/`properdocs serve`

**bug Fixes**

- Les cartes sociales (og:image) sont de nouveau générées : le logo du plugin social est résolu via le logo du thème (préfixé par le dossier de documentation)

**documentation**

- new Use case "VILLE" : STEP 1 et Refactoring : ajout à la navigation (contenus retirés depuis)
- update [Contribuer pour la docs](contributor/documentation.md) : installation et lancement avec ProperDocs
- suppression de la page obsolète `dataservice-insert.md` (contenu intégré à [Construire le CRUD](build/dataservice-select.md))

## v2.6.0 - 14/10/2026

**new features**

- Nouveau service `CsrfService` pour protéger les formulaires contre les attaques CSRF (Cross-Site Request Forgery) selon le pattern "Synchronizer Token" : jeton aléatoire (CSPRNG) cloisonné par nom de route, comparaison protégée contre les attaques temporelles (`hash_equals`), rotation du jeton après chaque validation réussie. Nouvelle fonction Twig `csrf_token('nom_route')` pour générer le champ caché du formulaire et méthode `Request::isCsrfTokenValid('nom_route')` pour la validation dans le controller (le jeton peut aussi être transmis dans l'en-tête HTTP `X-CSRF-TOKEN` pour les appels AJAX). Démo applicative sur la route `/medecin/import` et documentation complète [docs/build/csrf.md](build/csrf.md)

## v2.5.0 - 08/10/2026

**new features**

- [#149](https://github.com/studoo-app/edu-framework/issues/149) Nouvelle commande `php bin/edu make:entity` : génération de l'entité (`app/Entity`) et de son repository (`app/Repository`) — mode interactif ou option `--fields`, getters et setters fluides camelCase typés, hydratation avec casts dans le repository @bfoujols
- [#150](https://github.com/studoo-app/edu-framework/issues/150) Les paramètres d'identité du framework (name, version, date_version, php_version) sont personnalisables via le fichier `eduframe.yml` à la racine du framework (lu depuis `vendor/` dans les projets) — plus besoin de modifier `ConfigCore.php`, exception `ErrorConfigException` explicite si le fichier est invalide @bfoujols
- [#76](https://github.com/studoo-app/edu-framework/issues/76) Pages d'erreur HTTP mises en forme (404, 405, 403, 500) : templates autonomes et stylés dans `app/Template/error/`, nouveau `HttpError403Controller`, la classe `ErrorHttpStatusException` permet de lever une erreur HTTP depuis un controller (Exemple : accès interdit 403), toute exception non gérée affiche la page 500 avec le message de l'exception en mode développement (masqué en production). Le template `http-Default.html.twig` devient `http-500.html.twig`. Le nom du framework n'est plus affiché sur les pages d'erreur (titre et pied de page) @bfoujols

**bug Fixes**

- [#76](https://github.com/studoo-app/edu-framework/issues/76) Correction de l'affichage de la barre de debug : les styles globaux de la page hôte (ex: `a { margin-top: 1.5rem; }`) ne cassent plus l'alignement des blocs de la barre — reset CSS sur les liens de la toolbar, immunisée contre les feuilles de style de l'application @bfoujols

**documentation**

- new [La commande make:entity](installation/command-edu.md) : génération d'une entité et de son repository
- update [Construire le CRUD](build/dataservice-select.md) : note sur la génération des fichiers avec `make:entity`
- update [Installation](installation/installation.md) : les paramètres du framework (eduframe.yml)
- new [Les erreurs HTTP](build/http-error.md) : pages 403/404/405/500, personnalisation, `ErrorHttpStatusException`

> Release notes for v2.5.0
>
> [https://github.com/studoo-app/edu-framework/milestone/22](https://github.com/studoo-app/edu-framework/milestone/22)

  <br>

## v2.4.0 - 08/10/2026

**new features**

- [#147](https://github.com/studoo-app/edu-framework/issues/147) Un controller peut maintenant gérer plusieurs routes via plusieurs méthodes : la clé `controller` du fichier "app/Config/routes.yaml" accepte la syntaxe `Controller\VilleController::index`. Sans méthode explicite, la méthode `execute()` est appelée comme avant (100 % rétro-compatible) @bfoujols
- La méthode appelée est validée par le framework (publique, non statique, paramètre de type Request, retour string|null) et lève une `ErrorControllerException` avec un message explicite en cas d'erreur @bfoujols
- [#75](https://github.com/studoo-app/edu-framework/issues/75) Gestion des fichiers téléversés (`$_FILES`) dans `Request` : normalisation automatique de la structure (champ simple et multi-fichiers), méthodes `hasFile()`, `getFile()`, `getFiles()`, `isValid()`, `getExtension()` et `move()`, démo applicative `/medecin/import` @bfoujols
- [#64](https://github.com/studoo-app/edu-framework/issues/64) Activation du cache TWIG : les templates compilés sont stockés dans `var/cache/twig` (nouvelle clé de configuration `cache_path`), recompilation automatique des templates modifiés (`auto_reload`) @bfoujols
- [#65](https://github.com/studoo-app/edu-framework/issues/65) Nouvelle commande `php bin/edu cache:clear` pour supprimer le cache de l'application (dossier `var/cache`) @bfoujols

**bug Fixes**

- [#86](https://github.com/studoo-app/edu-framework/issues/86) Le fichier de configuration des routes est vérifié avant lecture : une exception `ErrorRouteConfigNotExistException` avec un message explicite (chemin attendu, configuration `route_config_path`, sensibilité à la casse sur Linux) remplace le fatal error du composant Yaml quand "routes.yaml" est introuvable @bfoujols

**documentation**

- new [Un controller, plusieurs routes](build/controller-edu.md) : la syntaxe `Controller\Class::method` dans le fichier des routes
- new [Gestion des fichiers (upload)](build/resquet.md) : téléversement de fichiers dans Request
- update [La commande bin/edu](installation/command-edu.md) : commande `cache:clear`
- update [Installation](installation/installation.md) : erreur sur le fichier des routes et sensibilité à la casse sur Linux
- update [Route](build/route.md) : note sur la syntaxe `Controller\Class::method`

> Release notes for v2.4.0
>
> [https://github.com/studoo-app/edu-framework/milestone/21](https://github.com/studoo-app/edu-framework/milestone/21)

  <br>

## v2.3.2 - 05/10/2026

**new features**

- Add documentation for building APIs and CRUD operations @bfoujols

**bug Fixes**

- [#143](https://github.com/studoo-app/edu-framework/issues/143) Mettre à jour les chemins de sqlite et des logs pour utiliser des chemins relatifs @bfoujols
- fix: mettre à jour la vérification de version PHP à 8.4 et ajuster les messages d'erreur @bfoujols
- test: remplacer sha1 par hash('sha256', ...) dans FastRouteCoreTest @bfoujols

> Release notes for v2.3.2
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.3.2](https://github.com/studoo-app/edu-framework/milestone/21)

<br>

## v2.3.1 - 05/10/2026

**bug Fixes**

- [#143](https://github.com/studoo-app/edu-framework/issues/143) Mettre à jour les chemins de sqlite et des logs pour utiliser des chemins relatifs @bfoujols

> Release notes for v2.3.1
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.3.1](https://github.com/studoo-app/edu-framework/milestone/20)

<br>

## v2.3.0 - 05/10/2026

**new features**

- [#136](https://github.com/studoo-app/edu-framework/issues/136) Implement SQLite logging service for server request logs @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Add BufferFormat and BufferToServer classes for log formatting @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Add logs navigation in the debug bar @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Replace in-bar logs panel with a Symfony-style profiler page @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Enhance filtering capabilities and add status family counting @bfoujols
- [#69](https://github.com/studoo-app/edu-framework/issues/69) Add custom listening socket (#69) Thanks @CapelleGab
- [#122](https://github.com/studoo-app/edu-framework/issues/122) Add Manage DB by dbgate @bfoujols
- [#120](https://github.com/studoo-app/edu-framework/issues/120) Add MailPit Service @bfoujols
- [#97](https://github.com/studoo-app/edu-framework/issues/97) Add slash command @bfoujols
- Update PHP minimum version 8.2 -> 8.4 (composer, bin/edu, CI, doc) @bfoujols
- Update dependencies (vlucas/phpdotenv v5.7, nette/php-generator, zircote/swagger-php, symfony/yaml 6.3 -> 6.4) @bfoujols

**bug Fixes**

- [#136](https://github.com/studoo-app/edu-framework/issues/136) Make SQLite logging non-blocking and resilient @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Send proper HTTP status codes from error controllers @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Gate debug routes on SQLite availability to prevent PDOException @bfoujols
- [#136](https://github.com/studoo-app/edu-framework/issues/136) Buffer stream chunks into complete lines to preserve adjacent request logs @bfoujols
- [#130](https://github.com/studoo-app/edu-framework/issues/130) github action E: Package 'netcat' has no installation candidate @bfoujols
- [#129](https://github.com/studoo-app/edu-framework/issues/129) run command taskfile before-commit @bfoujols
- Fix CI failure on profiler page and logs endpoint @bfoujols
- Fix CI failure on debug toolbar (missing semicolon) and deprecated dynamic property @bfoujols
- Fix debug toolbar always showing an empty controller instead of "aucun" (Request::hasHander always true) @bfoujols
- Fix PHP 8.5 deprecation (PDO::MYSQL_ATTR_INIT_COMMAND -> PDO\MYSQL::ATTR_INIT_COMMAND) @bfoujols
- Fix FastRouteCoreTest failures caused by APP_ENV state leaking between tests @bfoujols
- Fix security advisories on symfony/yaml (CVE-2026-45304, CVE-2026-45305, CVE-2026-45133) @bfoujols

**documentation**

- new [Migrer de la version 2.2 à la version 2.3](migrate/migration-2_2-2_3.md)
- new [La barre de debug et le profiler](build/debug-bar.md)
- update [Start/Stop l'application](installation/start-application.md) : options de la commande `start`
- update [Comment installer les services](installation/start-services.md) : MailPit et dbgate
- update [Avant de démarrer](installation/prerequis.md) : extension `pdo_sqlite` et PHP 8.4 minimum
- update [L'arborescence du projet](build/arborescence.md) : correction du fichier `compose.yaml`

> Release notes for v2.3.0
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.3.0](https://github.com/studoo-app/edu-framework/milestone/19)

  <br>

## v2.2.1 - 23/08/2024

**new features**

- [#119](https://github.com/studoo-app/edu-framework/issues/119) add Request::getBody() @bfoujols

**bug Fixes**

- [#117](https://github.com/studoo-app/edu-framework/issues/117) Fix class not use in API controller @bfoujols
- Fix Doc install pip package

> Release notes for v2.2.1
>
> [https://github.com/studoo-app/edu-framework/milestone/18](https://github.com/studoo-app/edu-framework/milestone/18)

  <br>

## v2.2.0 - 08/08/2024

**new features**

- [#112](https://github.com/studoo-app/edu-framework/issues/112) Implement OpenAPI @bfoujols

**bug Fixes**

- [#114](https://github.com/studoo-app/edu-framework/issues/114) Update PHP version 8.1 -> 8.2 @bfoujols
- [#116](https://github.com/studoo-app/edu-framework/pull/116) Add Tests for OpenAPI, Command Cli @bfoujols

> Release notes for v2.2.0
>
> [https://github.com/studoo-app/edu-framework/milestone/17](https://github.com/studoo-app/edu-framework/milestone/17)

  <br>

## v2.1.0 - 20/06/2024

**new features**

- [#87](https://github.com/studoo-app/edu-framework/issues/87) À partir du nom d'une route, reconstruire URL getNameToPath()
- [#39](https://github.com/studoo-app/edu-framework/issues/39) Mise en place SQLite
- [#105](https://github.com/studoo-app/edu-framework/issues/105) Nouvelle documentation [https://studoo-app.github.io/edu-framework](https://studoo-app.github.io/edu-framework)
- [#86](https://github.com/studoo-app/edu-framework/issues/86) Implement codeSpace by GitHub

**bug Fixes**

- [#96](https://github.com/studoo-app/edu-framework/issues/96) Problème d'installation de phpunit 11 @pbentura @RaphaelBensoussan
- [#92](https://github.com/studoo-app/edu-framework/issues/92) Problème de TestUnit sur FastRouteCore

> Release notes for v2.1.0
> 
> [https://github.com/studoo-app/edu-framework/milestone/v2.1.0](https://github.com/studoo-app/edu-framework/milestone/12)

  <br>

## v2.0.2 - 24/05/2024

**bug Fixes**

- [#94](https://github.com/studoo-app/edu-framework/issues/94) fix patch root by @bfoujols in <https://github.com/studoo-app/edu-framework/pull/95>

> Release notes for v2.0.2
> 
> [https://github.com/studoo-app/edu-framework/milestone/v2.0.2](https://github.com/studoo-app/edu-framework/milestone/15)

<br>


## v2.0.1 - 15/05/2024

**bug Fixes**

- [#88](https://github.com/studoo-app/edu-framework/issues/88) Correction sur le probleme avec DatabaseService dans la ligne de command

> Release notes for v2.0.1 
> 
> [https://github.com/studoo-app/edu-framework/milestone/v2.0.1](https://github.com/studoo-app/edu-framework/milestone/14)

  <br>

## v2.0.0 - 06/04/2024

**new features**

- [#73](https://github.com/studoo-app/edu-framework/issues/73) ajout de la commande `php bin/edu make:api` pour générer un controller de type API
- [#70](https://github.com/studoo-app/edu-framework/issues/70) ajout de la commande `php bin/edu make:command` pour générer une commande console
- [#59](https://github.com/studoo-app/edu-framework/issues/59) ajout d'une page par défaut sur la route

**deprecations**

- [#68](https://github.com/studoo-app/edu-framework/issues/68) Suppression des anciennes configurations Docker
- [#72](https://github.com/studoo-app/edu-framework/issues/72) Bootstrap 5.3 Clean

**bug Fixes**

- [#83](https://github.com/studoo-app/edu-framework/issues/83) Docker compose.yaml: version is obsolete
- [#78](https://github.com/studoo-app/edu-framework/issues/78) Barre de debug dans les pages d'erreur

**documentation**

- Nouvelle interface et organisation par chapitre
- new [Request : La gestion des requêtes HTTP](https://studoo-app.github.io/edu-framework/build/resquet/)
- update [Comment installer EduFrame](https://studoo-app.github.io/edu-framework/build/index.html) : Nouvelle installation par version
- update [Comment installer les services](https://studoo-app.github.io/edu-framework/installation/index.html) : Refactoring Docker
- update [Arborescence](https://studoo-app.github.io/edu-framework/installation/index.html) : Nouvelle arbo v2.0
- update [Comment faire un controller](https://studoo-app.github.io/edu-framework/build/index.html) : Plus de detail
- update [Comment faire un post dans un controller](https://studoo-app.github.io/edu-framework/build/index.html) : Plus de detail

> Release notes for v2.0.0
> 
> [https://github.com/studoo-app/edu-framework/milestone/v2.0.0](https://github.com/studoo-app/edu-framework/milestone/11?closed=1)

  <br>

## v1.2.0 - 25/03/2024

**new features**

- [#66](https://github.com/studoo-app/edu-framework/issues/66) ajout de la commande `php bin/edu start` pour démarrer le serveur de développement
- [#62](https://github.com/studoo-app/edu-framework/issues/62) ajout de la commande `php bin/edu check:config` pour vérifier la configuration du framework
- [#26](https://github.com/studoo-app/edu-framework/issues/26) Implement PHPDebugBar

**bug fixes**

- [#81](https://github.com/studoo-app/edu-framework/issues/81) Probleme de récupération des variables dynamiques passées dans la route via {}

> Release notes for v1.2.0 
> 
> [https://github.com/studoo-app/edu-framework/milestone/v1.2.0](https://github.com/studoo-app/edu-framework/milestone/11?closed=1)

  <br>

## v1.1.0 - 03/2024

Version beta de la bar de debug avec les fonctionnalités suivantes :

- Mise en place de la bar de debug en beta sur environnement de développement
- Refonte de docker pour l'installation des services
- Correction de bugs mineurs
    - Docker : correction sur le reseau des services Mydql et PhpMyAdmin

## v1.0.0 - 2024

Version définitive du framework avec les fonctionnalités suivantes :

- Création de controller via la commande `php bin/edu make:controller`

## v0.6.0 - 2023

Version stable du framework avec les fonctionnalités suivantes :

- Création de controller
- Création de template
- Création de route
- Mise en place de la base de données

## v0.5.0 - 2023

Versions de développement du framework avec les fonctionnalités suivantes :

- Mise en place et conception de l'architecture du framework (MVC)
- plusieurs POC des couches du MVC
- Tests unitaires
- Mise en place de la documentation du framework (Writerside)
- Gestion de la configuration du framework (DotEnv)
- Gestion de dépendances (Composer)
- Gestion des services (Docker)

## v0.1.0 - 2022

Début du projet Edu Framework