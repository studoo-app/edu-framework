# CHANGELOG

**Overview of the Edu Framework releases**

## v2.21.0 - 12/12/2026

**features**

- [#225](https://github.com/studoo-app/edu-framework/pull/225) Master / slave for MySQL, MariaDB and PostgreSQL: new `DatabaseService::getReadConnect()`, a read connection to a slave server configured with `DB_SLAVE_HOST`, `DB_SLAVE_SOCKET`, `DB_SLAVE_USER`, `DB_SLAVE_PASSWORD` and `DB_SLAVE_NAME` (an empty variable takes the master's value). `getConnect()` is unchanged and stays on the master. `getReadConnect()` returns the master when no slave is configured, during an open transaction, with SQLite, or when the slave is unreachable (2-second connection timeout, error written to the PHP logs, a single attempt per request). The slave connection is opened at the first read
- `make:entity`: the generated repository reads with `getReadConnect()` (same behaviour without a slave)
- Debug bar: each SQL query records the server that ran it (`master` or `slave`); the SQL view shows a **Lu sur le slave** badge and the `/edu-sql-logs` API returns a `server` field. The EXPLAIN analysis runs on the server that ran the query
- Environment page: the database stack shows the slave's address, user, version and state (connected, or unreachable with reads on the master)

**maintenance**

- New `DatabaseServer` (connection settings of the master and of the slave, MySQL and PostgreSQL DSN) and `DatabaseReplicaInterface`; the MySQL, MariaDB and PostgreSQL drivers no longer duplicate code between master and slave
- Logs database: new `server` column in `serv_sql_logs`, added automatically to existing databases
- Tests: new `DatabaseReplicaTest`, tests of the recorded server and of the slave on the Environment page
- Backward compatible with v2.20: no new dependency, `DatabaseInterface` and `getConnect()` are unchanged, nothing changes without `DB_SLAVE_HOST`

**documentation**

- update [DatabaseService - Handling data](docs/build/dataservice.md): new section [Reading from a slave server](docs/build/dataservice.md#reading-from-a-slave-server-master-slave), with adding a replicated MariaDB slave to Docker (`compose.override.yaml`, GTID replication, read-only user)
- update [The debug bar and the profiler](docs/build/debug-bar.md) (server of the SQL queries, EXPLAIN on the slave, slave on the Environment page), [The bin/edu command](docs/installation/command-edu.md) (`make:entity` repository) and [Features](docs/features.md)
- [#226](https://github.com/studoo-app/edu-framework/pull/226) [Send e-mails with Mailpit](docs/build/mail-mailpit.md): new screenshots

## v2.20.1 - 03/12/2026

**bug Fixes**

- [#223](https://github.com/studoo-app/edu-framework/pull/223) Debug bar: `TwigCore::render()` no longer adds the debug bar to what it renders. In dev mode every Twig rendering got the bar, including the body of an e-mail (CSS, JavaScript and profiler links: the test e-mail went from 1.7 KB to 32 KB), and each `render()` call of a request added its own bar. The bar is now added once per request by the kernel (`LoadCouchCore`), just before the `</body>` of the response sent to the browser (new `studooBarreDebug::inject()` method), and its measures (time, memory, SQL) cover all the work of the controller. A response without `</body>` no longer gets a bar
- [#222](https://github.com/studoo-app/edu-framework/pull/222) Profiler: `LogsService::getCodeProfile()` and `LogsService::getSqlQuery()` release the SQLite cursor once the row is read. With Xdebug in `develop` mode, opening a corrupted profile kept a read lock on the logs database, and the following writes failed with `database is locked`

**maintenance**

- Tests: new `TwigCoreTest` and tests of `studooBarreDebug::inject()`; `CodeProfileLoggerTest` no longer fails locally with `database is locked`
- Backward compatible with v2.20: no new dependency

**documentation**

- new [Send e-mails with Mailpit](docs/build/mail-mailpit.md): the SMTP protocol (path of an e-mail, SMTP dialogue, ports) and the place of Mailpit, a `MailService` based on Symfony Mailer, sending in text, HTML and HTML with the Twig view layer, contact form, reading e-mails in Mailpit, attachment, common errors and production, with Mermaid diagrams and screenshots
- update [The debug bar and the profiler](docs/build/debug-bar.md): the bar is added to the page sent to the browser, never to a Twig rendering such as an e-mail body

## v2.20.0 - 02/12/2026

**features**

- [#220](https://github.com/studoo-app/edu-framework/pull/220) **Environment** page of the debug bar (`/_debug/env`, dev mode only): diagram of the technical stacks and their relations (browser, FrankenPHP / Caddy web server or PHP built-in server, PHP application, database, cache, MongoDB, SMTP mail, logs database) with the protocol and port of each connection, the state of each service (reachable, unreachable, unused) and its administration tools (phpMyAdmin, DbGate, Redis Insight, Mongo Express, Mailpit, profiler)
- Environment page: version of each stack read from the server itself (MariaDB / MySQL / PostgreSQL / SQLite, Redis, MongoDB, Mailpit, FrankenPHP and Caddy), installed PHP extensions and Composer packages
- Environment page: environment variables grouped as in the `.env`, with the `.env.example` description, the value read by the application and its source (process environment / Docker > `.env.local` > `.env`, or derived from `DATABASE_URL` / `REDIS_URL`); overridden values are struck through. Secrets (passwords, keys, tokens, password of a URL) are never displayed
- Debug bar: the environment badge (`DEV`) opens the Environment page; new **Environnement** entry in the profiler sidebar

**maintenance**

- The debug bar is no longer injected on the `/_debug/*` routes (until now only `/_debug/profiler` was excluded)
- The `/_debug/env` route is registered in dev mode even without the `pdo_sqlite` extension
- [#218](https://github.com/studoo-app/edu-framework/pull/218) `DatabasePgsql` header as a docblock (Codacy alert)
- Backward compatible with v2.19: no new dependency

**documentation**

- update [The debug bar and the profiler](docs/build/debug-bar.md): new section [The Environment page](docs/build/debug-bar.md#the-environment-page)

## v2.19.0 - 01/12/2026

**features**

- [#215](https://github.com/studoo-app/edu-framework/pull/215) PostgreSQL driver `DatabasePgsql`: `DatabaseService` now connects to PostgreSQL with `DB_TYPE=pgsql` (and with a `DATABASE_URL` `postgres://` / `postgresql://`, already translated by `ConfigCore`). Requires the PHP `pdo_pgsql` extension; the port is optional (`DB_SOCKET` empty => 5432). Queries are traced in the debug bar in dev mode, like MySQL and MariaDB. Until now `DB_TYPE=pgsql` raised `ErrorDatabaseNotExistException`
- Profiler: PostgreSQL label for the database engine (the EXPLAIN analysis stays limited to MySQL, MariaDB and SQLite)

**maintenance**

- CI: PostgreSQL 17 service and `pdo_pgsql` / `pdo_mysql` extensions to run the `DatabasePgsql` integration tests (`EDU_TEST_PGSQL_*`, skipped without a server)
- Backward compatible with v2.18: no new dependency, the MySQL, MariaDB and SQLite drivers are unchanged

**documentation**

- new page [Run the tests automatically with GitHub Actions (CI)](docs/build/integration-continue.md): beginner part (unit tests workflow on SQLite, failing pull request, protection of `main`, PHP matrix, coverage, badge) and advanced part (configurable test database with the `TEST_*` variables, MariaDB, PostgreSQL, Redis and MongoDB service containers)
- update [DatabaseService - Handling data](docs/build/dataservice.md), [Building the CRUD](docs/build/dataservice-select.md), [Build](docs/build/index.md), [Features](docs/features.md) (PostgreSQL) and [Test your application (unit tests)](docs/build/tests-unitaires.md) (link to the CI page)

## v2.18.0 - 30/11/2026

**features**

- [#211](https://github.com/studoo-app/edu-framework/pull/211) `make:entity`: new `date` field type (`--fields` option and interactive mode), generated as a `DateTime` object in the entity (property, constructor parameter, getter and setter) and hydrated with `new DateTime(...)` in the repository. The `use DateTime;` import is only added when the entity has a date field
- [#213](https://github.com/studoo-app/edu-framework/pull/213) Profiler, **Code** tab: horizontal zoom of the flamegraph (Flamegraph, Chronologique and Comparer modes) with the **−** / **+** buttons or Ctrl/⌘ + mouse wheel (touchpad pinch), centred on the cursor. The widened graph scrolls horizontally (scrollbar always visible, time axis kept in sync) and the name of the rectangles that overflow on the left stays displayed; clicking a function or **Réinitialiser le zoom** (Reset zoom) fits it back to the screen width

**maintenance**

- [#210](https://github.com/studoo-app/edu-framework/pull/210) `MongoService`, `MongoCollector`, `MongoCommandSubscriber` and `check:config`: Codacy and DeepSource alerts fixed (conditions, multi-line arrays, error messages as constants)
- `composer.lock`: dependencies on stable versions instead of development branches (`vlucas/phpdotenv` v5.8.0, `nette/utils` v4.1.6, `psr/log` 3.0.2, `phpstan/phpdoc-parser` 2.4.1, `graham-campbell/result-type` v1.2.0) and PHPUnit 13.4.7
- Backward compatible with v2.17: no new dependency, the existing `make:entity` field types are generated unchanged

**documentation**

- update [The bin/edu command](docs/installation/command-edu.md) (`date` type of `make:entity`) and [The debug bar and the profiler](docs/build/debug-bar.md) (horizontal zoom of the flamegraph)

## v2.17.0 - 28/11/2026

**features**

- MongoDB document database `MongoService`: `getCollection()`, `getDatabase()` and `getClient()` with the official [mongodb/mongodb](https://www.mongodb.com/docs/php-library/current/) library, next to the SQL database. Configuration with `MONGODB_URI` (FrankenDeploy / Symfony name) and `MONGODB_DB` (otherwise the database of `MONGODB_URI`, otherwise `app_db`). The connection is opened on the first command, with connection and server selection timeouts of 2 seconds
- MongoDB requires the PHP `mongodb` extension, installed in the Docker image: with the built-in server (`php bin/edu start`), an explicit error explains that MongoDB can only be used in Docker, and `start` shows a warning when `MONGODB_URI` is defined
- Debug bar: new **MongoDB** block (commands sent to the server, documents read or written, errors, time and details of the commands; orange when a command fails) and database, server without password and Mongo Express link in the panel of the DEV block
- `check:config`: new **MongoDB check** section (extension, library, database, reachable server and version)
- Docker: `mongodb` extension in the `Dockerfile`, new `mongo` (MongoDB 8) and `mongo-express` services in `compose.yaml` (optional: the application does not depend on them)
- `make:deploy`: the generated `frankendeploy.yaml` declares the `mongodb` extension and a disabled `mongodb` section (server managed by FrankenDeploy or external `MONGODB_URI`)

**maintenance**

- New `Core\Mongo` classes: `MongoService`, `MongoCommandSubscriber` (driver command monitoring, dev mode only) and `MongoCollector`; new `ErrorMongoException`
- `mongodb/mongodb` is only suggested (`suggest`): it requires the `mongodb` extension, so a `composer update` without it never fails
- CI: MongoDB service, `mongodb` extension and library to run the `MongoService` integration tests (`EDU_TEST_MONGODB_URI`, skipped without a server)
- Backward compatible with v2.16: no new required dependency, no connection to MongoDB as long as the code does not use `MongoService`

**documentation**

- new tutorial [Storing documents with MongoDB](docs/build/mongodb.md): cities and their monuments in documents, `ville:import` with an upsert, `$push`, Mongo Express and `mongosh`, filters, operators, indexes, an aggregation, and SQL / Redis cache / MongoDB compared
- new page [Migrate from version 2.16 to version 2.17](docs/migrate/migration-2_16-2_17.md)
- update [The debug bar and the profiler](docs/build/debug-bar.md), [Deploying with FrankenDeploy](docs/deploy/index.md), [Build](docs/build/index.md) and [Features](docs/features.md)

## v2.16.0 - 16/11/2026

**features**

- [#206](https://github.com/studoo-app/edu-framework/pull/206) Application cache `CacheService`: `CacheService::getCache()` returns the cache selected by `CACHE_DRIVER` (`redis`, `file` or `none`) with `get()`, `set()`, `has()`, `delete()`, `clear()` and `remember()`. Values are stored as JSON (readable in Redis Insight or in the cache file), with a default lifetime `CACHE_TTL` and a key prefix `CACHE_PREFIX` (`edu:`). The cache is created on first use: a page that does not use it opens no connection
- Redis driver with the [Predis](https://github.com/predis/predis) client (pure PHP, no extension required): `CacheService::getRedis()` gives access to every Redis command (`RENAME`, hashes...) with the same prefix; `clear()` only deletes the keys of the prefix (`SCAN`, never `FLUSHDB`). An unreachable server raises an explicit error in dev mode and behaves as an empty cache in production
- `REDIS_URL` support (`redis://` and `rediss://`, FrankenDeploy / Symfony format): the missing `REDIS_*` variables are deduced from it
- Debug bar: new **Cache** block (hits and misses, writes, time and details of the operations; green when every read is found, orange otherwise) and cache driver, Redis server and Redis Insight link in the panel of the DEV block
- `cache:clear` also clears the application cache; new `--app-only` and `--files-only` options
- `check:config` shows the cache driver and checks the connection to the Redis server
- Docker: new `redis` (Redis 8) and `redisinsight` services in `compose.yaml` (optional: the application does not depend on them)

**maintenance**

- New `Core\Cache` classes: `CacheInterface`, `AbstractCache`, `RedisCache`, `FileCache`, `NullCache`, `TraceableCache`, `CacheCollector`, `CacheFactory`, `CacheService` and `JsonPayload` (JSON conversion of the values); new `ErrorCacheException`
- New dependency `predis/predis` ^3.7
- CI: Redis service to run the `RedisCache` tests (`EDU_TEST_REDIS_HOST` / `EDU_TEST_REDIS_PORT`, skipped without a server)
- `make:deploy`: the generated `frankendeploy.yaml` explains the cache options in production (FrankenDeploy does not provide a Redis server)
- Backward compatible with v2.15: without configuration the cache uses files, a `REDIS_URL` in another format is ignored and a malformed one is only reported when the `redis` driver is used
- Header comments of `bin/edu` and `public/index.php` harmonized (Edu-Framework banner)
- `composer.json`: Benoit Foujols's author email updated

**documentation**

- new tutorial [Caching data with Redis](docs/build/cache-redis.md): a `ville:sync` sync batch written by the students, a page served from the cache without any SQL query, Redis Insight and `redis-cli`, data freshness (cron, write-through, `remember()`), atomic `RENAME` and hashes
- new page [Migrate from version 2.15 to version 2.16](docs/migrate/migration-2_15-2_16.md)
- update [The debug bar and the profiler](docs/build/debug-bar.md), [Build](docs/build/index.md) and [Features](docs/features.md)

## v2.15.0 - 12/11/2026

**features**

- [#201](https://github.com/studoo-app/edu-framework/pull/201) EXPLAIN analysis of SQL queries in the profiler: an **Analyser le plan (EXPLAIN)** button on each query of the SQL view opens `/_debug/profiler#explain/{token}/{id}`. It shows improvement suggestions (missing index on a join or a filter, sort or temporary table without an index, correlated subquery, function on a column, `LIKE '%…'`, N+1 query, `SELECT *`...) ranked by level, with the `CREATE INDEX` statements to copy, the annotated raw plan, the indexes of each table and a cheat sheet to read the plan
- EXPLAIN (estimated plan) and EXPLAIN ANALYZE (actual execution) modes: MySQL 8 `EXPLAIN ANALYZE` tree, MariaDB `ANALYZE`, timed execution with SQLite. ANALYZE is limited to `SELECT` queries and runs inside a rolled back transaction
- The values of the bound parameters (`execute([...])`, `bindValue()`, `bindParam()`) are recorded with each SQL query, to replay it; they can be edited in the view to compare plans

**maintenance**

- New internal endpoint `/edu-sql-explain` (dev mode only): it only analyses a query recorded by the profiler, by its id, never SQL text
- New classes `SqlQueryInspector`, `SqlExplainer` and `SqlExplainAdvisor` (`Core\Profiler\Sql`)
- New `params` column in the `serv_sql_logs` table, added automatically to an existing log database; new `LogsService::getSqlQuery()`; `/edu-sql-logs` returns `has_params` for each query

**documentation**

- update [The debug bar and the profiler](docs/build/debug-bar.md) (new "Analysing a SQL query (EXPLAIN)" section and EXPLAIN analysis API)

## v2.14.0 - 11/11/2026

**features**

- [#200](https://github.com/studoo-app/edu-framework/pull/200) `php bin/edu routes:list` shows a new **Source** column: `routes.yaml` or `#[Route]` depending on where the route is declared

**maintenance**

- New `FastRouteCore::declaredRouteSources()`: source of each declared route, in the order of `declaredRoutes()` (`FastRouteCore::SOURCE_YAML`, `SOURCE_ATTRIBUTE` or `SOURCE_CODE` for a route added with `addRoute()`)

**documentation**

- update [The bin/edu command](docs/installation/command-edu.md) (`routes:list` Source column)

## v2.13.0 - 11/11/2026

**features**

- [#198](https://github.com/studoo-app/edu-framework/issues/198) Routes declared with PHP attributes: `#[Route('/hello/{name}', methods: ['GET', 'POST'], name: 'hello_name')]` on a controller method and `#[RouteGroup('/admin', namePrefix: 'admin_')]` on the class (`studoo/edu-route` attributes). The controllers of `app/Controller` (subfolders included) are read on each request, after `app/Config/routes.yaml`: both ways work together and `routes.yaml` becomes optional as soon as a controller declares a route
- `getNameToPath()` (Twig and `Route` class) generates the URL of every named route, from `routes.yaml` or from attributes: it relies on the routes declared to the routing engine instead of reading `routes.yaml` again
- `php bin/edu routes:list` also lists the routes declared with attributes

**maintenance**

- `FastRouteCore::loadRoutes()` loads `routes.yaml` then the attributes (used by `LoadCouchCore` and `routes:list`); `FastRouteCore::loadRouteAttributes()` and `FastRouteCore::findAttributeControllers()` are public
- New optional configuration keys `controller_path` (default: `app/Controller/` under `base_path`) and `controller_namespace` (default: `Controller\`)
- `Route::getRouteInfo()` only returns named routes (key, `uri`, `controller`, `httpMethod`, `uri_parse`); `Route::loadRoute()` still returns the raw content of `routes.yaml`

**documentation**

- new [Declaring a route with #[Route]](docs/build/route-attribute.md) page; update [Building a page](docs/build/controller-edu.md), [Route](docs/build/route.md) and [The bin/edu command](docs/installation/command-edu.md)

## v2.12.0 - 07/11/2026

**features**

- [#197](https://github.com/studoo-app/edu-framework/pull/197) New `php bin/edu routes:list` command: lists the routes of `app/Config/routes.yaml` (method, URI, controller, name), one row per HTTP method; the `--method` option filters on one HTTP method

**maintenance**

- Routing: `studoo/edu-route` is upgraded to `^1.1` (list of declared routes). The route name (key of `routes.yaml`) is now passed to the routing engine; `FastRouteCore::addRoute()` takes an optional fourth `$name` parameter and `FastRouteCore::declaredRoutes()` returns the declared routes

**documentation**

- update [The bin/edu command](docs/installation/command-edu.md): `routes:list` command

## v2.11.0 - 06/11/2026

**maintenance**

- [#187](https://github.com/studoo-app/edu-framework/pull/187) Routing: the framework uses [`studoo/edu-route`](https://github.com/studoo-app/eduRoute) (`^1.0`), a fork of `nikic/fast-route` modernised for PHP 8.4 (no version of `nikic/fast-route` has been released since 1.3.0 in 2018). **No change for applications**: the format of `app/Config/routes.yaml`, the URI syntax (`/user/{id:\d+}[/{name}]`), the HTTP methods (case is preserved: a `[get]` route does not respond to a `GET` request), the 404 and 405 pages, the route variables (`$request->get('id')`) and `getNameToPath()` work as before
- Dependencies: `studoo/edu-route` replaces `nikic/fast-route` and adds `psr/http-message` and `psr/simple-cache`; it supports PHP 8.4 and 8.5
- Code that uses the routing engine directly:
    - `FastRouteCore::getDispatcher()` returns a `Studoo\EduRoute\Dispatcher` (instead of `FastRoute\Dispatcher`); its `dispatch()` returns a `Matched`, `MethodNotAllowed` or `NotMatched` object (properties `handler`, `variables`, `allowedMethods`) instead of an array: accessing `$result[0]` still works but is deprecated, use `instanceof`
    - an invalid route (duplicate route, repeated parameter, capturing group) throws `Studoo\EduRoute\BadRouteException` instead of `FastRoute\BadRouteException`, with the same message; `Route::getNameToPath()` also throws it for an invalid URI. It is different from `Studoo\EduFramework\Core\Exception\BadRouteException` (unknown route, missing parameter), which does not change

**bug Fixes**

- `routes.yaml`: a badly described route (missing `uri`, `controller` or `httpMethod` key, a list instead of a string) throws an `ErrorConfigException` that names the route (`La route <hello> du fichier routes.yaml est invalide : la clé 'controller' est absente…`, displayed in `dev` mode) instead of a PHP error
- `routes.yaml`: an empty value (`~` or a lone dash) in the `httpMethod` list no longer emits a deprecation warning under PHP 8.5

**documentation**

- update [Building a page](docs/build/controller-edu.md): the three keys of a route

## v2.10.1 - 06/11/2026

**bug Fixes**

- `base.html.twig` template (application and the framework's internal template): the block was called `titre` whereas pages define `{% block title %}`, so the `<title>` tag stayed empty. The block is renamed `title` (same fix in `studoo/edu-framework-skeleton`)

**maintenance**

- Tests: added example tests for the application controllers (`tests/App/Controller`) and updated the HTML fingerprints in `FastRouteCoreTest`

**documentation**

- new [Testing your application (unit tests)](docs/build/tests-unitaires.md): approach, installing and configuring PHPUnit, testing an entity, a repository on an SQLite test database and a controller, DataProvider, common errors and exercises
- update [The directory structure](docs/build/arborescence.md): `tests` folder and `phpunit.xml` file

## v2.10.0 - 06/11/2026

**new features**

- Profiler: the request details page displays the **GET, POST and session variables** as tables. `HttpRequestLogger` records `$_GET` and `$_POST` at the start of the request and `$_SESSION` at the end of the request (`get`, `post` and `session` keys of the log). Sensitive variables (name containing `pass`, `pwd`, `secret`, `mot_de_passe` or `mdp`) are masked, and objects in the session are recorded with all their properties and a `__class` key
- **Logs** view: the GET / POST / session variables of the context are displayed as JSON

**bug Fixes**

- [#174](https://github.com/studoo-app/edu-framework/issues/174) Symfony dependencies: `symfony/yaml`, `symfony/console`, `symfony/filesystem` and `symfony/process` move to **stable 7.4 LTS** (`^7.4`) instead of `x-dev` branches. `composer.json` enables `prefer-stable` so that development branches are no longer resolved when a stable version exists
- `bin/edu` console: `Application::add()`, deprecated in Symfony 7.4, is replaced by `addCommand()`
- Profiler: an error while recording the session can no longer make the request fail

**maintenance**

- Tests: migration from PHPUnit 9 to **PHPUnit 13** (`phpunit/phpunit: ^13`) and of `phpunit.xml` to the 13.4 schema (the `<coverage><include>` section becomes `<source><include>`)
- Tests: `HttpErrorControllerTest` resets the HTTP response code to 200 after each test, so that it no longer skews `HttpRequestLoggerTest` depending on the execution order

**documentation**

- update [The debug bar and the profiler](docs/boost/debug-bar.md): description of the `get`, `post` and `session` keys of a request log

## v2.9.1 - 05/11/2026

**bug Fixes**

- Fixed the symfony/filesystem[7.2.x-dev] package

## v2.9.0 - 21/10/2026

**new features**

- Profiler: **built-in flamegraph** in the **Code** tab, with no file to download. Three views are added to the function table: **Flamegraph** (grouped calls, most expensive on the left, `#code/{token}/flame`), **Chronologique** (time order: order of calls with a time axis, `#code/{token}/time`) and **Comparer** (compare: differential flamegraph of two profiled requests, slower parts in red and faster parts in blue, `#code/{token}/diff/{autre}`). Colours indicate where the code comes from (`app` / `framework` / `vendor`). You can zoom with a click, go back up via the call path or with Esc, search for a function (with the total time found), and display a tooltip and the function details, with a link to its callers and callees. Calls under 0.1% are grouped into « … (autres) » (others)
- Debug bar: **mini-flamegraph** in the **Code** block panel; a click opens it full size in the profiler
- `GET /edu-code-profile` endpoint: new `format=flame` with the parameters `order` (`heavy` / `time`), `compare` (reference token), `min` (pruning) and `depth` (depth); new methods `CodeProfileAggregator::flameTree()` and `CodeProfileAggregator::diffTree()`
- Deployment to a Debian / Ubuntu server with [FrankenDeploy](https://yoanbernabeu.github.io/frankendeploy/): new `php bin/edu make:deploy` command that generates the `frankendeploy.yaml` file (options `--domain`, `--name`, `--database=mariadb|mysql|sqlite|none`, `--force`) with the folders shared between deployments (`.env.local`, `var/logs`, `var/sessions`, `var/sqlite`, `public/upload`)
- Multi-stage `Dockerfile`: `frankenphp_base` (common base), `frankenphp_prod` (production image: HTTP on port 8080, non-root user `app`, `php.ini-production`, OPcache without revalidation, sessions in `var/sessions`, without Excimer or dev dependencies, healthcheck) and `frankenphp_dev` (development image, explicitly targeted by `compose.yaml`). New `docker-entrypoint.sh` script that waits for the database before starting FrankenPHP
- Environment variables: new `ConfigCore::loadEnv()` method used by the application and by `bin/edu`. The `.env` and `.env.local` files are optional (`.env.local` takes precedence over `.env`), process environment variables (Docker) take precedence and are read by `ConfigCore::getEnv()` / `existEnv()` even when `variables_order` does not contain `E` (the case with `php.ini-production`). If `DATABASE_URL` is defined (`mysql://user:pass@host:3306/db`), missing `DB_*` variables are derived from it; a malformed MySQL / MariaDB / PostgreSQL `DATABASE_URL` (Example: password containing an unencoded `#`) throws an explicit `ErrorConfigException`

**bug Fixes**

- `ConfigCore::getEnv()` no longer raises a warning for a missing variable (returns an empty string)
- `bin/edu` starts without a `.env` file
- Tests: `APP_ENV` inherited from the shell or from the development container no longer affects the tests (`tests/bootstrap.php`)

**documentation**

- update [The debug bar and the profiler](docs/boost/debug-bar.md): new sections "The built-in flamegraph" and "Comparing two requests" (with screenshots), debug bar mini-flamegraph, API parameters `format=flame`, `order`, `compare`, `min` and `depth`
- new [Migrating from version 2.8 to version 2.9](docs/migrate/migration-2_8-2_9.md): updating the framework, Docker files (multi-stage `Dockerfile`, `docker-entrypoint.sh`, `.dockerignore`, `target` in `compose.yaml`), `.gitignore` (`.env.local`, `composer.lock`), `.gitattributes` for shell scripts, changes to how environment variables are loaded
- new [Deploying your application](docs/deploy/index.md): server preparation, `make:deploy`, environment variables, deployment, database import, shared folders, everyday commands, production image
- update [The bin/edu command](docs/installation/command-edu.md): `make:deploy` command
- update [The application in Docker](docs/installation/docker.md): link to the production image

## v2.8.0 - 20/10/2026

**new features**

- Code profiler in the debug bar: the time spent in each PHP function of an HTTP request is measured by the [Excimer](https://www.mediawiki.org/wiki/Excimer) extension (sampling profiler every 0.1 ms, compatible with FrankenPHP in classic and worker mode). Profiling is **on demand** (`EDU_PROFILER=trigger` by default): the new **Code** block of the debug bar sets the `edu_profile=1` cookie (or the `?_profile=1` parameter) and stays active until you click **Désactiver** (Disable); `EDU_PROFILER=on` profiles every request, `off` disables the profiler. The profile is attached to the request token and stored compressed in the `serv_code_profiles` table (`EDU_PROFILER_KEEP` profiles kept, 50 by default). The block shows the profiled time and the top 3 functions; the profiler's new **Code** tab (`/_debug/profiler#code/{token}`) lists all functions (self / inclusive time, filter by origin `app` / `framework` / `vendor`), their callers and callees, and exports the profile in Speedscope format for a flamegraph. New internal endpoint `GET /edu-code-profile` (dev mode only). The Docker image installs Excimer (build argument `EDU_PROFILER`, `EDU_PROFILER_BUILD=0` to exclude it) and `php bin/edu check:config` reports the extension as recommended
- Profiler: the summary section of a request now only shows the URL; the detailed information (method, HTTP status, IP, SAPI, duration, memory, date, token) has been removed from the header to lighten the display

**documentation**

- new [Features](docs/features.md): all the framework's features grouped by learning topic, with the concept practised and its Symfony equivalent
- new [Migrating from version 2.3 to version 2.8](docs/migrate/migration-2_3-2_8.md): migration steps (backup and switch from MySQL to MariaDB, error templates, Twig cache, `.env` variables, Docker files), changes and new features in versions 2.4 to 2.8
- update [The debug bar and the profiler](docs/boost/debug-bar.md): new section "The code profiler" (installation, modes, reading the profile with screenshots, reading the flamegraph with Speedscope, API)
- update [Installing with Docker](docs/installation/docker.md): environment variables `EDU_PROFILER`, `EDU_PROFILER_KEEP` and `EDU_PROFILER_BUILD`
- update [Prerequisites](docs/installation/prerequis.md): installing the optional `excimer` extension outside Docker

## v2.7.3 - 17/10/2026

**new features**

- Profiler: the Search view (`/_debug/profiler#search`) gets the **same status-family filter tabs as the logs view** — `Tous / 2xx / 3xx / 4xx / 5xx` (All / 2xx / ...), with the number of requests per family as a badge. A click filters the results by the selected family (the `Tous` tab shows all requests), the active tab is highlighted and the **Statut** (Status) field of the search form is kept in sync to reflect the applied filter. The counters come from the internal `/edu-logs` API (`data.counts`, computed server-side): they cover all requests matching the other filters (URL, IP, dates, ...) and remain independent of the status filter, exactly like the tabs of the logs view. The badge rendering is shared between the two views (`renderCountBadges` function) to guarantee identical design and behaviour; the search results table is unchanged

**bug Fixes**

- fix(toolbar): fixed the alignment of columns containing links (DbGate, phpMyAdmin, Mailpit) in the debug bar panel by adjusting the CSS style of the `<em>` elements and links

**documentation**

- update [The debug bar and the profiler](docs/boost/debug-bar.md): status-family filter tabs documented for the **Logs** and **Search** views (click to filter, active tab, syncing of the form's Status field)

## v2.7.2 - 17/10/2026

**bug Fixes**

- fix(toolbar): final fix for the alignment of the close button on the right of the debug bar (flex styles, height and alignment)

## v2.7.1 - 17/10/2026

**bug Fixes**

- fix(toolbar): fixed the offset of the close button on the right of the debug bar, improved CSS isolation for buttons

## v2.7.0 - 17/10/2026

**new features**

- SQL queries per HTTP request in the devtool: every SQL query executed by the application is now **measured and attached to the token of the HTTP request** that triggered it (like Symfony's *Doctrine panel*), so that slow and repeated queries can be identified directly from the profiler. In dev mode (`APP_ENV=dev` + `pdo_sqlite` extension), the new `Studoo\EduFramework\Core\Service\PdoFactory` factory returns a `TraceablePDO` connection (which extends `PDO`: `DatabaseService::getConnect()` and application code are unchanged); `TraceablePDO` measures `query()` and `exec()`, `TraceablePDOStatement` measures each `execute()` of a prepared statement (via `PDO::ATTR_STATEMENT_CLASS`), with the duration in ms, the number of rows returned/affected and the token captured at execution time. The new `Studoo\EduFramework\Core\Logs\SqlQueryLogger` collector buffers these queries in memory and then writes them **grouped in one transaction** at the end of the request (`finally` of `LoadCouchCore`, like `HttpRequestLogger::finish()`) into the new `serv_sql_logs` table of the log database (`var/logs/core_logs.sqlite`, columns `request_id` (token), `query`, `duration_ms`, `rows_count`, indexed on `request_id`). **In production (`APP_ENV=prod`), the factory returns a native `PDO` connection: the tracing classes are neither instantiated nor loaded by the autoloader, and no measurement or write takes place**; queries outside a logged HTTP request (CLI, internal profiler routes, the log database itself) are never collected. The profiler gets a **per-request SQL view** (`/_debug/profiler#sql/{token}`, SQL entry in the side navigation): chronological table of queries (query, duration coloured above 20/100 ms, rows, time), `×N requêtes identiques — X ms au total` (×N identical queries — X ms in total) badge on repeated queries, cumulative SQL time and share of the HTTP request time (Example: `12,3 ms — 34 % du temps de la requête HTTP (36,1 ms)`), reachable from the new **Requêtes SQL** (SQL queries) line of the request details (`N requêtes — X ms`) and from the new **SQL block of the debug bar** (number of queries and cumulative time of the current request, slowest query on hover, link to the SQL view; hidden when no query was collected). The new internal endpoint `GET /edu-sql-logs?token={token}` (registered only in dev mode, not logged, token prefixed with `#` accepted) returns the chronological list, the groups of identical queries (number of executions, cumulative time) and the totals in JSON format; `LogsService` exposes the associated read methods (`getSqlQueries()`, `countSqlQueries()`, `getSqlGroups()`)

- Debug bar: the **DEV** block panel now lists the **development services** with their URLs — application over HTTP (`http://localhost:80`) and HTTPS (`https://localhost:443`), MariaDB (`localhost:3306`), Mailpit (web interface `http://localhost:8025`, SMTP `localhost:1025`), DbGate (`http://localhost:8082`) and phpMyAdmin (`http://localhost:8081`). The web interface URLs are clickable and open in a new tab. The ports are read from the `.env` (`HTTP_PORT`, `HTTPS_PORT`, `DB_HOST`/`DB_SOCKET`, `MAILER_UI_PORT`, `MAILER_SMTP_PORT`, `DBGATE_PORT`, `PMA_PORT`) with the default values from `compose.yaml` if a variable is missing; the `frankenphp` container now receives these variables so that the URLs remain correct under Docker if the ports are customised
- Error logs: any exception caught by the framework (`ErrorHttpStatusException` as well as `Throwable`) is now logged with the HTTP request via the new `HttpRequestLogger::setError()` method — the log carries an `error_message` key in the format `Classe : message (fichier, ligne)` (Class: message (file, line)). Example for a 500 error: `ParseError : syntax error, unexpected token "return" (fichier app/Controller/HomeController.php, ligne 17)`. The goal: give developers the exact cause and location of the error directly in the logs, without having to reproduce the bug. The message appears in the context of the profiler log (searchable by message, class, file or line via the **Recherche** (Search) field) and an **Erreur** (Error) line is displayed in red on the request details page (`/_debug/profiler#request/{token}`). A request without an error (including the dispatcher's 404s) does not carry the key. The description is reset after each request
- Running the application in Docker via [FrankenPHP](https://frankenphp.dev){:target="_blank"}: the `compose.yaml` file includes a `frankenphp` web service (`dunglas/frankenphp:php8.4` image) that serves the application on port 80. The new `Dockerfile` declares the extensions required by the framework (`pdo_sqlite`, `pdo_mysql`, `mbstring`, `openssl`, `zip`, `intl`, `opcache`) and the new `Caddyfile` drives the server (HTTP in development, automatic HTTPS via the `SERVER_NAME` variable). The `.env` variables are passed to the container with three network overrides (`DB_HOST=database`, `DB_SOCKET=3306`, `MAILER_DSN=smtp://mailer:1025`), container names are prefixed with `APP_NAME` and the published ports are configurable (`HTTP_PORT`, `HTTPS_PORT`, `SERVER_NAME`, `DB_SOCKET`, `PMA_PORT`, `DBGATE_PORT`, `MAILER_SMTP_PORT`, `MAILER_UI_PORT`) so that several projects can run side by side. Local HTTPS mode is enabled with `SERVER_NAME=localhost` (self-signed certificate from Caddy's local authority, `https://127.0.0.1` not supported — a known Docker limitation). A MariaDB healthcheck gates the start of the web server. The classic `php bin/edu start` workflow is unchanged (services only: `docker compose up -d database mailer dbgate phpmyadmin`)

**bug Fixes**

- Profiler: requests served by FrankenPHP were not recorded in the log database — only the built-in PHP server (`php bin/edu start`) filled `var/logs/core_logs.sqlite`, by parsing its console output, without any per-request performance indicator being available. The new `Studoo\EduFramework\Core\Logs\HttpRequestLogger` class now logs **every request handled by the framework (`LoadCouchCore`), whatever the SAPI** (built-in `cli-server`, FrankenPHP, FPM, ...), without ever making the request fail and only in dev mode (`APP_ENV=dev`). The event keeps the built-in server's format (`raw`, `timestamp`, `ip_port`, `status_code`, `method`, `path`) and carries three new keys: `sapi` (the server that handled the request, displayed and filterable in the profiler via the **SAPI** field and the `sapi` parameter of the `/edu-logs` API), `execution_time_ms` and `memory_mb` (execution time and peak memory, measured in the same way as the debug bar, displayed in the log context and in the request banner). Like the Symfony profiler, the log line is **reserved at the start of the request** (`HttpRequestLogger::start()`) and then **completed at the end of the request** (`finish()`): the DevTool block of the debug bar displays the token of the current request and links to the profiler's new **request details** page (`/_debug/profiler#request/{token}`: status, method, URL, IP, SAPI, duration, memory and raw line — the URLs in the request list are clickable and the « Requête » (Request) entry of the side navigation is enabled). Along the way, `LogsService::addLog()` returns the log identifier and the new `LogsService::updateLog()` method completes an existing log. The `php bin/edu start` command no longer writes to the database: it displays the server output in the console (`BufferToServer` remains available to parse a log line from the built-in server). Only requests executed by PHP are logged: static files served directly by the web server no longer are. The database is shared between SAPIs via the Docker volume, with `PRAGMA busy_timeout = 5000` against locks. The profiler's pagination bar (page counter and Previous/Next buttons) is removed: navigation is done through the filters, the « Résultats » (Results) selector (10/20/50/100) and the « 10 derniers » (Last 10) / « Dernier » (Latest) shortcuts (the `page` parameter of the `/edu-logs` API is still supported for programmatic use)

**documentation**

- new [The application in Docker](docs/installation/docker.md): stack architecture (Mermaid diagram), start/stop, environment variables, ports and running several projects side by side, local HTTPS mode (self-signed certificate, `https://127.0.0.1` limitation), checking prerequisites in the container (`php bin/edu check:config`), troubleshooting
- update [Starting the services](docs/installation/start-services.md): MySQL becomes MariaDB, new FrankenPHP service in the ports table, commands per version, fixed the "Install the services directly on your machine" link and the path of dbgate's SQLite connection
- update [The debug bar and the profiler](docs/boost/debug-bar.md): collection of all requests by `HttpRequestLogger` whatever the server (SAPI, execution time and memory per request), request token in the DevTool block, new request details page (`#request/{token}`), profiler available on both servers (`http://localhost:8042/_debug/profiler` and `https://localhost/_debug/profiler`), limitations (static files not logged, Docker network IP, FrankenPHP worker mode); logging of the error message with the request (`error_message` key) and display on the details page; list of development services (clickable URLs) in the DEV block panel; SQL queries per HTTP request: SQL block of the debug bar (number of queries, cumulative time, slowest query, link to the SQL view), new SQL view of the profiler (`#sql/{token}`: chronological table, identical-queries badge, share of the HTTP request time, access from the request details), how the collection works (`PdoFactory`/`TraceablePDO`/`TraceablePDOStatement`/`SqlQueryLogger`, dev only), new `/edu-sql-logs` endpoint (`token` parameter, response format with `groups`), `serv_sql_logs` table in the log storage and limitations (queries executed after rendering not counted in the bar's block, no collection in production)
- update [HTTP errors](docs/boost/http-error.md): in dev mode, the exception behind the error page is also logged with the request

## v2.6.3 - 15/10/2026

**bug Fixes**

- Updated `zircote/swagger-php` (4.x-dev → 5.8.*): the bundled version was not compatible with PHP 8.4 and above — the `vendor/bin/openapi` command displayed the error `Constant E_STRICT is deprecated`, followed by many `SplObjectStorage` warnings under PHP 8.5, and required a PHP workaround script to generate the specification. Generation (CLI and programmatic) now works without errors or warnings. No impact on application code: the `OpenApi\Attributes` attributes (`Get`, `Post`, `Response`, `Parameter`, `Info`) and the `OpenApi\Generator` class are unchanged, and the code generated by `make:api` is unchanged

## v2.6.2 - 15/10/2026

**new features**

- Documentation: Mermaid support (automatic light/dark theme) and 9 diagrams faithful to the framework's code — the CSRF diagram becomes a sequence diagram (replacing the ASCII one); new flowcharts: lifecycle of an MVC request, lifecycle of a controller, HTTP error pipeline, flow from the logs to the profiler, URL generation from a route name; new class diagrams: CRUD (VilleController / VilleRepository / Ville / DatabaseService) and DatabaseService connection (mysql, mariadb, sqlite adapters); sequence diagram of the PRG (Post/Redirect/Get) pattern. The static controller.png/svg diagrams are removed (the .excalidraw source is kept)

## v2.6.1 - 15/10/2026

**new features**

- Documentation: migration from MkDocs to [ProperDocs](https://github.com/ProperDocs/properdocs), the maintained fork of MkDocs 1.x — MkDocs has not been maintained since August 2024 and its repository is closed to outside contributions. ProperDocs is a drop-in replacement: the Material theme and all plugins (literate-nav, git-committers, git-revision-date-localized, social, offline, search) remain unchanged. The `mkdocs build`/`mkdocs serve` commands become `properdocs build`/`properdocs serve` (GitHub Pages CI, `start-doc` task of the TaskFile, contributor instructions) and the `mkdocs` dependency becomes `properdocs` in requirements.txt

## v2.6.0 - 14/10/2026

**new features**

- New `CsrfService` service to protect forms against CSRF (Cross-Site Request Forgery) attacks using the "Synchronizer Token" pattern: random token (CSPRNG) scoped by route name, comparison protected against timing attacks (`hash_equals`), token rotation after each successful validation. New Twig function `csrf_token('nom_route')` to generate the form's hidden field and `Request::isCsrfTokenValid('nom_route')` method for validation in the controller (the token can also be sent in the `X-CSRF-TOKEN` HTTP header for AJAX calls). Application demo on the `/medecin/import` route and full documentation in [docs/build/csrf.md](docs/build/csrf.md)

## v2.5.0 - 08/10/2026

**new features**

- [#149](https://github.com/studoo-app/edu-framework/issues/149) New `php bin/edu make:entity` command: generates the entity (`app/Entity`) and its repository (`app/Repository`) — interactive mode or `--fields` option, typed camelCase fluent getters and setters, hydration with casts in the repository
- [#150](https://github.com/studoo-app/edu-framework/issues/150) The framework's identity settings (name, version, date_version, php_version) can be customised via the `eduframe.yml` file at the root of the framework (read from `vendor/` in projects) — no more need to edit `ConfigCore.php`, explicit `ErrorConfigException` if the file is invalid
- [#76](https://github.com/studoo-app/edu-framework/issues/76) Styled HTTP error pages (404, 405, 403, 500): standalone, styled templates in `app/Template/error/`, new `HttpError403Controller`, the `ErrorHttpStatusException` class lets you raise an HTTP error from a controller (Example: 403 forbidden), any unhandled exception displays the 500 page with the exception message in development mode (hidden in production). The `http-Default.html.twig` template becomes `http-500.html.twig`. The framework name is no longer displayed on error pages (title and footer)

**bug Fixes**

- [#76](https://github.com/studoo-app/edu-framework/issues/76) Fixed the debug bar display: global styles of the host page (e.g. `a { margin-top: 1.5rem; }`) no longer break the alignment of the bar's blocks — CSS reset on the toolbar links, which is now immune to the application's stylesheets

## v2.4.0 - 08/10/2026

**new features**

- A controller can now handle several routes through several methods: the `controller` key of the "app/Config/routes.yaml" file accepts the `Controller\VilleController::index` syntax. Without an explicit method, the `execute()` method is called as before (100% backward compatible)
- The called method is validated by the framework (public, non-static, Request-typed parameter, string|null return type) and throws an `ErrorControllerException` with an explicit message in case of error
- [#75](https://github.com/studoo-app/edu-framework/issues/75) Handling of uploaded files (`$_FILES`) in `Request`: automatic normalisation of the structure (single field and multi-file), `hasFile()`, `getFile()`, `getFiles()`, `isValid()`, `getExtension()` and `move()` methods, application demo `/medecin/import` and full documentation
- [#64](https://github.com/studoo-app/edu-framework/issues/64) TWIG cache enabled: compiled templates are stored in `var/cache/twig` (new `cache_path` configuration key), modified templates are recompiled automatically (`auto_reload`)
- [#65](https://github.com/studoo-app/edu-framework/issues/65) New `php bin/edu cache:clear` command to delete the application cache (`var/cache` folder)
- Documentation: new section "One controller, several routes" in [docs/build/controller-edu.md](docs/build/controller-edu.md)

**bug Fixes**

- The routes configuration file is checked before being read: an `ErrorRouteConfigNotExistException` with an explicit message (expected path, `route_config_path` configuration, case sensitivity on Linux) replaces the Yaml component's fatal error when "routes.yaml" cannot be found

## v2.3.2 - 05/10/2026

**new features**

- Add documentation for building APIs and CRUD operations @bfoujols

**bug Fixes**

- [#143](https://github.com/studoo-app/edu-framework/issues/143) Update the sqlite and log paths to use relative paths @bfoujols
- fix: update the PHP version check to 8.4 and adjust the error messages @bfoujols
- test: replace sha1 with hash('sha256', ...) in FastRouteCoreTest @bfoujols

> Release notes for v2.3.2
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.3.2](https://github.com/studoo-app/edu-framework/milestone/21)

<br>

## v2.3.1 - 05/10/2026

**bug Fixes**

- [#143](https://github.com/studoo-app/edu-framework/issues/143) Update the sqlite and log paths to use relative paths @bfoujols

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

- new [Migrating from version 2.2 to version 2.3](docs/migrate/migration-2_2-2_3.md)
- new [The debug bar and the profiler](docs/boost/debug-bar.md)
- update [Start/Stop the application](docs/installation/start-application.md): options of the `start` command
- update [How to install the services](docs/installation/start-services.md): MailPit and dbgate
- update [Before you start](docs/installation/prerequis.md): `pdo_sqlite` extension and PHP 8.4 minimum
- update [The project directory structure](docs/build/arborescence.md): fix to the `compose.yaml` file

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
> [https://github.com/studoo-app/edu-framework/milestone/v2.2.1](https://github.com/studoo-app/edu-framework/milestone/18)

<br>

## v2.2.0 - 08/08/2024

**new features**

- [#112](https://github.com/studoo-app/edu-framework/issues/112) Implement OpenAPI @bfoujols

**bug Fixes**

- [#114](https://github.com/studoo-app/edu-framework/issues/114) Update PHP version 8.1 -> 8.2 @bfoujols
- [#116](https://github.com/studoo-app/edu-framework/pull/116) Add Tests for OpenAPI, Command Cli @bfoujols

> Release notes for v2.2.0
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.2.0](https://github.com/studoo-app/edu-framework/milestone/17)

<br>

## v2.1.0 - 20/06/2024

**new features**

- [#87](https://github.com/studoo-app/edu-framework/issues/87) Rebuild a URL from a route name with getNameToPath()
- [#39](https://github.com/studoo-app/edu-framework/issues/39) SQLite support
- [#105](https://github.com/studoo-app/edu-framework/issues/105) New documentation [https://studoo-app.github.io/edu-framework](https://studoo-app.github.io/edu-framework)
- [#86](https://github.com/studoo-app/edu-framework/issues/86) Implement codeSpace by GitHub

**bug Fixes**

- [#96](https://github.com/studoo-app/edu-framework/issues/96) Problem installing phpunit 11 @pbentura @RaphaelBensoussan
- [#92](https://github.com/studoo-app/edu-framework/issues/92) Unit test problem on FastRouteCore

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

- [#88](https://github.com/studoo-app/edu-framework/issues/88) Fixed the problem with DatabaseService on the command line

> Release notes for v2.0.1
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.0.1](https://github.com/studoo-app/edu-framework/milestone/14)

  <br>

## v2.0.0 - 06/04/2024

**new features**

- [#73](https://github.com/studoo-app/edu-framework/issues/73) added the `php bin/edu make:api` command to generate an API controller
- [#70](https://github.com/studoo-app/edu-framework/issues/70) added the `php bin/edu make:command` command to generate a console command
- [#59](https://github.com/studoo-app/edu-framework/issues/59) added a default page on the route

**deprecations**

- [#68](https://github.com/studoo-app/edu-framework/issues/68) Removed the old Docker configurations
- [#72](https://github.com/studoo-app/edu-framework/issues/72) Bootstrap 5.3 Clean

**bug Fixes**

- [#83](https://github.com/studoo-app/edu-framework/issues/83) Docker compose.yaml: version is obsolete
- [#78](https://github.com/studoo-app/edu-framework/issues/78) Debug bar in error pages

**documentation**

- New interface and organisation by chapter
- new [Request: handling HTTP requests](https://studoo-app.github.io/edu-framework/boost/resquet.html)
- update [How to install EduFrame](https://studoo-app.github.io/edu-framework/build/index.html): New installation per version
- update [How to install the services](https://studoo-app.github.io/edu-framework/installation/index.html): Docker refactoring
- update [Directory structure](https://studoo-app.github.io/edu-framework/installation/index.html): New v2.0 structure
- update [How to create a controller](https://studoo-app.github.io/edu-framework/build/index.html): More detail
- update [How to handle a POST in a controller](https://studoo-app.github.io/edu-framework/build/index.html): More detail

> Release notes for v2.0.0
>
> [https://github.com/studoo-app/edu-framework/milestone/v2.0.0](https://github.com/studoo-app/edu-framework/milestone/11?closed=1)

  <br>

## v1.2.0 - 25/03/2024

**new features**

- [#66](https://github.com/studoo-app/edu-framework/issues/66) added the `php bin/edu start` command to start the development server
- [#62](https://github.com/studoo-app/edu-framework/issues/62) added the `php bin/edu check:config` command to check the framework configuration
- [#26](https://github.com/studoo-app/edu-framework/issues/26) Implement PHPDebugBar

**bug fixes**

- [#81](https://github.com/studoo-app/edu-framework/issues/81) Problem retrieving dynamic variables passed in the route via {}

> Release notes for v1.2.0
>
> [https://github.com/studoo-app/edu-framework/milestone/v1.2.0](https://github.com/studoo-app/edu-framework/milestone/11?closed=1)

  <br>

## v1.1.0 - 03/2024

Beta version of the debug bar with the following features:

- Debug bar in beta in the development environment
- Docker overhaul for installing the services
- Minor bug fixes
  - Docker: fix for the network of the Mydql and PhpMyAdmin services

## v1.0.0 - 2024

Final version of the framework with the following features:

- Controller creation via the `php bin/edu make:controller` command

## v0.6.0 - 2023

Stable version of the framework with the following features:

- Controller creation
- Template creation
- Route creation
- Database setup

## v0.5.0 - 2023

Development versions of the framework with the following features:

- Setup and design of the framework architecture (MVC)
- several POCs of the MVC layers
- Unit tests
- Setup of the framework documentation (Writerside)
- Framework configuration management (DotEnv)
- Dependency management (Composer)
- Service management (Docker)

## v0.1.0 - 2022

Start of the Edu Framework project
