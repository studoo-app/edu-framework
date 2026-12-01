# Lancer les tests automatiquement avec GitHub Actions (CI)

## Introduction

Dans la page [Tester son application](tests-unitaires.md), vous lancez les tests **à la main** avec `php vendor/bin/phpunit`. Le risque : oublier de les lancer avant de pousser son code, ou pousser un code qui fonctionne sur votre poste mais pas ailleurs.

L'**intégration continue** (*Continuous Integration*, CI) règle ce problème : à chaque `git push` et à chaque *pull request*, un serveur de GitHub récupère le code, installe le projet et lance **tous** les tests. Le résultat (vert ou rouge) s'affiche sur le commit et sur la pull request.

```mermaid
flowchart LR
    D(["Développeur"]) -->|"git push"| G["GitHub"]
    G -->|"déclenche le workflow"| S1
    subgraph RUN["Runner Ubuntu (machine virtuelle)"]
        direction TB
        S1["1. Récupérer le code"] --> S2["2. Installer PHP 8.4"]
        S2 --> S3["3. composer install"]
        S3 --> S4["4. phpunit"]
    end
    S4 -->|"✅ ou ❌"| G
```

Cette page est découpée en deux parties :

| Partie | Ce que l'on construit | Niveau |
|--------|-----------------------|--------|
| [Partie 1](#partie-1-les-tests-unitaires-dans-la-ci) | Un workflow qui lance les tests unitaires (base SQLite) à chaque push | Débutant |
| [Partie 2](#partie-2-tester-avec-de-vraies-bases-de-donnees) | Les mêmes tests sur MariaDB et PostgreSQL, puis les tests du cache Redis et de MongoDB | Avancé |

### Le vocabulaire

| Terme | Définition |
|-------|------------|
| **Workflow** | Le fichier YAML qui décrit l'automatisation, dans le dossier `.github/workflows/` |
| **Événement** (*event*) | Ce qui déclenche le workflow : `push`, `pull_request`... |
| **Job** | Un ensemble d'étapes exécutées sur la même machine |
| **Step** | Une étape du job : une commande (`run`) ou une action (`uses`) |
| **Runner** | La machine virtuelle (Ubuntu) fournie par GitHub qui exécute le job |
| **Action** | Une étape prête à l'emploi, publiée sur GitHub (Exemple : `actions/checkout`) |
| **Service** | Un conteneur Docker démarré à côté du job (une base de données, Redis...) |

## Prérequis

!!! info "Lecture obligatoire"

    - [Tester son application (tests unitaires)](tests-unitaires.md) : le test `VilleTest` et le test du `VilleRepository` doivent passer **sur votre poste**
    - [Comment versionner son projet](../installation/versionning.md) : le projet doit être un dépôt Git publié sur GitHub

Le fichier `composer.lock` doit être **versionné** : c'est lui qui garantit que la CI installe exactement les mêmes versions des librairies que vous.

Vérifiez aussi que le fichier `.gitignore` contient la base de test et le cache de PHPUnit :

```
/var/sqlite/test.sqlite
.phpunit.cache/
```

## Partie 1 : les tests unitaires dans la CI

### Étape 1 : vérifier que les tests passent en local

La CI ne fait que rejouer ce que vous faites sur votre poste. Avant d'écrire le workflow, lancez les tests :

```shell
php vendor/bin/phpunit --testdox
```

!!! success "Exemple d'affichage (extrait)"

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

!!! warning "Si un test échoue en local"

    Corrigez-le **avant** de continuer : un workflow qui lance des tests déjà rouges n'apprend rien.

### Étape 2 : créer le workflow

Créer le fichier `.github/workflows/tests.yml` à la racine du projet (les dossiers commencent par un point) :

```yaml
name: Tests

# Événements qui déclenchent le workflow
on:
  push:
    branches: [ main ]
  pull_request:
    branches: [ main ]

jobs:
  phpunit:
    name: Tests unitaires
    runs-on: ubuntu-latest

    steps:
      - name: Récupérer le code
        uses: actions/checkout@v4

      - name: Installer PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite
          coverage: none

      - name: Vérifier le fichier composer.json
        run: composer validate --no-check-publish

      - name: Mettre en cache les dépendances Composer
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-8.4-${{ hashFiles('composer.lock') }}

      - name: Installer les dépendances
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Créer les dossiers de travail
        run: mkdir -p var/cache var/sqlite

      - name: Lancer les tests
        run: php vendor/bin/phpunit --testdox
```

!!! danger "L'indentation compte"

    En YAML, l'indentation définit la structure du fichier : utilisez **des espaces, jamais de tabulations**. Une indentation décalée d'un seul espace rend le workflow invalide.

Explications, étape par étape :

| Étape | Rôle |
|-------|------|
| `on: push / pull_request` | Le workflow se lance à chaque push sur `main` et à chaque pull request vers `main` |
| `runs-on: ubuntu-latest` | Le job s'exécute sur une machine Ubuntu neuve, vide, détruite à la fin |
| `actions/checkout` | Copie le code du dépôt sur la machine (elle ne contient rien au départ) |
| `shivammathur/setup-php` | Installe PHP 8.4 et les extensions : `pdo_sqlite` pour la base de test, `mbstring` pour les chaînes UTF-8. `coverage: none` désactive Xdebug, inutile ici et qui ralentit les tests |
| `composer validate` | Vérifie que `composer.json` est valide et que `composer.lock` est à jour |
| `actions/cache` | Garde le dossier `vendor` d'une exécution à l'autre, tant que `composer.lock` ne change pas : les exécutions suivantes sont plus rapides |
| `composer install` | Installe les librairies, dont PHPUnit (`require-dev`) |
| `mkdir -p var/...` | Le dossier `var` n'est pas versionné : on crée les dossiers du cache Twig et de la base SQLite |
| `phpunit --testdox` | Lance les tests. Si un test échoue, la commande renvoie une erreur et **le job devient rouge** |

!!! info "Pourquoi déclarer les extensions ?"

    Sur votre poste, `pdo_sqlite` est peut-être déjà activée. Le runner, lui, est une machine neuve : tout ce dont le projet a besoin doit être **écrit** dans le workflow. C'est l'intérêt de la CI : si le projet fonctionne dans la CI, il ne dépend pas d'une configuration cachée de votre poste.

### Étape 3 : pousser et lire le résultat

```shell
git add .github
git commit -m "ci: lancer les tests unitaires avec GitHub Actions"
git push
```

Sur GitHub, ouvrez l'onglet **Actions** du dépôt : le workflow **Tests** est en cours (🟡), puis réussi (✅) ou en échec (❌). Cliquez sur l'exécution, puis sur le job **Tests unitaires** pour lire la sortie de chaque étape, comme dans votre terminal.

!!! question "À vous de jouer"

    - Quel événement a déclenché l'exécution ?
    - Relancez le workflow (bouton **Re-run all jobs**) : l'étape « Installer les dépendances » est-elle plus rapide ? Pourquoi ?

### Étape 4 : casser le build volontairement

Un test n'a de valeur que s'il **échoue quand le code est faux**. Vérifions que la CI bloque une erreur.

1. Créez une branche et introduisez un bug dans `app/Entity/Ville.php` :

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

2. Poussez la branche :

    ```shell
    git commit -am "feat: nouvelle règle grande ville"
    git push -u origin feature/bug
    ```

3. Sur GitHub, ouvrez une **pull request** de `feature/bug` vers `main`.

La pull request affiche le résultat de la CI : **Some checks were not successful**. Dans les détails du job, PHPUnit indique le cas du DataProvider qui échoue :

```text
1) Tests\Entity\VilleTest::testEstGrandeVille with data set "juste sous la limite" (99999, false)
Failed asserting that true is identical to false.
```

!!! question "À vous de jouer"

    Corrigez le bug sur la branche `feature/bug`, poussez la correction : que devient le statut de la pull request ?

### Étape 5 : protéger la branche main

Pour l'instant, la pull request rouge peut quand même être fusionnée. Rendons la CI **obligatoire** :

1. Dans le dépôt GitHub : **Settings** → **Branches** → **Add branch ruleset** (ou **Add branch protection rule**)
2. Cible : la branche `main`
3. Cochez **Require a pull request before merging**
4. Cochez **Require status checks to pass**, puis ajoutez le check **Tests unitaires** (le `name` du job)

Désormais, le bouton **Merge** reste bloqué tant que les tests ne sont pas verts : plus personne ne peut casser `main` par erreur, même pas vous.

!!! tip "Le check n'apparaît pas dans la liste ?"

    GitHub ne propose que les checks qui ont **déjà été exécutés** sur le dépôt : lancez le workflow une première fois (étape 3), puis revenez dans les réglages.

### Étape 6 : les améliorations utiles

#### Tester plusieurs versions de PHP

Une **matrice** exécute le même job pour chaque valeur d'une liste : ici, PHP 8.4 et 8.5.

```diff
   phpunit:
-    name: Tests unitaires
+    name: Tests unitaires (PHP ${{ matrix.php }})
     runs-on: ubuntu-latest
+    strategy:
+      matrix:
+        php: [ '8.4', '8.5' ]

     steps:
       [...]
       - name: Installer PHP 8.4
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

Le nom du check change (`Tests unitaires (PHP 8.4)`, `Tests unitaires (PHP 8.5)`) : mettez à jour la protection de la branche `main`.

#### Mesurer la couverture de code

La **couverture** indique le pourcentage de lignes du dossier `app` exécutées par les tests (section `<source>` du fichier `phpunit.xml`).

```diff
       - name: Installer PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
           extensions: mbstring, pdo_sqlite
-          coverage: none
+          coverage: xdebug
       [...]
       - name: Lancer les tests
-        run: php vendor/bin/phpunit --testdox
+        run: php vendor/bin/phpunit --testdox --coverage-text
```

!!! note "Une couverture de 100 % ne prouve rien"

    Une ligne exécutée n'est pas forcément une ligne **vérifiée** par une assertion. La couverture sert surtout à repérer le code **jamais** testé.

#### Afficher un badge dans le README

Ajoutez cette ligne au fichier `README.md` (remplacez `<compte>` et `<depot>`) :

```markdown
![Tests](https://github.com/<compte>/<depot>/actions/workflows/tests.yml/badge.svg)
```

## Partie 2 : tester avec de vraies bases de données

!!! warning "Niveau avancé"

    Cette partie suppose que la partie 1 fonctionne. Elle reprend les pages [Construire le CRUD](dataservice-select.md), [Mettre des données en cache avec Redis](cache-redis.md) et [Stocker des documents avec MongoDB](mongodb.md).

### Le principe : les conteneurs de service

En partie 1, les tests du repository utilisent une base **SQLite** : un simple fichier, sans serveur. En production, votre application utilise peut-être **MariaDB** ou **PostgreSQL**. Or certaines requêtes se comportent différemment d'une base à l'autre (types, auto-incrément, fonctions de date...) : il faut donc aussi tester sur la vraie base.

GitHub Actions sait démarrer des **conteneurs Docker** à côté du job, grâce à la section `services`. Le job y accède par `127.0.0.1` et le port publié, comme un serveur installé sur la machine.

```mermaid
flowchart LR
    subgraph R["Runner Ubuntu"]
        direction TB
        J["Job : phpunit"]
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

### Étape 1 : rendre la base de test configurable

Le test du repository écrit en dur `DB_TYPE=sqlite`. Nous le rendons configurable avec des variables d'environnement **dédiées aux tests**, préfixées par `TEST_` :

- sans variable `TEST_DB_TYPE` (sur votre poste), les tests utilisent SQLite, comme avant ;
- dans la CI, les variables `TEST_DB_*` désignent le serveur MariaDB ou PostgreSQL.

!!! danger "Pourquoi des variables TEST_ et pas DB_ ?"

    Dans le conteneur Docker de l'application, les variables `DB_*` désignent votre base de **développement**. Le `setUp()` du test supprime et recrée la table `ville` : avec `DB_*`, lancer les tests dans Docker **effacerait vos données**. Les variables `TEST_*` ne sont jamais définies par hasard.

Créer le fichier `tests/DatabaseTestCase.php`, une classe de base commune aux tests qui ont besoin de la base de données :

```php
<?php

namespace Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\Service\DatabaseService;

/**
 * Base de test : SQLite par défaut (var/sqlite/test.sqlite),
 * ou le serveur décrit par les variables TEST_DB_* (MariaDB, MySQL, PostgreSQL)
 */
abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    /**
     * Exécutée AVANT chaque test : on repart d'une table ville connue
     */
    protected function setUp(): void
    {
        $type = getenv('TEST_DB_TYPE') ?: 'sqlite';

        // $_ENV est prioritaire sur l'environnement du processus : il remplace le .env
        $_ENV['DB_TYPE'] = $type;
        $_ENV['DB_NAME'] = getenv('TEST_DB_NAME') ?: 'test';
        $_ENV['DB_HOST'] = getenv('TEST_DB_HOST') ?: '127.0.0.1';
        $_ENV['DB_SOCKET'] = getenv('TEST_DB_PORT') ?: '';
        $_ENV['DB_USER'] = getenv('TEST_DB_USER') ?: '';
        $_ENV['DB_PASSWORD'] = getenv('TEST_DB_PASSWORD') ?: '';

        new DatabaseService();
        $this->pdo = DatabaseService::getConnect();

        // Fixtures : la syntaxe de l'auto-incrément dépend de la base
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

Puis le test du repository hérite de cette classe : son `setUp()` disparaît.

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

Explications :

- `getenv('TEST_DB_TYPE') ?: 'sqlite'` lit la variable d'environnement ; si elle est absente ou vide, la valeur par défaut est `sqlite`.
- `match` choisit le `CREATE TABLE` selon la base : `AUTOINCREMENT` en SQLite, `AUTO_INCREMENT` en MariaDB / MySQL, `SERIAL` en PostgreSQL. Les requêtes du repository (`SELECT`, `INSERT`...), elles, ne changent pas.
- La classe est `abstract` et son nom ne finit pas par `Test` : PHPUnit ne l'exécute pas seule, elle sert uniquement de base aux autres tests.

Relancez les tests en local : rien ne change, ils utilisent toujours SQLite.

### Étape 2 : tester sur MariaDB

Ajouter un second job, `integration`, à la fin du fichier `.github/workflows/tests.yml` :

```yaml
  integration:
    name: Tests d'intégration
    runs-on: ubuntu-latest
    # Inutile de démarrer les bases si les tests unitaires échouent déjà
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
      - name: Récupérer le code
        uses: actions/checkout@v4

      - name: Installer PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite, pdo_mysql
          coverage: none

      - name: Installer les dépendances
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Créer les dossiers de travail
        run: mkdir -p var/cache var/sqlite

      - name: Tests sur MariaDB
        env:
          TEST_DB_TYPE: mariadb
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 3306
          TEST_DB_USER: root
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox
```

Explications :

| Élément | Rôle |
|---------|------|
| `needs: phpunit` | Le job attend la réussite du job `phpunit` : pas de base démarrée pour rien |
| `services.mariadb.image` | L'image Docker du serveur, comme dans `compose.yaml` |
| `services.mariadb.env` | Les variables de l'image : mot de passe root et base `app_test` créée au démarrage |
| `ports: 3306:3306` | Le port du conteneur est publié sur le runner : le job s'y connecte par `127.0.0.1:3306` |
| `options: --health-cmd` | GitHub attend que le serveur **réponde** avant de lancer les étapes. Sans cela, les premiers tests échoueraient avec `Connection refused` pendant le démarrage de MariaDB |
| `pdo_mysql` | L'extension PHP du pilote MySQL / MariaDB |
| `env:` de l'étape | Les variables `TEST_DB_*` lues par `DatabaseTestCase` |

!!! info "Le mot de passe en clair ?"

    Ce mot de passe protège une base **jetable**, créée pour la durée du job puis détruite : il peut être écrit dans le workflow. Pour une vraie donnée sensible (une clé d'API, un mot de passe de production), utilisez les **secrets** du dépôt (`${{ secrets.NOM }}`, menu **Settings** → **Secrets and variables** → **Actions**).

### Étape 3 : tester sur PostgreSQL

!!! warning "Attention"

    Le type `pgsql` de [DatabaseService](dataservice.md) est disponible à partir de la version v2.19.0 d'Edu Framework.

On ajoute le service `postgres` au même job, puis une étape qui relance les tests avec d'autres variables `TEST_DB_*`.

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
       - name: Installer PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
-          extensions: mbstring, pdo_sqlite, pdo_mysql
+          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql
           coverage: none
       [...]
+
+      - name: Tests sur PostgreSQL
+        env:
+          TEST_DB_TYPE: pgsql
+          TEST_DB_HOST: 127.0.0.1
+          TEST_DB_PORT: 5432
+          TEST_DB_USER: test
+          TEST_DB_PASSWORD: test
+          TEST_DB_NAME: app_test
+        run: php vendor/bin/phpunit --testdox
```

!!! question "À vous de jouer"

    Ajoutez au `VilleRepository` une méthode `getLibelles()` qui renvoie « Paris (75000) » avec la requête `SELECT nom || ' (' || code_postal || ')' AS libelle FROM ville`, puis testez-la. En SQLite et PostgreSQL, `||` colle deux chaînes ; en MariaDB, c'est un **OU logique** ! Sur quelle base le test échoue-t-il ? C'est exactement le genre d'erreur que SQLite seul ne détecte pas.

### Étape 4 : tester le cache Redis

Le [cache Redis](cache-redis.md) ajoute deux méthodes au `VilleRepository` : `syncCache()` copie les villes dans Redis, `getVillesFromCache()` les relit sans requête SQL. Testons cet aller-retour.

Créer le fichier `tests/Repository/VilleCacheTest.php` :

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
        // Base de test avec Paris et Lyon (DatabaseTestCase)
        parent::setUp();

        // Cache Redis de test : un préfixe dédié isole les clés des tests
        $_ENV['CACHE_DRIVER'] = 'redis';
        $_ENV['CACHE_PREFIX'] = 'test:';
        $_ENV['REDIS_HOST'] = getenv('TEST_REDIS_HOST') ?: '127.0.0.1';
        $_ENV['REDIS_PORT'] = getenv('TEST_REDIS_PORT') ?: '6379';
        $_ENV['REDIS_PASSWORD'] = '';
        $_ENV['REDIS_DB'] = '0';
        // Le cache est recréé à partir des variables ci-dessus
        CacheService::setCache(null);

        try {
            CacheService::getRedis()->ping();
        } catch (\Throwable $exception) {
            $this->markTestSkipped('Serveur Redis de test injoignable : ' . $exception->getMessage());
        }

        // On repart d'un cache vide : seules les clés test:* sont supprimées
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

        // La base est vidée APRÈS la synchronisation...
        $this->pdo->exec('DELETE FROM ville');

        // ... mais le cache garde toujours les 2 villes
        $this->assertCount(2, $repository->getVillesFromCache());
    }
}
```

Explications :

- `parent::setUp()` prépare la base de test (SQLite ou `TEST_DB_*`) : `syncCache()` lit les villes dans la base avant de les écrire dans Redis.
- `CacheService::setCache(null)` oblige le framework à recréer le cache avec les variables du test.
- `markTestSkipped()` **ignore** le test si Redis n'est pas démarré : sur votre poste sans Redis, PHPUnit affiche `S` (*skipped*) au lieu d'une erreur.
- `clear()` ne supprime que les clés qui commencent par le préfixe `test:` : les données des autres applications ne sont jamais touchées.
- Le dernier test vérifie le **rôle** du cache : une fois synchronisée, la liste est lue sans la base.

Dans le workflow, ajoutez le service `redis` et les variables `TEST_REDIS_*`. Placées au niveau du **job**, elles valent pour toutes les étapes :

```diff
   integration:
     name: Tests d'intégration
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

Redis n'a pas besoin d'extension PHP : le framework utilise la librairie Predis, écrite en PHP et déjà installée par `composer install`.

!!! tip "Attention aux tests ignorés"

    Dans la CI, un test ignoré est un test qui **ne vérifie rien**. Si le résumé de PHPUnit affiche `Skipped: 3` dans le job `integration`, le service Redis n'était pas joignable : vérifiez son port et les variables `TEST_REDIS_*`.

### Étape 5 : tester MongoDB

La page [Stocker des documents avec MongoDB](mongodb.md) crée le `VilleDocumentRepository` : `importFromSql()` copie les villes de la base SQL dans la collection `villes`, `addMonument()` ajoute un monument à une ville.

Créer le fichier `tests/Repository/VilleDocumentRepositoryTest.php` :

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
        // Extension mongodb ou bibliothèque mongodb/mongodb absente : test ignoré
        $erreur = MongoService::requirementError();
        if ($erreur !== null) {
            $this->markTestSkipped($erreur);
        }

        // Base SQL de test avec Paris et Lyon (DatabaseTestCase)
        parent::setUp();

        // Base de documents dédiée aux tests
        $_ENV['MONGODB_URI'] = getenv('TEST_MONGODB_URI') ?: 'mongodb://127.0.0.1:27017';
        $_ENV['MONGODB_DB'] = 'app_test';
        MongoService::setClient(null);

        try {
            MongoService::getDatabase()->command(['ping' => 1]);
        } catch (\Throwable $exception) {
            $this->markTestSkipped('Serveur MongoDB de test injoignable : ' . $exception->getMessage());
        }

        // On repart d'une collection vide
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

        // upsert : les documents existants sont mis à jour, pas dupliqués
        $this->assertCount(2, $repository->findAll());
    }

    public function testAddMonumentAjouteLeMonumentALaVille(): void
    {
        $repository = new VilleDocumentRepository();
        $repository->importFromSql();

        // Paris a l'identifiant 1 dans la base SQL de test
        $this->assertTrue($repository->addMonument(1, 'Tour Eiffel'));

        // findAll() trie par nom : Lyon puis Paris
        $villes = $repository->findAll();
        $this->assertSame('Paris', $villes[1]['nom']);
        $this->assertSame(['Tour Eiffel'], $villes[1]['monuments']);
    }
}
```

Explications :

- `MongoService::requirementError()` vérifie que l'extension PHP `mongodb` et la bibliothèque `mongodb/mongodb` sont installées. Avec le serveur local (`php bin/edu start`), l'extension est absente : les tests sont ignorés au lieu d'échouer.
- `MongoService::setClient(null)` oblige le framework à recréer le client avec `MONGODB_URI` du test.
- `drop()` supprime la collection : chaque test repart de zéro. La collection est recréée au premier document enregistré.

Dans le workflow, ajoutez le service `mongo`, l'extension `mongodb` et la variable `TEST_MONGODB_URI` :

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
       - name: Installer PHP 8.4
         uses: shivammathur/setup-php@v2
         with:
           php-version: '8.4'
-          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql
+          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql, mongodb
           coverage: none
```

