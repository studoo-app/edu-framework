# DatabaseService : La gestion des données

DatabaseService est une classe qui permet de gérer les données de la base de données. Elle permet de faire des requêtes SQL, de récupérer des données, d'insérer, de mettre à jour et de supprimer des données.

Cette classe est de type Singleton, ce qui signifie qu'il n'y a qu'une seule instance de cette classe dans l'application.
Elle est instanciée automatiquement dans le framework et est accessible dans les controllers.

```mermaid
classDiagram
    class DatabaseService {
        <<Singleton>>
        -PDO $dbConnect$
        +getConnect() PDO$
    }
    class DatabaseInterface {
        <<interface>>
        +getManager() PDO
    }
    class DatabaseMysql
    class DatabaseMariadb
    class DatabasePgsql
    class DatabaseSqlite
    DatabaseMysql ..|> DatabaseInterface
    DatabaseMariadb ..|> DatabaseInterface
    DatabasePgsql ..|> DatabaseInterface
    DatabaseSqlite ..|> DatabaseInterface
    DatabaseService ..> DatabaseInterface : selon DB_TYPE
    DatabaseInterface ..> PDO : getManager()
    DatabaseService --> PDO : getConnect()
```

DatabaseService implémente l'interface de [PHP Data Objects (PDO)](https://www.php.net/manual/fr/book.pdo.php){:target="_blank"} pour autoriser l'accès de PHP aux bases de données

