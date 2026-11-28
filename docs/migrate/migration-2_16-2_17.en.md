# Migrate from version v2.16 to v2.17

## Introduction
Version 2.17 of the framework brings the **MongoDB document database** (`MongoService`): storing JSON documents next to the SQL database, with a MongoDB block in the debug bar.

It is **backward compatible**: your application works after updating the framework, **without changing your code or your Docker files**. No connection to MongoDB is opened as long as your code does not use `MongoService`. Steps 3.3 to 3.6 are **optional**: they add MongoDB to your Docker environment, to follow the [Storing documents with MongoDB](../build/mongodb.md) tutorial.

Release notes: [v2.17](../changelog.md#v2170-28112026)

!!! info "MongoDB is for Docker only"

    PHP needs the **mongodb** extension to use MongoDB. It is installed in the Docker image of the application (step 3.3), but not with the built-in server (`php bin/edu start`): MongoDB can only be used when the application runs in Docker. The PHP version does not change (**PHP 8.4** minimum).

## How to migrate?
To migrate from version 2.16 to version 2.17, follow these steps:

1. **Review the changes**: read the [Changes](#changes) section to check that none of them affects your project.
2. **Version your work**: make a commit before you start, so that you can go back (`git status` must show nothing). The database is not modified by this migration.
3. Perform the following actions:

3.1 **Update the framework**:
```Bash
composer update studoo/edu-framework
```

Result:
```bash
[...]
Package operations: 0 installs, 1 update, 0 removals
  - Upgrading studoo/edu-framework (dev-main xxxxxxx => dev-main yyyyyyy): Extracting archive
[...]
```

No new dependency is installed: the `mongodb/mongodb` library is only **suggested**, because it requires the mongodb extension (step 3.6).

3.2 **Check the version**:
```Bash
php bin/edu check:config
```

The new **MongoDB check** section tells whether MongoDB can be used. With the built-in server, without the extension:
```text
MongoDB check :
  [X] Extension mongodb absente : MongoDB est utilisable uniquement dans Docker
      (le serveur local php bin/edu start ne permet pas de l'utiliser)
```

This message is not an error: it only means that MongoDB is not available in this environment. Version `v2.17.0` is shown in the debug bar (dev mode) and by the `php bin/edu` command.

The migration is complete: the following steps are optional.

3.3 **(Optional) Add the mongodb extension to the `Dockerfile`**:

```diff
 RUN install-php-extensions \
     pdo_sqlite \
     pdo_mysql \
     mbstring \
     openssl \
     zip \
     intl \
--    opcache
++    opcache \
++    mongodb
```

3.4 **(Optional) Add MongoDB to Docker**:

In the `compose.yaml` file, add the following two services, at the same level as the `database` service:

```yaml
  mongo:
    container_name: ${APP_NAME}-mongo
    # MongoDB server: document database (MongoService) - https://www.mongodb.com
    image: mongo:8
    ports:
      - "${MONGODB_PORT:-27017}:27017"
    volumes:
      - mongo_data:/data/db
    healthcheck:
      test: ["CMD", "mongosh", "--quiet", "--eval", "db.adminCommand('ping').ok"]
      interval: 10s
      timeout: 5s
      retries: 5
      start_period: 20s
    restart: always

  mongo-express:
    container_name: ${APP_NAME}-mongo-express
    # Web interface to explore the MongoDB documents: http://localhost:8083
    image: mongo-express:latest
    ports:
      - "${MONGO_UI_PORT:-8083}:8081"
    environment:
      ME_CONFIG_MONGODB_URL: mongodb://mongo:27017/
      ME_CONFIG_BASICAUTH: "false"
    depends_on:
      mongo:
        condition: service_healthy
    restart: always
```

In the `frankenphp` service, add the MongoDB variables to the `environment:` list: inside the Docker network, the server is reached by the service name (`mongo`).

```yaml
      MONGODB_URI: mongodb://mongo:27017
      MONGODB_DB: ${MONGODB_DB:-app_db}
      MONGO_UI_PORT: ${MONGO_UI_PORT:-8083}
```

Finally, declare the MongoDB volume in the `volumes:` list at the end of the file:

```diff
 volumes:
   caddy_data:
   caddy_config:
   redisinsight_data:
++  mongo_data:
```

!!! tip "Do not add a dependency on MongoDB"

    Do not add `mongo` to the `depends_on:` of the `frankenphp` service: the application must be able to start even if MongoDB is stopped, or if port `27017` is already used by another project on your machine (in that case, change `MONGODB_PORT` in the `.env` file).

Rebuild the image of the application (step 3.3) and start the services:

```Bash
docker compose build frankenphp
docker compose up -d
```

3.5 **(Optional) Add the configuration to the `.env` file**:

```diff
++ ## << Config MongoDB
++ MONGODB_DB=app_db
++ MONGODB_PORT=27017
++ MONGO_UI_PORT=8083
++ ## >> Config MongoDB
```

These are the default values: the section is only useful to change them.

3.6 **(Optional) Install the mongodb/mongodb library**:

It requires the mongodb extension: install it **in the container** of the application.

```Bash
docker compose exec frankenphp composer require mongodb/mongodb
docker compose exec frankenphp php bin/edu check:config
```

```text
MongoDB check :
  [*] Extension mongodb et bibliothèque mongodb/mongodb installées
  [*] Base de documents : app_db (variable MONGODB_DB)
  [*] Serveur MongoDB mongodb://mongo:27017 joignable (version 8.x)
```

3.7 **Commit the migration**:
```Bash
git add composer.json composer.lock Dockerfile compose.yaml
git commit -m "chore: Edu Framework v2.17 migration"
```

Do not add the `.env` file: it contains your local settings and is never versioned. If your project has a `.env.example` file, you can copy the "Config MongoDB" section of step 3.5 into it for your teammates.

## Changes

### **The check:config command**

`php bin/edu check:config` shows a new **MongoDB check** section: mongodb extension, `mongodb/mongodb` library, document database and connection to the server (the password of `MONGODB_URI` is never shown). Without the extension, it says that MongoDB can only be used in Docker.

### **The start command**

If the `MONGODB_URI` variable is defined and the mongodb extension is missing, `php bin/edu start` shows a warning: the pages that use MongoDB will show an error with the built-in server.

### **The make:deploy command**

The generated `frankendeploy.yaml` file declares the `mongodb` extension and a disabled `mongodb` section, to enable if the application uses MongoDB in production (see [Deploying with FrankenDeploy](../deploy/index.md)).

### **New environment variables**

v2.17 reads the `MONGODB_URI` and `MONGODB_DB` variables. They are **optional** and only read when the code uses `MongoService`.

!!! note "Does your project already use these names?"

    `MONGODB_URI` is the name used by FrankenDeploy and Symfony: if your project already defines it, `MongoService` uses it. The name of the database is read from `MONGODB_DB`, otherwise from the path of `MONGODB_URI` (`mongodb://host:27017/my_database`), otherwise `app_db`.

## New features

### **The MongoDB document database** (v2.17)

| Feature | What you learn |
|---------|----------------|
| `MongoService::getCollection()`, `getDatabase()`, `getClient()` | Store and read JSON documents, embed data instead of joining it |
| **MongoDB** block of the debug bar | Observe the commands sent to the server (collection, filter, documents, duration) |
| `mongo` and `mongo-express` Docker services | Explore the documents of a MongoDB database |
| `mongodb` section of `frankendeploy.yaml` | Deploy an application that uses MongoDB |

To discover MongoDB step by step: [Storing documents with MongoDB](../build/mongodb.md).