!!! warning "L'extension mongodb dans **tous** les jobs"

    Après `composer require mongodb/mongodb`, le fichier `composer.json` exige l'extension `ext-mongodb`. Sans elle, `composer install` échoue avec `ext-mongodb * is missing from your system`. Ajoutez donc `mongodb` aux extensions du job `phpunit` aussi (les tests MongoDB y seront ignorés faute de serveur, mais l'installation fonctionnera).

### Le workflow complet

Voici le fichier `.github/workflows/tests.yml` final : le job `phpunit` (partie 1) lance les tests sur SQLite, puis le job `integration` relance tous les tests sur MariaDB, puis sur PostgreSQL, avec Redis et MongoDB démarrés.

```yaml
name: Tests

on:
  push:
    branches: [ main ]
  pull_request:
    branches: [ main ]

jobs:
  phpunit:
    name: Tests unitaires (PHP ${{ matrix.php }})
    runs-on: ubuntu-latest
    strategy:
      matrix:
        php: [ '8.4', '8.5' ]

    steps:
      - name: Récupérer le code
        uses: actions/checkout@v4

      - name: Installer PHP ${{ matrix.php }}
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ matrix.php }}
          extensions: mbstring, pdo_sqlite, mongodb
          coverage: none

      - name: Vérifier le fichier composer.json
        run: composer validate --no-check-publish

      - name: Mettre en cache les dépendances Composer
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-${{ matrix.php }}-${{ hashFiles('composer.lock') }}

      - name: Installer les dépendances
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Créer les dossiers de travail
        run: mkdir -p var/cache var/sqlite

      - name: Lancer les tests
        run: php vendor/bin/phpunit --testdox

  integration:
    name: Tests d'intégration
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
      - name: Récupérer le code
        uses: actions/checkout@v4

      - name: Installer PHP 8.4
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mbstring, pdo_sqlite, pdo_mysql, pdo_pgsql, mongodb
          coverage: none

      - name: Mettre en cache les dépendances Composer
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-php-8.4-${{ hashFiles('composer.lock') }}

      - name: Installer les dépendances
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Créer les dossiers de travail
        run: mkdir -p var/cache var/sqlite

      - name: Tests sur MariaDB
        env:
          TEST_DB_TYPE: mariadb
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 3306
          TEST_DB_USER: root
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox

      - name: Tests sur PostgreSQL
        env:
          TEST_DB_TYPE: pgsql
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 5432
          TEST_DB_USER: test
          TEST_DB_PASSWORD: test
          TEST_DB_NAME: app_test
        run: php vendor/bin/phpunit --testdox
```

