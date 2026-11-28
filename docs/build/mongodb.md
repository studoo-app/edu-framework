# Stocker des documents avec MongoDB

## Introduction

Dans le [CRUD](dataservice-select.md), une ville est une **ligne** de la table `ville` : un nom, un code postal, un nombre d'habitants. Ajoutons les **monuments** de chaque ville : en SQL, il faut une seconde table `monument` avec une clé étrangère `ville_id`, puis une **jointure** pour afficher une ville et ses monuments.

[MongoDB](https://www.mongodb.com){:target="_blank"} est une base de données **orientée documents** (NoSQL) : une ville est un **document** JSON qui contient directement la liste de ses monuments.

=== "SQL : deux tables et une jointure"

    ```sql
    SELECT ville.nom, monument.nom
    FROM ville
    LEFT JOIN monument ON monument.ville_id = ville.id
    WHERE ville.id = 1;
    ```

=== "MongoDB : un seul document"

    ```json
    {
        "_id": 1,
        "nom": "Paris",
        "codePostal": "75000",
        "nombreHabitant": 2200000,
        "monuments": ["Tour Eiffel", "Arc de Triomphe"]
    }
    ```

Le vocabulaire change, les idées restent proches :

| Base relationnelle (SQL) | MongoDB |
|--------------------------|---------|
| Base de données | Base de données |
| Table (`ville`) | **Collection** (`villes`) |
| Ligne | **Document** (un objet JSON) |
| Colonne | **Champ** (un document peut avoir des champs différents d'un autre) |
| Clé primaire `id` | Champ `_id` |
| Jointure | Document **imbriqué** (ou référence vers un autre document) |
| `CREATE TABLE` | Rien : la collection est créée au premier document enregistré |

Nous allons construire le scénario suivant :

```mermaid
flowchart LR
    B["php bin/edu ville:import"] -->|"SELECT * FROM ville"| DB[("Base SQL")]
    B -->|"documents villes"| M[("MongoDB")]
    U(["Visiteur"]) -->|"GET /ville"| C["VilleController"]
    C -->|"find(), updateOne()"| M
```

| Étape | Ce que l'on construit | Ce que l'on apprend |
|-------|-----------------------|---------------------|
| 1 | La commande `ville:import` | Créer des documents à partir de lignes SQL, l'*upsert* |
| 2 | La page `/ville` lue dans MongoDB | Lire des documents, les afficher avec Twig |
| 3 | L'ajout d'un monument | Modifier un tableau imbriqué avec `$push` |
| 4 | Rien : on observe | Explorer les documents avec Mongo Express, `mongosh` et la barre de debug |
| 5 | Des recherches | Filtres, opérateurs, tri, index |

## Prérequis

!!! info "Lecture obligatoire"

    - [Construire le CRUD](dataservice-select.md) : l'entité `Ville`, le `VilleRepository` et le `VilleController`
    - [Construire une commande CLI](new-command-edu.md) : la commande `make:command`
    - [L'application dans Docker](../installation/docker.md) : MongoDB n'est disponible **que dans Docker**

!!! warning "Attention"

    MongoDB est disponible à partir de la version v2.17.0 d'Edu Framework.

!!! danger "Le serveur local ne permet pas d'utiliser MongoDB"

    PHP a besoin de l'**extension mongodb** pour dialoguer avec MongoDB. Elle est installée dans l'image Docker de l'application, mais pas avec le serveur local (`php bin/edu start`). Sans elle, les pages qui utilisent MongoDB affichent l'erreur « MongoDB n'est pas disponible : l'extension PHP mongodb n'est pas installée ». Lancez l'application dans Docker :

    ```shell
    docker compose up -d
    ```

### Démarrer MongoDB

Avec Docker, le fichier `compose.yaml` fournit deux services : `mongo` (le serveur) et `mongo-express` (une interface web pour explorer les documents).

```shell
docker compose up -d mongo mongo-express
```

!!! warning "Projet créé avant la v2.17"

    Si la commande répond `no such service: mongo`, votre projet ne contient pas encore ces services : suivez la page [Migrer de la version 2.16 à la version 2.17](../migrate/migration-2_16-2_17.md).

### Installer la bibliothèque mongodb/mongodb

Le framework utilise la bibliothèque officielle [mongodb/mongodb](https://www.mongodb.com/docs/php-library/current/){:target="_blank"}. Elle exige l'extension mongodb : installez-la **dans le conteneur** de l'application, qui possède l'extension.

```shell
docker compose exec frankenphp composer require mongodb/mongodb
```

!!! tip "Composer sur votre poste"

    Lancée sur votre poste, la même commande échoue si PHP n'y a pas l'extension mongodb (`ext-mongodb * is missing from your system`). Passez par le conteneur, ou ajoutez l'option `--ignore-platform-req=ext-mongodb`.

Vérifiez l'installation avec la commande `check:config`, elle aussi dans le conteneur :

```shell
docker compose exec frankenphp php bin/edu check:config
```

```text
MongoDB check :
  [*] Extension mongodb et bibliothèque mongodb/mongodb installées
  [*] Base de documents : app_db (variable MONGODB_DB)
  [*] Serveur MongoDB mongodb://mongo:27017 joignable (version 8.x)
```

### Les variables de MongoDB

| Variable | Rôle | Valeur par défaut |
|----------|------|-------------------|
| `MONGODB_URI` | Adresse du serveur. Dans Docker, `compose.yaml` utilise le service `mongo` | `mongodb://127.0.0.1:27017` |
| `MONGODB_DB` | Nom de la base de documents | le nom indiqué dans `MONGODB_URI`, sinon `app_db` |
| `MONGODB_PORT` | Port du serveur publié sur votre poste | `27017` |
| `MONGO_UI_PORT` | Port de l'interface Mongo Express | `8083` |

## Étape 1 : importer les villes dans MongoDB

### Créer le repository VilleDocumentRepository

Nous créons un nouveau repository, `app/Repository/VilleDocumentRepository.php`, à côté du `VilleRepository` qui lit la base SQL.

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
        // La collection "villes" ; typeMap : les documents sont lus sous forme de tableaux PHP
        $this->villes = MongoService::getCollection('villes')->withOptions([
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
        ]);
    }

    /**
     * Copie les villes de la base SQL dans la collection villes
     * @return int Nombre de villes copiées
     */
    public function importFromSql(): int
    {
        $total = 0;
        foreach ((new VilleRepository())->getVilles() as $ville) {
            $this->villes->updateOne(
                // Le document qui porte le même identifiant que la ligne SQL...
                ['_id' => $ville->getId()],
                [
                    // ... reçoit les valeurs de la base SQL
                    '$set' => [
                        'nom' => $ville->getNom(),
                        'codePostal' => $ville->getCodePostal(),
                        'nombreHabitant' => $ville->getNombreHabitant(),
                    ],
                    // ... et, s'il n'existait pas encore, une liste de monuments vide
                    '$setOnInsert' => ['monuments' => []],
                ],
                // upsert : le document est créé s'il n'existe pas, mis à jour sinon
                ['upsert' => true]
            );
            $total++;
        }

        return $total;
    }
}
```

Explications :

- `MongoService::getCollection('villes')` retourne la collection `villes` de la base `MONGODB_DB`. Il n'y a ni `CREATE TABLE` ni migration : la collection est créée au premier document enregistré.
- Le champ `_id` est l'identifiant du document. Nous reprenons l'identifiant de la ligne SQL : relancer l'import met à jour les mêmes documents au lieu d'en créer de nouveaux.
- `updateOne(filtre, modification, options)` modifie **un** document. Les opérateurs commencent par `$` : `$set` remplace des champs, `$setOnInsert` ne s'applique qu'à la création.
- L'option `upsert` (*update* + *insert*) crée le document s'il n'existe pas. Les monuments déjà ajoutés ne sont donc jamais effacés par un nouvel import.
- Les noms de champs suivent la convention JSON (`codePostal`) et non celle des colonnes SQL (`code_postal`).

### Créer la commande ville:import

Générez le squelette de la commande :

```shell
docker compose exec frankenphp php bin/edu make:command villeImport
```

Puis complétez le fichier `app/Command/VilleImportCommand.php` :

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
    description: 'Copie les villes de la base SQL dans la collection MongoDB villes'
)]
class VilleImportCommand extends CommandManage
{
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        if (ConfigCore::getEnv('DB_HOST_STATUS') !== 'true') {
            self::$stdOutput->error('La base de données est désactivée (DB_HOST_STATUS=false dans le fichier .env)');
            return Command::FAILURE;
        }

        try {
            $total = (new VilleDocumentRepository())->importFromSql();
        } catch (ErrorMongoException $exception) {
            self::$stdOutput->error($exception->getMessage());
            return Command::FAILURE;
        }

        self::$stdOutput->success($total . ' ville(s) importée(s) dans MongoDB');

        return Command::SUCCESS;
    }
}
```

### Lancer l'import

La commande s'exécute dans le conteneur de l'application, qui possède l'extension mongodb :

```shell
docker compose exec frankenphp php bin/edu ville:import
```

```text
 [OK] 3 ville(s) importée(s) dans MongoDB
```

!!! warning "Serveur MongoDB arrêté"

    Si MongoDB ne répond pas, la commande s'arrête au bout de 2 secondes au plus, avec l'erreur `No suitable servers found`. Démarrez-le (`docker compose up -d mongo`) puis relancez la commande.

## Étape 2 : lire les villes dans MongoDB

### Ajouter la méthode findAll() au repository

```diff
 class VilleDocumentRepository
 {
     // ... __construct(), importFromSql() ...
+
+    /**
+     * Toutes les villes, triées par nom
+     * @return array<int, array<string, mixed>>
+     */
+    public function findAll(): array
+    {
+        // find(filtre, options) : un filtre vide [] sélectionne tous les documents
+        return $this->villes->find([], ['sort' => ['nom' => 1]])->toArray();
+    }
 }
```

`find()` est l'équivalent d'un `SELECT` : il retourne un **curseur**, que `toArray()` transforme en tableau de documents. L'option `sort` trie le résultat : `1` pour l'ordre croissant, `-1` pour l'ordre décroissant.

### Modifier le controller VilleController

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
 		// ... traitement du formulaire (POST) ...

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

### Modifier la vue ville.html.twig

Les villes sont maintenant des **tableaux** (des documents) et non des objets `Ville` : on lit leurs champs avec la notation `ville.nom`.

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

Ouvrez la page `/ville` : la liste est identique, mais elle est lue dans MongoDB. Dans la barre de debug, le bloc **SQL** a disparu et un bloc **MongoDB** affiche `1 mongo` : une seule commande `find` a été envoyée au serveur.

## Étape 3 : ajouter un monument

### Ajouter la méthode addMonument() au repository

```diff
 class VilleDocumentRepository
 {
     // ... __construct(), importFromSql(), findAll() ...
+
+    /**
+     * Ajoute un monument à la liste des monuments d'une ville
+     * @param int $id Identifiant de la ville
+     * @param string $monument Nom du monument
+     * @return bool true si la ville a été modifiée
+     */
+    public function addMonument(int $id, string $monument): bool
+    {
+        // $push ajoute une valeur à la fin d'un tableau du document
+        $resultat = $this->villes->updateOne(['_id' => $id], ['$push' => ['monuments' => $monument]]);
+
+        return $resultat->getModifiedCount() === 1;
+    }
 }
```

En SQL, ajouter un monument serait un `INSERT INTO monument (ville_id, nom)` dans une autre table. Avec MongoDB, on **modifie le document** de la ville : l'opérateur `$push` ajoute une valeur au tableau `monuments`.

### Le formulaire et le controller

Ajoutez un formulaire sous la liste des villes, dans `ville.html.twig` :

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

Puis traitez-le dans le controller, avant l'affichage :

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
 		// ... suite du controller ...
```

Ajoutez « Tour Eiffel » à Paris : le monument apparaît sous la ville. Relancez `ville:import` : grâce à `$setOnInsert`, le monument est conservé.

!!! warning "Attention"

    La route `ville` doit accepter la méthode `POST` dans le fichier `app/Config/routes.yaml` (`httpMethod: [GET,POST]`), comme dans le [CRUD](dataservice-select.md).

## Étape 4 : observer les documents

### Avec Mongo Express

Ouvrez Mongo Express : [http://localhost:8083](http://localhost:8083){:target="_blank"} (le lien est aussi dans le panneau du bloc **DEV** de la barre de debug). Ouvrez la base `app_db`, puis la collection `villes` : chaque ville est un document, avec son tableau `monuments`.

### Avec mongosh

`mongosh` est le client en ligne de commande de MongoDB, fourni dans le conteneur `mongo` :

```shell
docker compose exec mongo mongosh app_db
```

```js
// Toutes les villes
db.villes.find()

// Une ville par son identifiant
db.villes.findOne({ _id: 1 })

// Le nombre de villes
db.villes.countDocuments()
```

Tapez `exit` pour quitter.

### Avec la barre de debug

Survolez le bloc **MongoDB** de la barre de debug : il détaille chaque commande envoyée au serveur, avec sa collection, son filtre, le nombre de documents lus ou écrits et sa durée. Par exemple, après l'ajout d'un monument : `1. find villes` → `{} — 3 doc — 0,45 ms`. Le bloc devient orange si une commande échoue.

!!! question "À vous de jouer"

    Comparez la page `/ville` avec les étapes du [cache Redis](cache-redis.md) : combien de commandes MongoDB, de requêtes SQL et de lectures du cache affiche la barre de debug ?

## Étape 5 : rechercher des documents

### Filtres et opérateurs

Le premier paramètre de `find()` est un **filtre** : un tableau qui décrit les documents recherchés.

| Recherche | Filtre MongoDB | Équivalent SQL |
|-----------|----------------|----------------|
| Nom égal à Paris | `['nom' => 'Paris']` | `WHERE nom = 'Paris'` |
| Au moins 500 000 habitants | `['nombreHabitant' => ['$gte' => 500000]]` | `WHERE nombre_habitant >= 500000` |
| Code postal commençant par 13 | `['codePostal' => ['$regex' => '^13']]` | `WHERE code_postal LIKE '13%'` |
| Villes qui ont la Tour Eiffel | `['monuments' => 'Tour Eiffel']` | une jointure avec la table `monument` |
| Villes sans monument | `['monuments' => ['$size' => 0]]` | `LEFT JOIN ... WHERE monument.id IS NULL` |

Ajoutez une méthode de recherche au repository :

```php
/**
 * Les villes d'au moins $minimum habitants, de la plus peuplée à la moins peuplée
 * @param int $minimum Nombre minimum d'habitants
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

Le filtre `['monuments' => 'Tour Eiffel']` montre la force du modèle document : MongoDB cherche la valeur **dans** le tableau, sans jointure.

### Les index

Comme en SQL, une recherche sur un champ sans **index** parcourt tous les documents de la collection. Créez un index sur le champ `nom`, par exemple à la fin de `importFromSql()` :

```php
// Index unique : deux villes ne peuvent pas avoir le même nom
$this->villes->createIndex(['nom' => 1], ['unique' => true]);
```

Avec cet index, enregistrer une deuxième ville « Paris » échoue avec l'erreur `E11000 duplicate key error` : la barre de debug l'affiche dans le bloc MongoDB, en orange.

## Pour aller plus loin

### Une agrégation : les habitants par département

Le *pipeline d'agrégation* enchaîne des étapes de calcul, comme un `GROUP BY` en SQL. Voici le nombre d'habitants par département (les deux premiers chiffres du code postal) :

```php
$departements = MongoService::getCollection('villes')->aggregate([
    // 1. Regroupe les villes par département et additionne leurs habitants
    ['$group' => [
        '_id' => ['$substr' => ['$codePostal', 0, 2]],
        'habitants' => ['$sum' => '$nombreHabitant'],
        'villes' => ['$sum' => 1],
    ]],
    // 2. Trie du département le plus peuplé au moins peuplé
    ['$sort' => ['habitants' => -1]],
])->toArray();
```

```sql
-- Équivalent SQL
SELECT SUBSTR(code_postal, 1, 2) AS departement, SUM(nombre_habitant) AS habitants, COUNT(*) AS villes
FROM ville
GROUP BY departement
ORDER BY habitants DESC;
```

### SQL, cache Redis ou MongoDB ?

| | Base SQL | Cache Redis | MongoDB |
|---|---|---|---|
| Modèle | Tables, lignes, relations | Clé => valeur | Collections de documents JSON |
| Schéma | Fixe (`CREATE TABLE`) | Aucun | Souple : chaque document a ses champs |
| Relations | Jointures, clés étrangères | Aucune | Documents imbriqués, références |
| Rôle | Source de vérité de l'application | Copie rapide et temporaire | Source de vérité pour des données hiérarchiques ou variables |
| Exemple | Les commandes d'une boutique | La liste des villes déjà calculée | Un catalogue de produits aux caractéristiques variées |

!!! tip "Bien choisir"

    MongoDB ne remplace pas une base SQL dans tous les cas : dès que les données sont très liées entre elles (commandes, clients, factures), les jointures et les transactions d'une base relationnelle restent plus simples. MongoDB est à l'aise quand une donnée se lit **d'un bloc** avec ses détails (un article et ses commentaires, un produit et ses caractéristiques).

## Récapitulatif

### Les commandes utiles

| Commande | Rôle |
|----------|------|
| `docker compose up -d mongo mongo-express` | Démarre MongoDB et Mongo Express |
| `docker compose exec frankenphp composer require mongodb/mongodb` | Installe la bibliothèque MongoDB |
| `docker compose exec frankenphp php bin/edu ville:import` | Importe les villes dans MongoDB (notre commande) |
| `docker compose exec frankenphp php bin/edu check:config` | Vérifie l'extension, la bibliothèque et la connexion |
| `docker compose exec mongo mongosh app_db` | Ouvre le client en ligne de commande de MongoDB |

### Les fichiers du projet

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

### Dans Symfony

| Edu Framework | Symfony |
|---------------|---------|
| `MongoService::getCollection()` | [Doctrine MongoDB ODM](https://www.doctrine-project.org/projects/mongodb-odm.html){:target="_blank"} (`DocumentManager`) |
| `VilleDocumentRepository` | Un `DocumentRepository` et une classe `#[Document]` |
| `MONGODB_URI`, `MONGODB_DB` | Les mêmes variables, dans la configuration `doctrine_mongodb` |

### Liens

- [Documentation de la bibliothèque PHP MongoDB](https://www.mongodb.com/docs/php-library/current/){:target="_blank"}
- [Les opérateurs de requête](https://www.mongodb.com/docs/manual/reference/operator/query/){:target="_blank"}
- [Mettre des données en cache avec Redis](cache-redis.md)
- [La barre de debug et le profiler](debug-bar.md)
