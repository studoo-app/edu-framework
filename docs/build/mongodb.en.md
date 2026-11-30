# Storing documents with MongoDB

## Introduction

In the [CRUD](dataservice-select.md), a city is a **row** of the `ville` table: a name, a postcode, a number of inhabitants. Let's add the **monuments** of each city: in SQL, you need a second `monument` table with a `ville_id` foreign key, then a **join** to display a city and its monuments.

[MongoDB](https://www.mongodb.com){:target="_blank"} is a **document-oriented** (NoSQL) database: a city is a JSON **document** that directly contains the list of its monuments.

=== "SQL: two tables and a join"

    ```sql
    SELECT ville.nom, monument.nom
    FROM ville
    LEFT JOIN monument ON monument.ville_id = ville.id
    WHERE ville.id = 1;
    ```

=== "MongoDB: a single document"

    ```json
    {
        "_id": 1,
        "nom": "Paris",
        "codePostal": "75000",
        "nombreHabitant": 2200000,
        "monuments": ["Tour Eiffel", "Arc de Triomphe"]
    }
    ```

The vocabulary changes, the ideas stay close:

| Relational database (SQL) | MongoDB |
|---------------------------|---------|
| Database | Database |
| Table (`ville`) | **Collection** (`villes`) |
| Row | **Document** (a JSON object) |
| Column | **Field** (a document can have fields that differ from another one) |
| Primary key `id` | `_id` field |
| Join | **Embedded** document (or a reference to another document) |
| `CREATE TABLE` | Nothing: the collection is created with the first stored document |

We are going to build the following scenario:

```mermaid
flowchart LR
    B["php bin/edu ville:import"] -->|"SELECT * FROM ville"| DB[("SQL database")]
    B -->|"villes documents"| M[("MongoDB")]
    U(["Visitor"]) -->|"GET /ville"| C["VilleController"]
    C -->|"find(), updateOne()"| M
```

| Step | What we build | What we learn |
|------|---------------|---------------|
| 1 | The `ville:import` command | Create documents from SQL rows, the *upsert* |
| 2 | The `/ville` page read from MongoDB | Read documents, display them with Twig |
| 3 | Adding a monument | Modify an embedded array with `$push` |
| 4 | Nothing: we observe | Explore the documents with Mongo Express, `mongosh` and the debug bar |
| 5 | Searches | Filters, operators, sorting, indexes |

## Prerequisites

!!! info "Required reading"

    - [Building the CRUD](dataservice-select.md): the `Ville` entity, the `VilleRepository` and the `VilleController`
    - [Building a CLI command](new-command-edu.md): the `make:command` command
    - [The application in Docker](../installation/docker.md): MongoDB is available **in Docker only**

!!! warning "Warning"

    MongoDB is available from version v2.17.0 of Edu Framework.

!!! danger "The built-in server cannot use MongoDB"

    PHP needs the **mongodb extension** to talk to MongoDB. It is installed in the Docker image of the application, but not with the built-in server (`php bin/edu start`). Without it, the pages that use MongoDB show the error "MongoDB n'est pas disponible : l'extension PHP mongodb n'est pas installée". Run the application in Docker:

    ```shell
    docker compose up -d
    ```

### Starting MongoDB

With Docker, the `compose.yaml` file provides two services: `mongo` (the server) and `mongo-express` (a web interface to explore the documents).

```shell
docker compose up -d mongo mongo-express
```

!!! warning "Project created before v2.17"

    If the command answers `no such service: mongo`, your project does not contain these services yet: follow the page [Migrate from version 2.16 to version 2.17](../migrate/migration-2_16-2_17.md).

### Installing the mongodb/mongodb library

The framework uses the official [mongodb/mongodb](https://www.mongodb.com/docs/php-library/current/){:target="_blank"} library. It requires the mongodb extension: install it **in the container** of the application, which has the extension.

```shell
docker compose exec frankenphp composer require mongodb/mongodb
```

!!! tip "Composer on your computer"

    Run on your computer, the same command fails if PHP does not have the mongodb extension there (`ext-mongodb * is missing from your system`). Use the container, or add the `--ignore-platform-req=ext-mongodb` option.

Check the installation with the `check:config` command, also in the container:

```shell
docker compose exec frankenphp php bin/edu check:config
```

```text
MongoDB check :
  [*] Extension mongodb et bibliothèque mongodb/mongodb installées
  [*] Base de documents : app_db (variable MONGODB_DB)
  [*] Serveur MongoDB mongodb://mongo:27017 joignable (version 8.x)
```

### The MongoDB variables

| Variable | Role | Default value |
|----------|------|---------------|
| `MONGODB_URI` | Address of the server. In Docker, `compose.yaml` uses the `mongo` service | `mongodb://127.0.0.1:27017` |
| `MONGODB_DB` | Name of the document database | the name given in `MONGODB_URI`, otherwise `app_db` |
| `MONGODB_PORT` | Port of the server published on your computer | `27017` |
| `MONGO_UI_PORT` | Port of the Mongo Express interface | `8083` |

## Step 1: importing the cities into MongoDB

### Creating the VilleDocumentRepository repository

We create a new repository, `app/Repository/VilleDocumentRepository.php`, next to the `VilleRepository` that reads the SQL database.

```php
<?php

namespace Repository;

use MongoDB\Collection;
use Studoo\EduFramework\Core\Exception\ErrorMongoException;
use Studoo\EduFramework\Core\Mongo\MongoService;

class VilleDocumentRepository
{
    private Collection $villes;

    /**
     * @throws ErrorMongoException
     */
    public function __construct()
    {
        // The "villes" collection; typeMap: the documents are read as PHP arrays
        $this->villes = MongoService::getCollection('villes')->withOptions([
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
        ]);
    }

    /**
     * Copies the cities of the SQL database into the villes collection
     * @return int Number of copied cities
     */
    public function importFromSql(): int
    {
        $total = 0;
        foreach ((new VilleRepository())->getVilles() as $ville) {
            $this->villes->updateOne(
                // The document with the same identifier as the SQL row...
                ['_id' => $ville->getId()],
                [
                    // ... receives the values of the SQL database
                    '$set' => [
                        'nom' => $ville->getNom(),
                        'codePostal' => $ville->getCodePostal(),
                        'nombreHabitant' => $ville->getNombreHabitant(),
                    ],
                    // ... and, if it did not exist yet, an empty list of monuments
                    '$setOnInsert' => ['monuments' => []],
                ],
                // upsert: the document is created if it does not exist, updated otherwise
                ['upsert' => true]
            );
            $total++;
        }

        return $total;
    }
}
```

Explanations:

- `MongoService::getCollection('villes')` returns the `villes` collection of the `MONGODB_DB` database. There is no `CREATE TABLE` and no migration: the collection is created with the first stored document.
- The `_id` field is the identifier of the document. We reuse the identifier of the SQL row: running the import again updates the same documents instead of creating new ones.
- `updateOne(filter, update, options)` modifies **one** document. Operators start with `$`: `$set` replaces fields, `$setOnInsert` only applies when the document is created.
- The `upsert` option (*update* + *insert*) creates the document if it does not exist. The monuments already added are therefore never erased by a new import.
- Field names follow the JSON convention (`codePostal`), not the one of SQL columns (`code_postal`).

### Creating the ville:import command

Generate the skeleton of the command:

```shell
docker compose exec frankenphp php bin/edu make:command villeImport
```

Then complete the `app/Command/VilleImportCommand.php` file:

```php
<?php

namespace Command;

use Repository\VilleDocumentRepository;
use Studoo\EduFramework\Commands\Extends\CommandManage;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Exception\ErrorMongoException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'ville:import',
    description: 'Copies the cities of the SQL database into the MongoDB villes collection'
)]
class VilleImportCommand extends CommandManage
{
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        if (ConfigCore::getEnv('DB_HOST_STATUS') !== 'true') {
            self::$stdOutput->error('The database is disabled (DB_HOST_STATUS=false in the .env file)');
            return Command::FAILURE;
        }

        try {
            $total = (new VilleDocumentRepository())->importFromSql();
        } catch (ErrorMongoException $exception) {
            self::$stdOutput->error($exception->getMessage());
            return Command::FAILURE;
        }

        self::$stdOutput->success($total . ' city(ies) imported into MongoDB');

        return Command::SUCCESS;
    }
}
```

### Running the import

The command runs in the container of the application, which has the mongodb extension:

```shell
docker compose exec frankenphp php bin/edu ville:import
```

```text
 [OK] 3 city(ies) imported into MongoDB
```

!!! warning "MongoDB server stopped"

    If MongoDB does not answer, the command stops after 2 seconds at most, with the error `No suitable servers found`. Start it (`docker compose up -d mongo`), then run the command again.

## Step 2: reading the cities from MongoDB

### Adding the findAll() method to the repository

```diff
 class VilleDocumentRepository
 {
     // ... __construct(), importFromSql() ...
+
+    /**
+     * All the cities, sorted by name
+     * @return array<int, array<string, mixed>>
+     */
+    public function findAll(): array
+    {
+        // find(filter, options): an empty filter [] selects all the documents
+        return $this->villes->find([], ['sort' => ['nom' => 1]])->toArray();
+    }
 }
```

`find()` is the equivalent of a `SELECT`: it returns a **cursor**, which `toArray()` turns into an array of documents. The `sort` option sorts the result: `1` for ascending order, `-1` for descending order.

### Modifying the VilleController controller

```diff
 <?php

 namespace Controller;

 use Entity\Ville;
+use Repository\VilleDocumentRepository;
 use Repository\VilleRepository;
 use Studoo\EduFramework\Core\Controller\ControllerInterface;
 use Studoo\EduFramework\Core\Controller\Request;
 use Studoo\EduFramework\Core\Controller\Route;
 use Studoo\EduFramework\Core\View\TwigCore;

 class VilleController implements ControllerInterface
 {
 	public function execute(Request $request): string|null
 	{
 		// ... form handling (POST) ...

 		return TwigCore::getEnvironment()->render('ville/ville.html.twig',
 		    [
 		        "titre"   => 'VilleController',
 		        "request" => $request,
-		        "villes" => (new VilleRepository())->getVilles()
+		        "villes"  => (new VilleDocumentRepository())->findAll()
 		    ]
 		);
 	}
 }
```

### Modifying the ville.html.twig view

The cities are now **arrays** (documents), not `Ville` objects: their fields are read with the `ville.nom` notation.

```diff
         <h2>Liste des villes</h2>
         <ul>
             {% for ville in villes %}
-                <li>{{ ville.getNom() }} ({{ ville.getCodePostal() }}) - {{ ville.getNombreHabitant() }} habitants</li>
+                <li>
+                    {{ ville.nom }} ({{ ville.codePostal }}) - {{ ville.nombreHabitant }} habitants
+                    {% if ville.monuments is not empty %}
+                        <br><small>Monuments : {{ ville.monuments|join(', ') }}</small>
+                    {% endif %}
+                </li>
             {% endfor %}
         </ul>
```

Open the `/ville` page: the list is the same, but it is read from MongoDB. In the debug bar, the **SQL** block is gone and a **MongoDB** block shows `1 mongo`: a single `find` command was sent to the server.

## Step 3: adding a monument

### Adding the addMonument() method to the repository

```diff
 class VilleDocumentRepository
 {
     // ... __construct(), importFromSql(), findAll() ...
+
+    /**
+     * Adds a monument to the list of monuments of a city
+     * @param int $id Identifier of the city
+     * @param string $monument Name of the monument
+     * @return bool true if the city was modified
+     */
+    public function addMonument(int $id, string $monument): bool
+    {
+        // $push adds a value at the end of an array of the document
+        $resultat = $this->villes->updateOne(['_id' => $id], ['$push' => ['monuments' => $monument]]);
+
+        return $resultat->getModifiedCount() === 1;
+    }
 }
```

In SQL, adding a monument would be an `INSERT INTO monument (ville_id, nom)` in another table. With MongoDB, we **modify the document** of the city: the `$push` operator adds a value to the `monuments` array.

### The form and the controller

Add a form below the list of cities, in `ville.html.twig`:

```twig
<h2>Ajouter un monument</h2>
<form action="{{ getNameToPath('ville') }}" method="post">
    <select name="ville_id">
        {% for ville in villes %}
            <option value="{{ ville._id }}">{{ ville.nom }}</option>
        {% endfor %}
    </select>
    <input type="text" name="monument" placeholder="Tour Eiffel" required>
    <input type="submit" value="Ajouter">
</form>
```

Then handle it in the controller, before the display:

```diff
 	public function execute(Request $request): string|null
 	{
+		if ($request->getHttpMethod() === "POST" && $request->get('monument') !== null) {
+			(new VilleDocumentRepository())->addMonument(
+				(int) $request->get('ville_id'),
+				trim((string) $request->get('monument'))
+			);
+
+			header('Location: ' . (new Route())->getNameToPath('ville'));
+			return null;
+		}
+
 		// ... rest of the controller ...
```

Add "Tour Eiffel" to Paris: the monument appears below the city. Run `ville:import` again: thanks to `$setOnInsert`, the monument is kept.

!!! warning "Warning"

    The `ville` route must accept the `POST` method in the `app/Config/routes.yaml` file (`httpMethod: [GET,POST]`), as in the [CRUD](dataservice-select.md).

## Step 4: observing the documents

### With Mongo Express

Open Mongo Express: [http://localhost:8083](http://localhost:8083){:target="_blank"} (the link is also in the panel of the **DEV** block of the debug bar). Open the `app_db` database, then the `villes` collection: each city is a document, with its `monuments` array.

### With mongosh

`mongosh` is the command-line client of MongoDB, provided in the `mongo` container:

```shell
docker compose exec mongo mongosh app_db
```

```js
// All the cities
db.villes.find()

// One city by its identifier
db.villes.findOne({ _id: 1 })

// The number of cities
db.villes.countDocuments()
```

Type `exit` to quit.

### With the debug bar

Hover the **MongoDB** block of the debug bar: it details each command sent to the server, with its collection, its filter, the number of documents read or written and its duration. For example, after adding a monument: `1. find villes` → `{} — 3 doc — 0,45 ms`. The block turns orange if a command fails.

!!! question "Your turn"

    Compare the `/ville` page with the steps of the [Redis cache](cache-redis.md): how many MongoDB commands, SQL queries and cache reads does the debug bar show?

## Step 5: searching documents

### Filters and operators

The first parameter of `find()` is a **filter**: an array that describes the documents you are looking for.

| Search | MongoDB filter | SQL equivalent |
|--------|----------------|----------------|
| Name equal to Paris | `['nom' => 'Paris']` | `WHERE nom = 'Paris'` |
| At least 500,000 inhabitants | `['nombreHabitant' => ['$gte' => 500000]]` | `WHERE nombre_habitant >= 500000` |
| Postcode starting with 13 | `['codePostal' => ['$regex' => '^13']]` | `WHERE code_postal LIKE '13%'` |
| Cities that have the Eiffel Tower | `['monuments' => 'Tour Eiffel']` | a join with the `monument` table |
| Cities without any monument | `['monuments' => ['$size' => 0]]` | `LEFT JOIN ... WHERE monument.id IS NULL` |

Add a search method to the repository:

```php
/**
 * The cities with at least $minimum inhabitants, from the most to the least populated
 * @param int $minimum Minimum number of inhabitants
 * @return array<int, array<string, mixed>>
 */
public function findGrandesVilles(int $minimum): array
{
    return $this->villes->find(
        ['nombreHabitant' => ['$gte' => $minimum]],
        ['sort' => ['nombreHabitant' => -1], 'limit' => 10]
    )->toArray();
}
```

The `['monuments' => 'Tour Eiffel']` filter shows the strength of the document model: MongoDB looks for the value **inside** the array, without any join.

### Indexes

As in SQL, a search on a field without an **index** goes through all the documents of the collection. Create an index on the `nom` field, for example at the end of `importFromSql()`:

```php
// Unique index: two cities cannot have the same name
$this->villes->createIndex(['nom' => 1], ['unique' => true]);
```

With this index, storing a second "Paris" city fails with the `E11000 duplicate key error` error: the debug bar shows it in the MongoDB block, in orange.

## To go further

### An aggregation: inhabitants per department

The *aggregation pipeline* chains computation stages, like a `GROUP BY` in SQL. Here is the number of inhabitants per department (the first two digits of the postcode):

```php
$departements = MongoService::getCollection('villes')->aggregate([
    // 1. Groups the cities by department and adds up their inhabitants
    ['$group' => [
        '_id' => ['$substr' => ['$codePostal', 0, 2]],
        'habitants' => ['$sum' => '$nombreHabitant'],
        'villes' => ['$sum' => 1],
    ]],
    // 2. Sorts from the most to the least populated department
    ['$sort' => ['habitants' => -1]],
])->toArray();
```

```sql
-- SQL equivalent
SELECT SUBSTR(code_postal, 1, 2) AS departement, SUM(nombre_habitant) AS habitants, COUNT(*) AS villes
FROM ville
GROUP BY departement
ORDER BY habitants DESC;
```

### SQL, Redis cache or MongoDB?

| | SQL database | Redis cache | MongoDB |
|---|---|---|---|
| Model | Tables, rows, relations | Key => value | Collections of JSON documents |
| Schema | Fixed (`CREATE TABLE`) | None | Flexible: each document has its own fields |
| Relations | Joins, foreign keys | None | Embedded documents, references |
| Role | Source of truth of the application | Fast and temporary copy | Source of truth for hierarchical or variable data |
| Example | The orders of a shop | The list of cities, already computed | A catalogue of products with varied features |

!!! tip "Choosing well"

    MongoDB does not replace an SQL database in every case: as soon as the data is strongly related (orders, customers, invoices), the joins and transactions of a relational database stay simpler. MongoDB is at ease when a piece of data is read **as a whole** with its details (an article and its comments, a product and its features).

## Summary

### Useful commands

| Command | Role |
|---------|------|
| `docker compose up -d mongo mongo-express` | Starts MongoDB and Mongo Express |
| `docker compose exec frankenphp composer require mongodb/mongodb` | Installs the MongoDB library |
| `docker compose exec frankenphp php bin/edu ville:import` | Imports the cities into MongoDB (our command) |
| `docker compose exec frankenphp php bin/edu check:config` | Checks the extension, the library and the connection |
| `docker compose exec mongo mongosh app_db` | Opens the command-line client of MongoDB |

### Project files

``` hl_lines="3 8 12 14"
├── app
│   ├── Command
│   │   └── VilleImportCommand.php
│   ├── Config
│   │   ├── commands.yaml
│   │   └── routes.yaml
│   ├── Controller
│   │   └── VilleController.php
│   ├── Entity
│   │   └── Ville.php
│   ├── Repository
│   │   ├── VilleDocumentRepository.php
│   │   └── VilleRepository.php
│   └── Template
│       └── ville
│           └── ville.html.twig
```

### In Symfony

| Edu Framework | Symfony |
|---------------|---------|
| `MongoService::getCollection()` | [Doctrine MongoDB ODM](https://www.doctrine-project.org/projects/mongodb-odm.html){:target="_blank"} (`DocumentManager`) |
| `VilleDocumentRepository` | A `DocumentRepository` and a `#[Document]` class |
| `MONGODB_URI`, `MONGODB_DB` | The same variables, in the `doctrine_mongodb` configuration |

### Links

- [Documentation of the MongoDB PHP library](https://www.mongodb.com/docs/php-library/current/){:target="_blank"}
- [Query operators](https://www.mongodb.com/docs/manual/reference/operator/query/){:target="_blank"}
- [Caching data with Redis](cache-redis.md)
- [The debug bar and the profiler](debug-bar.md)
