# Run the tests automatically with GitHub Actions (CI)

## Introduction

In the [Test your application](tests-unitaires.md) page, you run the tests **by hand** with `php vendor/bin/phpunit`. The risk: forgetting to run them before pushing your code, or pushing code that works on your computer but not elsewhere.

**Continuous Integration** (CI) solves this problem: on every `git push` and every *pull request*, a GitHub server fetches the code, installs the project and runs **all** the tests. The result (green or red) is displayed on the commit and on the pull request.

```mermaid
flowchart LR
    D(["Developer"]) -->|"git push"| G["GitHub"]
    G -->|"triggers the workflow"| S1
    subgraph RUN["Ubuntu runner (virtual machine)"]
        direction TB
        S1["1. Fetch the code"] --> S2["2. Install PHP 8.4"]
        S2 --> S3["3. composer install"]
        S3 --> S4["4. phpunit"]
    end
    S4 -->|"✅ or ❌"| G
```

This page is split into two parts:

| Part | What we build | Level |
|------|---------------|-------|
| [Part 1](#part-1-unit-tests-in-the-ci) | A workflow that runs the unit tests (SQLite database) on every push | Beginner |
| [Part 2](#part-2-testing-with-real-databases) | The same tests on MariaDB and PostgreSQL, then the tests of the Redis cache and of MongoDB | Advanced |

### Vocabulary

| Term | Definition |
|------|------------|
| **Workflow** | The YAML file that describes the automation, in the `.github/workflows/` folder |
| **Event** | What triggers the workflow: `push`, `pull_request`... |
| **Job** | A set of steps run on the same machine |
| **Step** | A step of the job: a command (`run`) or an action (`uses`) |
| **Runner** | The virtual machine (Ubuntu) provided by GitHub that runs the job |
| **Action** | A ready-to-use step, published on GitHub (Example: `actions/checkout`) |
| **Service** | A Docker container started next to the job (a database, Redis...) |

## Prerequisites

!!! info "Required reading"

    - [Test your application (unit tests)](tests-unitaires.md): the `VilleTest` test and the `VilleRepository` test must pass **on your computer**
    - [How to version your project](../installation/versionning.md): the project must be a Git repository published on GitHub

The `composer.lock` file must be **versioned**: it guarantees that the CI installs exactly the same library versions as you.

Also check that the `.gitignore` file contains the test database and the PHPUnit cache:

```
/var/sqlite/test.sqlite
.phpunit.cache/
```

## Part 1: unit tests in the CI

### Step 1: check that the tests pass locally

The CI only replays what you do on your computer. Before writing the workflow, run the tests:

```shell
php vendor/bin/phpunit --testdox
```

!!! success "Example output (excerpt)"

    ```text
    PHPUnit 13.4.6 by Sebastian Bergmann and contributors.

    Ville (Tests\Entity\Ville)
     ✔ Les getters renvoient les valeurs du constructeur
     ✔ Une ville de moins de 100000 habitants nest pas une grande ville
     ✔ Est grande ville with village
     ✔ Est grande ville with juste sous la limite
     ✔ Est grande ville with exactement la limite
     ✔ Est grande ville with grande ville

    OK (6 tests, 9 assertions)
    ```

!!! warning "If a test fails locally"

    Fix it **before** going further: a workflow that runs tests that are already red teaches nothing.

### Step 2: create the workflow

Create the `.github/workflows/tests.yml` file at the root of the project (the folder names start with a dot):

```yaml
name: Tests

# Events that trigger the workflow
on:
  push:
    branches: [ main ]
  pull_request:
    branches: [ main ]

jobs:
  phpunit:
    name: Unit tests
    runs-on: ubuntu-latest

    steps:
      - name: Fetch the code
        uses: actions/checkout@v4

      - name: Install PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite
          coverage: none

      - name: Validate composer.json
        run: composer validate --no-check-publish

      - name: Cache the Composer dependencies
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-8.4-${{ hashFiles('composer.lock') }}

      - name: Install the dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Create the working folders
        run: mkdir -p var/cache var/sqlite

      - name: Run the tests
        run: php vendor/bin/phpunit --testdox
```

!!! danger "Indentation matters"

    In YAML, indentation defines the structure of the file: use **spaces, never tabs**. An indentation shifted by a single space makes the workflow invalid.

Explanations, step by step:

| Step | Role |
|------|------|
| `on: push / pull_request` | The workflow runs on every push to `main` and on every pull request to `main` |
| `runs-on: ubuntu-latest` | The job runs on a brand new, empty Ubuntu machine, destroyed at the end |
| `actions/checkout` | Copies the repository code onto the machine (it contains nothing at the start) |
| `shivammathur/setup-php` | Installs PHP 8.4 and the extensions: `pdo_sqlite` for the test database, `mbstring` for UTF-8 strings. `coverage: none` disables Xdebug, useless here and slowing the tests down |
| `composer validate` | Checks that `composer.json` is valid and that `composer.lock` is up to date |
| `actions/cache` | Keeps the `vendor` folder from one run to the next, as long as `composer.lock` does not change: the following runs are faster |
| `composer install` | Installs the libraries, including PHPUnit (`require-dev`) |
| `mkdir -p var/...` | The `var` folder is not versioned: we create the folders of the Twig cache and of the SQLite database |
| `phpunit --testdox` | Runs the tests. If a test fails, the command returns an error and **the job turns red** |

!!! info "Why declare the extensions?"

    On your computer, `pdo_sqlite` may already be enabled. The runner is a brand new machine: everything the project needs must be **written** in the workflow. That is the point of the CI: if the project works in the CI, it does not depend on a hidden configuration of your computer.

### Step 3: push and read the result

```shell
git add .github
git commit -m "ci: run the unit tests with GitHub Actions"
git push
```

On GitHub, open the **Actions** tab of the repository: the **Tests** workflow is running (🟡), then successful (✅) or failed (❌). Click on the run, then on the **Unit tests** job to read the output of each step, as in your terminal.

!!! question "Your turn"

    - Which event triggered the run?
    - Re-run the workflow (**Re-run all jobs** button): is the "Install the dependencies" step faster? Why?

### Step 4: break the build on purpose

A test is only worth something if it **fails when the code is wrong**. Let's check that the CI blocks an error.

1. Create a branch and introduce a bug in `app/Entity/Ville.php`:

    ```shell
    git switch -c feature/bug
    ```

    ```diff
     public function estGrandeVille(): bool
     {
    -    return $this->nombre_habitant >= 100000;
    +    return $this->nombre_habitant > 1000;
     }
    ```

2. Push the branch:

    ```shell
    git commit -am "feat: new big city rule"
    git push -u origin feature/bug
    ```

3. On GitHub, open a **pull request** from `feature/bug` to `main`.

The pull request displays the CI result: **Some checks were not successful**. In the job details, PHPUnit shows the failing DataProvider case:

```text
1) Tests\Entity\VilleTest::testEstGrandeVille with data set "juste sous la limite" (99999, false)
Failed asserting that true is identical to false.
```

!!! question "Your turn"

    Fix the bug on the `feature/bug` branch and push the fix: what happens to the status of the pull request?

### Step 5: protect the main branch

For now, the red pull request can still be merged. Let's make the CI **mandatory**:

1. In the GitHub repository: **Settings** → **Branches** → **Add branch ruleset** (or **Add branch protection rule**)
2. Target: the `main` branch
3. Tick **Require a pull request before merging**
4. Tick **Require status checks to pass**, then add the **Unit tests** check (the job `name`)

From now on, the **Merge** button stays blocked until the tests are green: nobody can break `main` by mistake anymore, not even you.

!!! tip "The check does not appear in the list?"

    GitHub only suggests checks that have **already run** on the repository: run the workflow once (step 3), then come back to the settings.

### Step 6: useful improvements

#### Test several PHP versions

A **matrix** runs the same job for each value of a list: here, PHP 8.4 and 8.5.

```diff
   phpunit:
-    name: Unit tests
+    name: Unit tests (PHP ${{ matrix.php }})
     runs-on: ubuntu-latest
+    strategy:
+      matrix:
+        php: [ '8.4', '8.5' ]

     steps:
       [...]
       - name: Install PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
-          php-version: '8.4'
+          php-version: ${{ matrix.php }}
           extensions: mbstring, pdo_sqlite
           coverage: none
       [...]
           path: vendor
-          key: ${{ runner.os }}-php-8.4-${{ hashFiles('composer.lock') }}
+          key: ${{ runner.os }}-php-${{ matrix.php }}-${{ hashFiles('composer.lock') }}
```

The check name changes (`Unit tests (PHP 8.4)`, `Unit tests (PHP 8.5)`): update the protection of the `main` branch.

#### Measure code coverage

**Coverage** gives the percentage of lines of the `app` folder executed by the tests (`<source>` section of the `phpunit.xml` file).

```diff
       - name: Install PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
           extensions: mbstring, pdo_sqlite
-          coverage: none
+          coverage: xdebug
       [...]
       - name: Run the tests
-        run: php vendor/bin/phpunit --testdox
+        run: php vendor/bin/phpunit --testdox --coverage-text
```

!!! note "100% coverage proves nothing"

    An executed line is not necessarily a line **checked** by an assertion. Coverage is mostly useful to spot code that is **never** tested.

#### Display a badge in the README

Add this line to the `README.md` file (replace `<account>` and `<repository>`):

```markdown
![Tests](https://github.com/<account>/<repository>/actions/workflows/tests.yml/badge.svg)
```

## Part 2: testing with real databases

!!! warning "Advanced level"

    This part assumes that part 1 works. It builds on the [Building the CRUD](dataservice-select.md), [Caching data with Redis](cache-redis.md) and [Storing documents with MongoDB](mongodb.md) pages.

### The principle: service containers

In part 1, the repository tests use a **SQLite** database: a simple file, without a server. In production, your application may use **MariaDB** or **PostgreSQL**. Yet some queries behave differently from one database to another (types, auto-increment, date functions...): you must therefore also test on the real database.

GitHub Actions can start **Docker containers** next to the job, with the `services` section. The job reaches them through `127.0.0.1` and the published port, like a server installed on the machine.

```mermaid
flowchart LR
    subgraph R["Ubuntu runner"]
        direction TB
        J["Job: phpunit"]
        M[("mariadb<br>127.0.0.1:3306")]
        P[("postgres<br>127.0.0.1:5432")]
        RD[("redis<br>127.0.0.1:6379")]
        MG[("mongo<br>127.0.0.1:27017")]
        J --> M
        J --> P
        J --> RD
        J --> MG
    end
```

### Step 1: make the test database configurable

The repository test hard-codes `DB_TYPE=sqlite`. We make it configurable with environment variables **dedicated to the tests**, prefixed with `TEST_`:

- without a `TEST_DB_TYPE` variable (on your computer), the tests use SQLite, as before;
- in the CI, the `TEST_DB_*` variables point to the MariaDB or PostgreSQL server.

!!! danger "Why TEST_ variables and not DB_?"

    In the Docker container of the application, the `DB_*` variables point to your **development** database. The test's `setUp()` drops and recreates the `ville` table: with `DB_*`, running the tests in Docker **would erase your data**. The `TEST_*` variables are never set by accident.

Create the `tests/DatabaseTestCase.php` file, a base class shared by the tests that need the database:

```php
<?php

namespace Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\Service\DatabaseService;

/**
 * Test database: SQLite by default (var/sqlite/test.sqlite),
 * or the server described by the TEST_DB_* variables (MariaDB, MySQL, PostgreSQL)
 */
abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    /**
     * Run BEFORE each test: we start again from a known ville table
     */
    protected function setUp(): void
    {
        $type = getenv('TEST_DB_TYPE') ?: 'sqlite';

        // $_ENV takes precedence over the process environment: it replaces the .env
        $_ENV['DB_TYPE'] = $type;
        $_ENV['DB_NAME'] = getenv('TEST_DB_NAME') ?: 'test';
        $_ENV['DB_HOST'] = getenv('TEST_DB_HOST') ?: '127.0.0.1';
        $_ENV['DB_SOCKET'] = getenv('TEST_DB_PORT') ?: '';
        $_ENV['DB_USER'] = getenv('TEST_DB_USER') ?: '';
        $_ENV['DB_PASSWORD'] = getenv('TEST_DB_PASSWORD') ?: '';

        new DatabaseService();
        $this->pdo = DatabaseService::getConnect();

        // Fixtures: the auto-increment syntax depends on the database
        $this->pdo->exec('DROP TABLE IF EXISTS ville');
        $this->pdo->exec(match ($type) {
            'sqlite' => 'CREATE TABLE ville (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                code_postal TEXT,
                nombre_habitant INTEGER
            )',
            'pgsql' => 'CREATE TABLE ville (
                id SERIAL PRIMARY KEY,
                nom VARCHAR(255) NOT NULL,
                code_postal VARCHAR(10),
                nombre_habitant INT
            )',
            default => 'CREATE TABLE ville (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(255) NOT NULL,
                code_postal VARCHAR(10),
                nombre_habitant INT
            )',
        });
        $this->pdo->exec("INSERT INTO ville (nom, code_postal, nombre_habitant) VALUES ('Paris', '75000', 2200000)");
        $this->pdo->exec("INSERT INTO ville (nom, code_postal, nombre_habitant) VALUES ('Lyon', '69000', 500000)");
    }
}
```

Then the repository test extends this class: its `setUp()` goes away.

```diff
 namespace Tests\Repository;

 use Entity\Ville;
-use PHPUnit\Framework\TestCase;
 use Repository\VilleRepository;
-use Studoo\EduFramework\Core\Service\DatabaseService;
+use Tests\DatabaseTestCase;

-class VilleRepositoryTest extends TestCase
+class VilleRepositoryTest extends DatabaseTestCase
 {
-    protected function setUp(): void
-    {
-        [...]
-    }
-
     public function testGetVillesRenvoieToutesLesVilles(): void
     {
         [...]
```

Explanations:

- `getenv('TEST_DB_TYPE') ?: 'sqlite'` reads the environment variable; if it is missing or empty, the default value is `sqlite`.
- `match` picks the `CREATE TABLE` according to the database: `AUTOINCREMENT` in SQLite, `AUTO_INCREMENT` in MariaDB / MySQL, `SERIAL` in PostgreSQL. The repository queries (`SELECT`, `INSERT`...) do not change.
- The class is `abstract` and its name does not end with `Test`: PHPUnit does not run it on its own, it is only a base for the other tests.

Run the tests locally again: nothing changes, they still use SQLite.

### Step 2: test on MariaDB

Add a second job, `integration`, at the end of the `.github/workflows/tests.yml` file:

```yaml
  integration:
    name: Integration tests
    runs-on: ubuntu-latest
    # No need to start the databases if the unit tests already fail
    needs: phpunit

    services:
      mariadb:
        image: mariadb:11
        env:
          MARIADB_ROOT_PASSWORD: test
          MARIADB_DATABASE: app_test
        ports:
          - 3306:3306
        options: >-
          --health-cmd "healthcheck.sh --connect --innodb_initialized"
          --health-interval 5s
          --health-timeout 5s
          --health-retries 10

    steps:
      - name: Fetch the code
        uses: actions/checkout@v4

      - name: Install PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite, pdo_mysql
          coverage: none

      - name: Install the dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Create the working folders
        run: mkdir -p var/cache var/sqlite

      - name: Tests on MariaDB
        env:
          TEST_DB_TYPE: mariadb
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 3306
          TEST_DB_USER: root
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox
```

Explanations:

| Element | Role |
|---------|------|
| `needs: phpunit` | The job waits for the `phpunit` job to succeed: no database started for nothing |
| `services.mariadb.image` | The Docker image of the server, as in `compose.yaml` |
| `services.mariadb.env` | The image variables: root password and `app_test` database created at startup |
| `ports: 3306:3306` | The container port is published on the runner: the job connects to it through `127.0.0.1:3306` |
| `options: --health-cmd` | GitHub waits for the server to **answer** before running the steps. Without it, the first tests would fail with `Connection refused` while MariaDB is starting |
| `pdo_mysql` | The PHP extension of the MySQL / MariaDB driver |
| `env:` of the step | The `TEST_DB_*` variables read by `DatabaseTestCase` |

!!! info "A password in clear text?"

    This password protects a **throwaway** database, created for the duration of the job and then destroyed: it can be written in the workflow. For real sensitive data (an API key, a production password), use the repository **secrets** (`${{ secrets.NAME }}`, **Settings** → **Secrets and variables** → **Actions** menu).

### Step 3: test on PostgreSQL

!!! warning "Warning"

    The `pgsql` type of [DatabaseService](dataservice.md) is available from Edu Framework v2.19.0.

We add the `postgres` service to the same job, then a step that runs the tests again with other `TEST_DB_*` variables.

```diff
     services:
       mariadb:
         [...]
+      postgres:
+        image: postgres:17
+        env:
+          POSTGRES_USER: test
+          POSTGRES_PASSWORD: test
+          POSTGRES_DB: app_test
+        ports:
+          - 5432:5432
+        options: >-
+          --health-cmd "pg_isready -U test -d app_test"
+          --health-interval 5s
+          --health-timeout 5s
+          --health-retries 10

     steps:
       [...]
       - name: Install PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
-          extensions: mbstring, pdo_sqlite, pdo_mysql
+          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql
           coverage: none
       [...]
+
+      - name: Tests on PostgreSQL
+        env:
+          TEST_DB_TYPE: pgsql
+          TEST_DB_HOST: 127.0.0.1
+          TEST_DB_PORT: 5432
+          TEST_DB_USER: test
+          TEST_DB_PASSWORD: test
+          TEST_DB_NAME: app_test
+        run: php vendor/bin/phpunit --testdox
```

!!! question "Your turn"

    Add to the `VilleRepository` a `getLibelles()` method that returns "Paris (75000)" with the query `SELECT nom || ' (' || code_postal || ')' AS libelle FROM ville`, then test it. In SQLite and PostgreSQL, `||` joins two strings; in MariaDB, it is a **logical OR**! On which database does the test fail? This is exactly the kind of error that SQLite alone does not detect.

### Step 4: test the Redis cache

The [Redis cache](cache-redis.md) adds two methods to the `VilleRepository`: `syncCache()` copies the cities into Redis, `getVillesFromCache()` reads them back without any SQL query. Let's test this round trip.

Create the `tests/Repository/VilleCacheTest.php` file:

```php
<?php

namespace Tests\Repository;

use Repository\VilleRepository;
use Studoo\EduFramework\Core\Cache\CacheService;
use Tests\DatabaseTestCase;

class VilleCacheTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        // Test database with Paris and Lyon (DatabaseTestCase)
        parent::setUp();

        // Test Redis cache: a dedicated prefix isolates the test keys
        $_ENV['CACHE_DRIVER'] = 'redis';
        $_ENV['CACHE_PREFIX'] = 'test:';
        $_ENV['REDIS_HOST'] = getenv('TEST_REDIS_HOST') ?: '127.0.0.1';
        $_ENV['REDIS_PORT'] = getenv('TEST_REDIS_PORT') ?: '6379';
        $_ENV['REDIS_PASSWORD'] = '';
        $_ENV['REDIS_DB'] = '0';
        // The cache is recreated from the variables above
        CacheService::setCache(null);

        try {
            CacheService::getRedis()->ping();
        } catch (\Throwable $exception) {
            $this->markTestSkipped('Test Redis server unreachable: ' . $exception->getMessage());
        }

        // Start again from an empty cache: only the test:* keys are deleted
        CacheService::getCache()->clear();
    }

    public function testLeCacheEstVideAvantLaSynchronisation(): void
    {
        $this->assertNull((new VilleRepository())->getVillesFromCache());
    }

    public function testSyncCacheCopieLesVillesDansRedis(): void
    {
        $repository = new VilleRepository();

        $total = $repository->syncCache();
        $villes = $repository->getVillesFromCache();

        $this->assertSame(2, $total);
        $this->assertCount(2, $villes);
        $this->assertSame('Paris', $villes[0]->getNom());
    }

    public function testLaLectureDuCacheNeDependPlusDeLaBase(): void
    {
        $repository = new VilleRepository();
        $repository->syncCache();

        // The database is emptied AFTER the synchronisation...
        $this->pdo->exec('DELETE FROM ville');

        // ... but the cache still holds the 2 cities
        $this->assertCount(2, $repository->getVillesFromCache());
    }
}
```

Explanations:

- `parent::setUp()` prepares the test database (SQLite or `TEST_DB_*`): `syncCache()` reads the cities from the database before writing them into Redis.
- `CacheService::setCache(null)` forces the framework to recreate the cache with the test variables.
- `markTestSkipped()` **skips** the test if Redis is not running: on your computer without Redis, PHPUnit shows `S` (*skipped*) instead of an error.
- `clear()` only deletes the keys starting with the `test:` prefix: the data of other applications is never touched.
- The last test checks the **role** of the cache: once synchronised, the list is read without the database.

In the workflow, add the `redis` service and the `TEST_REDIS_*` variables. Set at the **job** level, they apply to all the steps:

```diff
   integration:
     name: Integration tests
     runs-on: ubuntu-latest
     needs: phpunit
+    env:
+      TEST_REDIS_HOST: 127.0.0.1
+      TEST_REDIS_PORT: 6379

     services:
       [...]
+      redis:
+        image: redis:8-alpine
+        ports:
+          - 6379:6379
+        options: >-
+          --health-cmd "redis-cli ping"
+          --health-interval 5s
+          --health-timeout 3s
+          --health-retries 5
```

Redis needs no PHP extension: the framework uses the Predis library, written in PHP and already installed by `composer install`.

!!! tip "Watch out for skipped tests"

    In the CI, a skipped test is a test that **checks nothing**. If the PHPUnit summary shows `Skipped: 3` in the `integration` job, the Redis service was not reachable: check its port and the `TEST_REDIS_*` variables.

### Step 5: test MongoDB

The [Storing documents with MongoDB](mongodb.md) page creates the `VilleDocumentRepository`: `importFromSql()` copies the cities from the SQL database into the `villes` collection, `addMonument()` adds a monument to a city.

Create the `tests/Repository/VilleDocumentRepositoryTest.php` file:

```php
<?php

namespace Tests\Repository;

use Repository\VilleDocumentRepository;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Tests\DatabaseTestCase;

class VilleDocumentRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        // mongodb extension or mongodb/mongodb library missing: test skipped
        $erreur = MongoService::requirementError();
        if ($erreur !== null) {
            $this->markTestSkipped($erreur);
        }

        // SQL test database with Paris and Lyon (DatabaseTestCase)
        parent::setUp();

        // Document database dedicated to the tests
        $_ENV['MONGODB_URI'] = getenv('TEST_MONGODB_URI') ?: 'mongodb://127.0.0.1:27017';
        $_ENV['MONGODB_DB'] = 'app_test';
        MongoService::setClient(null);

        try {
            MongoService::getDatabase()->command(['ping' => 1]);
        } catch (\Throwable $exception) {
            $this->markTestSkipped('Test MongoDB server unreachable: ' . $exception->getMessage());
        }

        // Start again from an empty collection
        MongoService::getCollection('villes')->drop();
    }

    public function testImportFromSqlCopieLesVilles(): void
    {
        $repository = new VilleDocumentRepository();

        $this->assertSame(2, $repository->importFromSql());
        $this->assertCount(2, $repository->findAll());
    }

    public function testUnSecondImportNeCreePasDeDoublon(): void
    {
        $repository = new VilleDocumentRepository();

        $repository->importFromSql();
        $repository->importFromSql();

        // upsert: existing documents are updated, not duplicated
        $this->assertCount(2, $repository->findAll());
    }

    public function testAddMonumentAjouteLeMonumentALaVille(): void
    {
        $repository = new VilleDocumentRepository();
        $repository->importFromSql();

        // Paris has the identifier 1 in the SQL test database
        $this->assertTrue($repository->addMonument(1, 'Tour Eiffel'));

        // findAll() sorts by name: Lyon then Paris
        $villes = $repository->findAll();
        $this->assertSame('Paris', $villes[1]['nom']);
        $this->assertSame(['Tour Eiffel'], $villes[1]['monuments']);
    }
}
```

Explanations:

- `MongoService::requirementError()` checks that the PHP `mongodb` extension and the `mongodb/mongodb` library are installed. With the local server (`php bin/edu start`), the extension is missing: the tests are skipped instead of failing.
- `MongoService::setClient(null)` forces the framework to recreate the client with the test `MONGODB_URI`.
- `drop()` deletes the collection: each test starts from scratch. The collection is recreated with the first saved document.

In the workflow, add the `mongo` service, the `mongodb` extension and the `TEST_MONGODB_URI` variable:

```diff
   integration:
     [...]
     env:
       TEST_REDIS_HOST: 127.0.0.1
       TEST_REDIS_PORT: 6379
+      TEST_MONGODB_URI: mongodb://127.0.0.1:27017

     services:
       [...]
+      mongo:
+        image: mongo:8
+        ports:
+          - 27017:27017
+        options: >-
+          --health-cmd "mongosh --quiet --eval 'db.adminCommand({ping:1}).ok'"
+          --health-interval 10s
+          --health-timeout 5s
+          --health-retries 5

     steps:
       [...]
       - name: Install PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
-          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql
+          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql, mongodb
           coverage: none
```

!!! warning "The mongodb extension in **every** job"

    After `composer require mongodb/mongodb`, the `composer.json` file requires the `ext-mongodb` extension. Without it, `composer install` fails with `ext-mongodb * is missing from your system`. So add `mongodb` to the extensions of the `phpunit` job too (the MongoDB tests are skipped there for lack of a server, but the installation works).

### The complete workflow

Here is the final `.github/workflows/tests.yml` file: the `phpunit` job (part 1) runs the tests on SQLite, then the `integration` job runs all the tests again on MariaDB, then on PostgreSQL, with Redis and MongoDB started.

```yaml
name: Tests

on:
  push:
    branches: [ main ]
  pull_request:
    branches: [ main ]

jobs:
  phpunit:
    name: Unit tests (PHP ${{ matrix.php }})
    runs-on: ubuntu-latest
    strategy:
      matrix:
        php: [ '8.4', '8.5' ]

    steps:
      - name: Fetch the code
        uses: actions/checkout@v4

      - name: Install PHP ${{ matrix.php }}
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ matrix.php }}
          extensions: mbstring, pdo_sqlite, mongodb
          coverage: none

      - name: Validate composer.json
        run: composer validate --no-check-publish

      - name: Cache the Composer dependencies
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-${{ matrix.php }}-${{ hashFiles('composer.lock') }}

      - name: Install the dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Create the working folders
        run: mkdir -p var/cache var/sqlite

      - name: Run the tests
        run: php vendor/bin/phpunit --testdox

  integration:
    name: Integration tests
    runs-on: ubuntu-latest
    needs: phpunit
    env:
      TEST_REDIS_HOST: 127.0.0.1
      TEST_REDIS_PORT: 6379
      TEST_MONGODB_URI: mongodb://127.0.0.1:27017

    services:
      mariadb:
        image: mariadb:11
        env:
          MARIADB_ROOT_PASSWORD: test
          MARIADB_DATABASE: app_test
        ports:
          - 3306:3306
        options: >-
          --health-cmd "healthcheck.sh --connect --innodb_initialized"
          --health-interval 5s
          --health-timeout 5s
          --health-retries 10
      postgres:
        image: postgres:17
        env:
          POSTGRES_USER: test
          POSTGRES_PASSWORD: test
          POSTGRES_DB: app_test
        ports:
          - 5432:5432
        options: >-
          --health-cmd "pg_isready -U test -d app_test"
          --health-interval 5s
          --health-timeout 5s
          --health-retries 10
      redis:
        image: redis:8-alpine
        ports:
          - 6379:6379
        options: >-
          --health-cmd "redis-cli ping"
          --health-interval 5s
          --health-timeout 3s
          --health-retries 5
      mongo:
        image: mongo:8
        ports:
          - 27017:27017
        options: >-
          --health-cmd "mongosh --quiet --eval 'db.adminCommand({ping:1}).ok'"
          --health-interval 10s
          --health-timeout 5s
          --health-retries 5

    steps:
      - name: Fetch the code
        uses: actions/checkout@v4

      - name: Install PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql, mongodb
          coverage: none

      - name: Cache the Composer dependencies
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-8.4-${{ hashFiles('composer.lock') }}

      - name: Install the dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Create the working folders
        run: mkdir -p var/cache var/sqlite

      - name: Tests on MariaDB
        env:
          TEST_DB_TYPE: mariadb
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 3306
          TEST_DB_USER: root
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox

      - name: Tests on PostgreSQL
        env:
          TEST_DB_TYPE: pgsql
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 5432
          TEST_DB_USER: test
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox
```

Do not forget to add the **Integration tests** check to the protection of the `main` branch.

!!! info "If your project does not use every database"

    Keep only the services and steps your application needs: each started service makes the job a few seconds longer. A project without MongoDB needs neither the `mongo` service nor the `mongodb` extension.

### Run the integration tests on your computer

The `TEST_*` variables also work locally, with the services of the `compose.yaml` file. Inside the application container, the servers are reachable through the **service name** (`database`, `redis`, `mongo`):

```shell
docker compose exec \
  -e TEST_REDIS_HOST=redis \
  -e TEST_MONGODB_URI=mongodb://mongo:27017 \
  frankenphp php vendor/bin/phpunit --testdox
```

For MariaDB, first create a test database **separate** from the development database (the password is the `DB_PASSWORD` of the `.env`):

```shell
docker compose exec database mariadb -uroot -pstudoo -e "CREATE DATABASE IF NOT EXISTS app_test"
```

```shell
docker compose exec \
  -e TEST_DB_TYPE=mariadb -e TEST_DB_HOST=database -e TEST_DB_PORT=3306 \
  -e TEST_DB_USER=root -e TEST_DB_PASSWORD=studoo -e TEST_DB_NAME=app_test \
  frankenphp php vendor/bin/phpunit --testdox
```

!!! danger "Never the development database"

    `TEST_DB_NAME` must always point to a database **dedicated to the tests** (`app_test`), never `app_db`: each test drops and recreates the `ville` table.

## Common errors

| Message or symptom | Cause and solution |
|--------------------|--------------------|
| The workflow does not start | The file is not in `.github/workflows/`, or the pushed branch is not listed in `on.push.branches` |
| `Invalid workflow file` / YAML error | A tab or a shifted indentation: only use spaces |
| `Your requirements could not be resolved` | `composer.lock` is not versioned or is out of date: run `composer update --lock` then commit it |
| `ext-mongodb * is missing from your system` | The `mongodb` extension is missing from the `setup-php` `extensions` (in **every** job) |
| `could not find driver` | The PDO extension of the database is missing from `extensions`: `pdo_sqlite`, `pdo_mysql` or `pdo_pgsql` |
| `Connection refused` / `SQLSTATE[HY000] [2002]` | The service was not ready: check `--health-cmd`, the published port (`ports`) and `TEST_DB_HOST=127.0.0.1` |
| `Access denied for user` | `TEST_DB_USER` / `TEST_DB_PASSWORD` do not match the `env` variables of the service |
| Tests marked `Skipped` in the `integration` job | Redis or MongoDB unreachable: check the service and the `TEST_REDIS_*` / `TEST_MONGODB_URI` variables |
| The tests pass locally but not in the CI | A hidden dependency of your computer: an undeclared extension, an unversioned file, a missing `var/...` folder |

## Summary

### The project files

```
├── .github
│   └── workflows
│       └── tests.yml                       # The GitHub Actions workflow
├── tests
│   ├── DatabaseTestCase.php                # Configurable test database (TEST_DB_*)
│   ├── Entity
│   │   └── VilleTest.php                   # Part 1: pure unit test
│   └── Repository
│       ├── VilleRepositoryTest.php         # SQLite, MariaDB, PostgreSQL
│       ├── VilleCacheTest.php              # Redis
│       └── VilleDocumentRepositoryTest.php # MongoDB
└── phpunit.xml
```

### The test variables

| Variable | Role | Default value |
|----------|------|---------------|
| `TEST_DB_TYPE` | `sqlite`, `mariadb`, `mysql` or `pgsql` | `sqlite` |
| `TEST_DB_HOST`, `TEST_DB_PORT` | Address of the database server | `127.0.0.1`, none |
| `TEST_DB_USER`, `TEST_DB_PASSWORD` | Server credentials | none |
| `TEST_DB_NAME` | Test database (`var/sqlite/<name>.sqlite` file with SQLite) | `test` |
| `TEST_REDIS_HOST`, `TEST_REDIS_PORT` | Redis server of the cache tests | `127.0.0.1`, `6379` |
| `TEST_MONGODB_URI` | MongoDB server of the document tests | `mongodb://127.0.0.1:27017` |

### Your turn

- [ ] Create the part 1 workflow and get a first green build
- [ ] Break the build on purpose on a branch, watch the pull request, then fix it
- [ ] Protect the `main` branch with the **Unit tests** check
- [ ] Add the PHP 8.4 / 8.5 matrix and the badge in the `README.md`
- [ ] Create `DatabaseTestCase` and make `VilleRepositoryTest` pass on MariaDB in the CI
- [ ] Add PostgreSQL: do all the tests pass on the first try?
- [ ] Add the Redis cache and MongoDB tests if your project uses them

### Links

- [GitHub Actions documentation](https://docs.github.com/en/actions){:target="_blank"}
- [Service containers](https://docs.github.com/en/actions/use-cases-and-examples/using-containerized-services/about-service-containers){:target="_blank"}
- [The setup-php action](https://github.com/shivammathur/setup-php){:target="_blank"}
