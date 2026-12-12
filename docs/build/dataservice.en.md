# DatabaseService: Handling data

DatabaseService is a class for managing the data in the database. It lets you run SQL queries, fetch data, and insert, update and delete data.

This class is a Singleton, which means there is only one instance of this class in the application.
It is instantiated automatically by the framework and is available in controllers.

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
    DatabaseService ..> DatabaseInterface : depending on DB_TYPE
    DatabaseInterface ..> PDO : getManager()
    DatabaseService --> PDO : getConnect()
```

DatabaseService implements the [PHP Data Objects (PDO)](https://www.php.net/manual/fr/book.pdo.php){:target="_blank"} interface to give PHP access to databases

!!! info "Going further"

    For more information about the PDO object, see the [official documentation](https://www.php.net/manual/fr/book.pdo.php){:target="_blank"}.


## Prerequisites
You need a MySQL, MariaDB, PostgreSQL or SQLite database to use this class.

!!! info "PostgreSQL"

    The `pgsql` type is available from Edu Framework v2.19.0. It requires the PHP `pdo_pgsql` extension; the default PostgreSQL port is `5432`.
Some database connection details are required to configure the database connection.


## Installation

To use the DatabaseService class, you must fill in the database connection details in your project's `.env` file.

You must edit the following variables in the `.env` file:


| Variable | Default value | Description                                                                       |
|--------|-------------------|-----------------------------------------------------------------------------------|
| **DB_HOST_STATUS**       | false             | `true` to enable the database connection, `false` to disable it                   |
| **DB_TYPE**  | mysql             | the database type `mysql` `mariadb` `pgsql` `sqlite`                              |
| **DB_HOST**  | 127.0.0.1         | the IP address or name of the database server                                     |
| **DB_SOCKET**  | 3306              | the database port (socket)                                                        |
| **DB_USER**  | root              | the database user name                                                            |
| **DB_PASSWORD**  | root              | the database user's password                                                      |
| **DB_NAME**  | app_db              | the database name                                                               |

Example database configuration in the `.env` file:

```dotenv
## << Config Database
## to enable the database connection, set DB_HOST_STATUS=true
DB_HOST_STATUS=false
## Database type (mysql,mariadb,pgsql,sqlite)
DB_TYPE=mysql
## IP or name of the database server
DB_HOST=127.0.0.1
## Database port
DB_SOCKET=3306
## Database user name
DB_USER=root
## Database user's password
DB_PASSWORD=root
## Database name
DB_NAME=app_db
## >> Config Database
```

## Basic usage

Here is a simple example of using the DatabaseService class:

```php
// Get the PHP PDO object
$comBase = DatabaseService::getConnect();
// SQL query
$statementPDO = $comBase->query("SELECT * FROM user");
// Fetch the query results
$users = $statementPDO->fetchAll();
```

$commBase is a PDO object used to run SQL queries on the database.
$commBase->query() runs an SQL query on the database.
$statementPDO is a PDOStatement object that holds the query results.
$statementPDO->fetchAll() fetches the query results.

## Advanced usage

For more advanced use of the DatabaseService class, you can use the following methods:

### query($sql)

The query($sql) method runs an SQL query on the database.

```php
$statementPDO = $comBase->query("SELECT * FROM user");
```

### prepare($sql)

The prepare($sql) method prepares an SQL query on the database.

```php
$statementPDO = $comBase->prepare("SELECT * FROM user WHERE id = :id");
$statementPDO->execute(['id' => 1]);
```

### execute($params)

The execute($params) method executes a prepared statement with parameters.

```php
$statementPDO->execute(['id' => 1]);
```

### fetchAll()

The fetchAll() method fetches all the query results.

```php
$users = $statementPDO->fetchAll();
```

### fetch()

The fetch() method fetches a single result from the query.

```php
$user = $statementPDO->fetch();
```


## Reading from a slave server (master / slave)

With MySQL, MariaDB or PostgreSQL, reads can be sent to a second server, the **slave** (or replica), which copies the data of the main server, the **master**.

This feature is optional: without the `DB_SLAVE_HOST` variable, nothing changes for your application.

!!! warning "The framework does not handle replication"

    The framework opens two connections, it does not copy the data. Replication must be configured on the database servers, and the slave must be read-only.

### Configuration

| Variable | Value if missing or empty | Description |
|---|---|---|
| **DB_SLAVE_HOST** | no slave | IP address or name of the slave server (enables the feature) |
| **DB_SLAVE_SOCKET** | DB_SOCKET | port of the slave server |
| **DB_SLAVE_USER** | DB_USER | user name |
| **DB_SLAVE_PASSWORD** | DB_PASSWORD | user password |
| **DB_SLAVE_NAME** | DB_NAME | database name |

The database type (`DB_TYPE`) is the same for both servers.

```dotenv
DB_HOST=db-master
DB_SLAVE_HOST=db-slave
```

### Usage

You choose the connection:

| Method | Server | Use |
|---|---|---|
| `DatabaseService::getConnect()` | master | `INSERT`, `UPDATE`, `DELETE`, and reading back data that has just been written |
| `DatabaseService::getReadConnect()` | slave | `SELECT` |

```php
// Read: on the slave
$users = DatabaseService::getReadConnect()->query("SELECT * FROM user")->fetchAll();