!!! info "Pour aller plus loin"

    Pour plus d'informations sur l'objet PDO, vous pouvez consulter la [documentation officielle](https://www.php.net/manual/fr/book.pdo.php){:target="_blank"}.


## Prérequis
Vous devez avoir une base de données MySQL, MariaDB, PostgreSQL ou SQLite pour utiliser cette classe.

!!! info "PostgreSQL"

    Le type `pgsql` est disponible à partir de la version v2.19.0 d'Edu Framework. Il nécessite l'extension PHP `pdo_pgsql` ; le port par défaut de PostgreSQL est `5432`.
Quelques informations de connexion à la base de données sont nécessaires pour configurer la connexion à la base de données.


## Installation

Pour utiliser la classe DatabaseService, vous devez renseigner les informations de connexion à la base de données dans le fichier `.env` de votre projet.

Vous devez modifier les variables suivantes dans le fichier `.env` :


| Variable | Valeur par défaut | Description                                                                       |
|--------|-------------------|-----------------------------------------------------------------------------------|
| **DB_HOST_STATUS**       | false             | `true` pour activer la connexion à la base de données, `false` pour la désactiver |
| **DB_TYPE**  | mysql             | le type de base de données `mysql` `mariadb` `pgsql` `sqlite`                     |
| **DB_HOST**  | 127.0.0.1         | l'adresse IP ou le nom du serveur de base de données                              |
| **DB_SOCKET**  | 3306              | le port (socket) de la base de données                                            |
| **DB_USER**  | root              | le nom de l'utilisateur de la base de données                                      |
| **DB_PASSWORD**  | root              | le mot de passe de l'utilisateur de la base de données                                   |
| **DB_NAME**  | app_db              | le nom de la base de données                                  |

Exemple de configuration de la base de données dans le fichier `.env` :

```dotenv
## << Config Database
## pour activer la connexion à la base de données, il faut mettre DB_HOST_STATUS=true
DB_HOST_STATUS=false
## Type de base de données (mysql,mariadb,pgsql,sqlite)
DB_TYPE=mysql
## IP ou nom du serveur de base de données
DB_HOST=127.0.0.1
## Port de la base de données
DB_SOCKET=3306
## Nom de l'utilisateur de la base de données
DB_USER=root
## Mot de passe de l'utilisateur de la base de données
DB_PASSWORD=root
## Nom de la base de données
DB_NAME=app_db
## >> Config Database
```

## Utilisation simple

Pour utiliser la classe DatabaseService, voici un exemple simple :

```php
// Recupere l'object PHP PDO
$comBase = DatabaseService::getConnect();
// Requete SQL
$statementPDO = $comBase->query("SELECT * FROM user");
// Recuperation des résultats de la requete
$users = $statementPDO->fetchAll();
```

$commBase est un objet de type PDO qui permet de faire des requêtes SQL sur la base de données.
$commBase->query() permet de faire une requête SQL sur la base de données.
$statementPDO est un objet de type PDOStatement qui contient les résultats de la requête.
$statementPDO->fetchAll() permet de récupérer les résultats de la requête.

## Utilisation avancée

Pour une utilisation plus avancée de la classe DatabaseService, vous pouvez utiliser les méthodes suivantes :

### query($sql)

La méthode query($sql) permet de faire une requête SQL sur la base de données.

```php
$statementPDO = $comBase->query("SELECT * FROM user");
```

### prepare($sql)

La méthode prepare($sql) permet de préparer une requête SQL sur la base de données.

```php
$statementPDO = $comBase->prepare("SELECT * FROM user WHERE id = :id");
$statementPDO->execute(['id' => 1]);
```

### execute($params)

La méthode execute($params) permet d'exécuter une requête préparée avec des paramètres.

```php
$statementPDO->execute(['id' => 1]);
```

### fetchAll()

La méthode fetchAll() permet de récupérer tous les résultats de la requête.

```php
$users = $statementPDO->fetchAll();
```

### fetch()

La méthode fetch() permet de récupérer un seul résultat de la requête.

```php
$user = $statementPDO->fetch();
```


## Lire sur un serveur slave (master / slave)

Avec MySQL, MariaDB ou PostgreSQL, les lectures peuvent être envoyées sur un second serveur, le **slave** (ou réplica), qui recopie les données du serveur principal, le **master**.

Cette fonctionnalité est optionnelle : sans la variable `DB_SLAVE_HOST`, rien ne change pour votre application.

!!! warning "La réplication n'est pas gérée par le framework"

    Le framework ouvre deux connexions, il ne recopie pas les données. La réplication doit être configurée sur les serveurs de base de données, et le slave doit être en lecture seule.

### Configuration

| Variable | Valeur si absente ou vide | Description |
|---|---|---|
| **DB_SLAVE_HOST** | pas de slave | l'adresse IP ou le nom du serveur slave (active la fonctionnalité) |
| **DB_SLAVE_SOCKET** | DB_SOCKET | le port du serveur slave |
| **DB_SLAVE_USER** | DB_USER | le nom de l'utilisateur |
| **DB_SLAVE_PASSWORD** | DB_PASSWORD | le mot de passe de l'utilisateur |
| **DB_SLAVE_NAME** | DB_NAME | le nom de la base de données |

Le type de base de données (`DB_TYPE`) est le même pour les deux serveurs.

```dotenv
DB_HOST=db-master
DB_SLAVE_HOST=db-slave
```

### Utilisation

C'est vous qui choisissez la connexion :

| Méthode | Serveur | Usage |
|---|---|---|
| `DatabaseService::getConnect()` | master | `INSERT`, `UPDATE`, `DELETE`, et relecture d'une donnée qui vient d'être écrite |
| `DatabaseService::getReadConnect()` | slave | `SELECT` |

```php
// Lecture : sur le slave
$users = DatabaseService::getReadConnect()->query("SELECT * FROM user")->fetchAll();

// Écriture : sur le master
$statementPDO = DatabaseService::getConnect()->prepare("INSERT INTO user (name) VALUES (:name)");
$statementPDO->execute(['name' => 'Ada']);
```

La méthode `getReadConnect()` retourne la connexion au master dans les cas suivants :

- aucun slave n'est configuré (ou `DB_TYPE=sqlite`) ;
- une transaction est ouverte sur le master au moment de l'appel ;
- le slave est injoignable (après 2 secondes au maximum) : l'erreur est écrite dans les logs PHP.

!!! warning "Le délai de réplication"

    Une donnée écrite sur le master n'est pas immédiatement présente sur le slave. Pour afficher une donnée juste après l'avoir enregistrée (par exemple après la redirection d'un formulaire), lisez-la avec `getConnect()`.

### Ajouter un slave avec Docker

Le fichier `compose.yaml` du framework ne fournit qu'un serveur MariaDB. Voici comment lui ajouter un slave répliqué.

!!! warning "Pour le développement"

    Cette configuration sert à découvrir la réplication sur votre poste : les mots de passe sont simples et les échanges ne sont pas chiffrés. Les commandes supposent le mot de passe `studoo` et la base `app_db` : adaptez-les à vos valeurs de `DB_PASSWORD` et `DB_NAME`. Sous Windows, utilisez Git Bash.

#### 1. Créer le fichier compose.override.yaml

Créez ce fichier à côté de `compose.yaml` : Docker Compose le lit automatiquement et le fusionne avec le premier, que vous n'avez pas à modifier.

```yaml title="compose.override.yaml"
services:
  database:
    # Journal binaire : le master y enregistre les modifications que le slave rejoue
    command: ["--server-id=1", "--log-bin=mariadb-bin"]

  database-slave:
    container_name: ${APP_NAME}-database-slave
    image: mariadb:latest
    command: ["--server-id=2", "--read-only=1"]
    ports:
      - "${DB_SLAVE_SOCKET:-3307}:3306"
    restart: always
    environment:
      MARIADB_ROOT_PASSWORD: ${DB_PASSWORD:-studoo}
      TZ: Europe/Paris
    volumes:
      - dbslave_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 10s
      timeout: 5s
      retries: 5
      start_period: 30s
    depends_on:
      database:
        condition: service_healthy

  frankenphp:
    # Dans le réseau Docker, le slave est joint par le nom du service, sur le port 3306
    environment:
      DB_SLAVE_HOST: database-slave
      DB_SLAVE_SOCKET: 3306

volumes:
  dbslave_data:
```

#### 2. Démarrer les deux serveurs

```bash
docker compose up -d database database-slave
```

Le conteneur `database` est recréé pour activer le journal binaire ; vos données dans `var/dbdata` sont conservées. Attendez que les deux conteneurs soient à l'état `healthy` (commande `docker compose ps`). Si le port 3307 est déjà pris, définissez `DB_SLAVE_SOCKET` dans le `.env`.

#### 3. Activer la réplication (une seule fois)

Exécutez les commandes dans cet ordre.

Créer sur le master l'utilisateur qui sert à la réplication :

```bash
docker compose exec database mariadb -uroot -pstudoo -e "CREATE USER IF NOT EXISTS 'repl'@'%' IDENTIFIED BY 'studoo'; GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';"
```

Indiquer au slave où se trouve le master :

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "CHANGE MASTER TO MASTER_HOST='database', MASTER_USER='repl', MASTER_PASSWORD='studoo';"
```

Copier la base existante sur le slave, avec la position à partir de laquelle répliquer :

```bash
docker compose exec -T database mariadb-dump -uroot -pstudoo --databases app_db --single-transaction --master-data=1 --gtid | docker compose exec -T database-slave mariadb -uroot -pstudoo
```

Démarrer la réplication :

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "START SLAVE;"
```

Créer l'utilisateur de lecture de l'application. Il est créé sur le master et répliqué sur le slave :

```bash
docker compose exec database mariadb -uroot -pstudoo -e "CREATE OR REPLACE USER 'reader'@'%' IDENTIFIED BY 'studoo'; GRANT SELECT ON app_db.* TO 'reader'@'%';"
```

#### 4. Vérifier

La commande suivante affiche l'état du slave :

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "SHOW SLAVE STATUS\G"
```

Les lignes `Slave_IO_Running` et `Slave_SQL_Running` doivent valoir `Yes`. Sinon, lisez `Last_IO_Error` et `Last_SQL_Error`. La réplication reprend seule après un redémarrage des conteneurs.

#### 5. Configurer l'application

```dotenv
DB_SLAVE_HOST=127.0.0.1
DB_SLAVE_SOCKET=3307
DB_SLAVE_USER=reader
DB_SLAVE_PASSWORD=studoo
```

Ajoutez ces variables dans le `.env`. Avec l'application dans Docker (service `frankenphp`), `compose.override.yaml` remplace l'hôte et le port par `database-slave:3306` ; recréez le conteneur avec `docker compose up -d`.

Ensuite, `php bin/edu start` ne change pas, mais le slave doit être démarré : ajoutez `database-slave` à votre commande `docker compose up -d`.

!!! danger "N'utilisez pas root sur le slave"

    L'option `--read-only` ne bloque pas `root`, qui pourrait écrire sur le slave et le désynchroniser. C'est pourquoi l'application s'y connecte avec l'utilisateur `reader`, limité au `SELECT`.

#### Recommencer le slave à zéro

Supprimez le conteneur du slave, puis son volume (la seconde commande donne son nom, à passer à `docker volume rm`) :

```bash
docker compose rm -sf database-slave
```

```bash
docker volume ls --filter name=dbslave_data
```

Reprenez ensuite les étapes 2 et 3 en entier : les commandes peuvent être rejouées. Pour retirer complètement le slave, supprimez aussi `compose.override.yaml` et les variables `DB_SLAVE_*`.