N'oubliez pas d'ajouter le check **Tests d'intégration** à la protection de la branche `main`.

!!! info "Si votre projet n'utilise pas toutes les bases"

    Gardez uniquement les services et les étapes dont votre application a besoin : chaque service démarré allonge le job de quelques secondes. Un projet sans MongoDB n'a besoin ni du service `mongo`, ni de l'extension `mongodb`.

### Lancer les tests d'intégration sur votre poste

Les variables `TEST_*` fonctionnent aussi en local, avec les services du fichier `compose.yaml`. Dans le conteneur de l'application, les serveurs sont joignables par le **nom du service** (`database`, `redis`, `mongo`) :

```shell
docker compose exec \
  -e TEST_REDIS_HOST=redis \
  -e TEST_MONGODB_URI=mongodb://mongo:27017 \
  frankenphp php vendor/bin/phpunit --testdox
```

Pour MariaDB, créez d'abord une base de test **séparée** de la base de développement (le mot de passe est celui de `DB_PASSWORD` dans le `.env`) :

```shell
docker compose exec database mariadb -uroot -pstudoo -e "CREATE DATABASE IF NOT EXISTS app_test"
```

```shell
docker compose exec \
  -e TEST_DB_TYPE=mariadb -e TEST_DB_HOST=database -e TEST_DB_PORT=3306 \
  -e TEST_DB_USER=root -e TEST_DB_PASSWORD=studoo -e TEST_DB_NAME=app_test \
  frankenphp php vendor/bin/phpunit --testdox
```