// Write: on the master
$statementPDO = DatabaseService::getConnect()->prepare("INSERT INTO user (name) VALUES (:name)");
$statementPDO->execute(['name' => 'Ada']);
```

The `getReadConnect()` method returns the master connection in the following cases:

- no slave is configured (or `DB_TYPE=sqlite`);
- a transaction is open on the master when the method is called;
- the slave is unreachable (after 2 seconds at most): the error is written to the PHP logs.

!!! warning "Replication lag"

    Data written to the master is not immediately available on the slave. To display data right after saving it (for example after a form redirect), read it with `getConnect()`.

### Adding a slave with Docker

The framework's `compose.yaml` file only provides one MariaDB server. Here is how to add a replicated slave to it.

!!! warning "For development"

    This setup is meant to discover replication on your computer: the passwords are simple and the traffic is not encrypted. The commands assume the password `studoo` and the database `app_db`: adapt them to your `DB_PASSWORD` and `DB_NAME` values. On Windows, use Git Bash.

#### 1. Create the compose.override.yaml file

Create this file next to `compose.yaml`: Docker Compose reads it automatically and merges it with the first one, which you do not have to modify.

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

#### 2. Start both servers

```bash
docker compose up -d database database-slave
```

The `database` container is recreated to enable the binary log; your data in `var/dbdata` is kept. Wait until both containers are `healthy` (`docker compose ps` command). If port 3307 is already taken, set `DB_SLAVE_SOCKET` in the `.env`.

#### 3. Enable replication (only once)

Run the commands in this order.

Create on the master the user used for replication:

```bash
docker compose exec database mariadb -uroot -pstudoo -e "CREATE USER IF NOT EXISTS 'repl'@'%' IDENTIFIED BY 'studoo'; GRANT REPLICATION SLAVE ON *.* TO 'repl'@'%';"
```

Tell the slave where the master is:

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "CHANGE MASTER TO MASTER_HOST='database', MASTER_USER='repl', MASTER_PASSWORD='studoo';"
```

Copy the existing database to the slave, with the position to replicate from:

```bash
docker compose exec -T database mariadb-dump -uroot -pstudoo --databases app_db --single-transaction --master-data=1 --gtid | docker compose exec -T database-slave mariadb -uroot -pstudoo
```

Start replication:

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "START SLAVE;"
```

Create the application's read user. It is created on the master and replicated to the slave:

```bash
docker compose exec database mariadb -uroot -pstudoo -e "CREATE OR REPLACE USER 'reader'@'%' IDENTIFIED BY 'studoo'; GRANT SELECT ON app_db.* TO 'reader'@'%';"
```

#### 4. Check

The following command shows the state of the slave:

```bash
docker compose exec database-slave mariadb -uroot -pstudoo -e "SHOW SLAVE STATUS\G"
```

The `Slave_IO_Running` and `Slave_SQL_Running` lines must be `Yes`. Otherwise, read `Last_IO_Error` and `Last_SQL_Error`. Replication resumes on its own after the containers restart.

#### 5. Configure the application

```dotenv
DB_SLAVE_HOST=127.0.0.1
DB_SLAVE_SOCKET=3307
DB_SLAVE_USER=reader
DB_SLAVE_PASSWORD=studoo
```

Add these variables to the `.env`. With the application in Docker (`frankenphp` service), `compose.override.yaml` replaces the host and port with `database-slave:3306`; recreate the container with `docker compose up -d`.

Afterwards, `php bin/edu start` does not change, but the slave has to be running: add `database-slave` to your `docker compose up -d` command.

!!! danger "Do not use root on the slave"

    The `--read-only` option does not block `root`, which could write to the slave and put it out of sync. This is why the application connects to it with the `reader` user, limited to `SELECT`.

#### Starting the slave over

Remove the slave container, then its volume (the second command gives its name, to pass to `docker volume rm`):

```bash
docker compose rm -sf database-slave
```

```bash
docker volume ls --filter name=dbslave_data
```

Then run steps 2 and 3 again in full: the commands can be replayed. To remove the slave completely, also delete `compose.override.yaml` and the `DB_SLAVE_*` variables.