!!! danger "Jamais la base de développement"

    `TEST_DB_NAME` doit toujours désigner une base **dédiée aux tests** (`app_test`), jamais `app_db` : chaque test supprime et recrée la table `ville`.

## Les erreurs fréquentes

| Message ou symptôme | Cause et solution |
|---------------------|-------------------|
| Le workflow ne se lance pas | Le fichier n'est pas dans `.github/workflows/`, ou la branche poussée n'est pas listée dans `on.push.branches` |
| `Invalid workflow file` / erreur YAML | Une tabulation ou une indentation décalée : n'utilisez que des espaces |
| `Your requirements could not be resolved` | `composer.lock` n'est pas versionné ou n'est plus à jour : lancez `composer update --lock` puis commitez-le |
| `ext-mongodb * is missing from your system` | L'extension `mongodb` manque dans `extensions` de `setup-php` (dans **tous** les jobs) |
| `could not find driver` | L'extension PDO de la base manque dans `extensions` : `pdo_sqlite`, `pdo_mysql` ou `pdo_pgsql` |
| `Connection refused` / `SQLSTATE[HY000] [2002]` | Le service n'était pas prêt : vérifiez `--health-cmd`, le port publié (`ports`) et `TEST_DB_HOST=127.0.0.1` |
| `Access denied for user` | `TEST_DB_USER` / `TEST_DB_PASSWORD` ne correspondent pas aux variables `env` du service |
| Tests marqués `Skipped` dans le job `integration` | Redis ou MongoDB injoignable : vérifiez le service et les variables `TEST_REDIS_*` / `TEST_MONGODB_URI` |
| Les tests passent en local mais pas dans la CI | Une dépendance cachée de votre poste : une extension non déclarée, un fichier non versionné, un dossier `var/...` absent |

## Récapitulatif

### Les fichiers du projet

```
├── .github
│   └── workflows
│       └── tests.yml                       # Le workflow GitHub Actions
├── tests
│   ├── DatabaseTestCase.php                # Base de test configurable (TEST_DB_*)
│   ├── Entity
│   │   └── VilleTest.php                   # Partie 1 : test unitaire pur
│   └── Repository
│       ├── VilleRepositoryTest.php         # SQLite, MariaDB, PostgreSQL
│       ├── VilleCacheTest.php              # Redis
│       └── VilleDocumentRepositoryTest.php # MongoDB
└── phpunit.xml
```

### Les variables de test

| Variable | Rôle | Valeur par défaut |
|----------|------|-------------------|
| `TEST_DB_TYPE` | `sqlite`, `mariadb`, `mysql` ou `pgsql` | `sqlite` |
| `TEST_DB_HOST`, `TEST_DB_PORT` | Adresse du serveur de base de données | `127.0.0.1`, aucun |
| `TEST_DB_USER`, `TEST_DB_PASSWORD` | Identifiants du serveur | aucun |
| `TEST_DB_NAME` | Base de test (fichier `var/sqlite/<nom>.sqlite` en SQLite) | `test` |
| `TEST_REDIS_HOST`, `TEST_REDIS_PORT` | Serveur Redis des tests du cache | `127.0.0.1`, `6379` |
| `TEST_MONGODB_URI` | Serveur MongoDB des tests de documents | `mongodb://127.0.0.1:27017` |

### À vous de jouer

- [ ] Créer le workflow de la partie 1 et obtenir un premier build vert
- [ ] Casser volontairement le build sur une branche, observer la pull request, puis corriger
- [ ] Protéger la branche `main` avec le check **Tests unitaires**
- [ ] Ajouter la matrice PHP 8.4 / 8.5 et le badge dans le `README.md`
- [ ] Créer `DatabaseTestCase` et faire passer le `VilleRepositoryTest` sur MariaDB dans la CI
- [ ] Ajouter PostgreSQL : tous les tests passent-ils du premier coup ?
- [ ] Ajouter les tests du cache Redis et de MongoDB si votre projet les utilise

### Liens

- [Documentation de GitHub Actions](https://docs.github.com/fr/actions){:target="_blank"}
- [Les conteneurs de service](https://docs.github.com/fr/actions/use-cases-and-examples/using-containerized-services/about-service-containers){:target="_blank"}
- [L'action setup-php](https://github.com/shivammathur/setup-php){:target="_blank"}
