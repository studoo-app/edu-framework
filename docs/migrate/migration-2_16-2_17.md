# Migrer de la version v2.16 à v2.17

## Introduction
La version 2.17 du framework apporte la **base de documents MongoDB** (`MongoService`) : stocker des documents JSON à côté de la base SQL, avec un bloc MongoDB dans la barre de debug.

Elle est **rétro-compatible** : votre application fonctionne après la mise à jour du framework, **sans modifier votre code ni vos fichiers Docker**. Aucune connexion à MongoDB n'est ouverte tant que votre code n'utilise pas `MongoService`. Les étapes 3.3 à 3.6 sont **optionnelles** : elles ajoutent MongoDB à votre environnement Docker, pour suivre le tutoriel [Stocker des documents avec MongoDB](../build/mongodb.md).

Lien sur les release notes : [v2.17](../changelog.md#v2170-28112026)

!!! info "MongoDB est réservé à Docker"

    PHP a besoin de l'extension **mongodb** pour utiliser MongoDB. Elle est installée dans l'image Docker de l'application (étape 3.3), mais pas avec le serveur local (`php bin/edu start`) : MongoDB n'est utilisable que si l'application tourne dans Docker. La version de PHP ne change pas (**PHP 8.4** minimum).

## Comment migrer ?
Pour migrer de la version 2.16 à la version 2.17, vous devez suivre les étapes suivantes :

1. **Analyser les changements** : lisez la section [Les changements](#les-changements) pour vérifier qu'aucun ne concerne votre projet.
2. **Versionner votre travail** : faites un commit avant de commencer, pour pouvoir revenir en arrière (`git status` ne doit rien afficher). La base de données n'est pas modifiée par cette migration.
3. Faire les actions suivantes :

3.1 **Mettre à jour le framework** :
```Bash
composer update studoo/edu-framework
```

Résultat :
```bash
[...]
Package operations: 0 installs, 1 update, 0 removals
  - Upgrading studoo/edu-framework (dev-main xxxxxxx => dev-main yyyyyyy): Extracting archive
[...]
```

Aucune nouvelle dépendance n'est installée : la bibliothèque `mongodb/mongodb` est seulement **suggérée**, car elle exige l'extension mongodb (étape 3.6).

3.2 **Vérifier la version** :
```Bash
php bin/edu check:config
```

La nouvelle section **MongoDB check** indique si MongoDB est utilisable. Sur le serveur local, sans l'extension :
```text
MongoDB check :
  [X] Extension mongodb absente : MongoDB est utilisable uniquement dans Docker
      (le serveur local php bin/edu start ne permet pas de l'utiliser)
```

Ce message n'est pas une erreur : il indique seulement que MongoDB n'est pas disponible dans cet environnement. La version `v2.17.0` est affichée dans la barre de debug (mode dev) et par la commande `php bin/edu`.

La migration est terminée : les étapes suivantes sont optionnelles.

3.3 **(Optionnel) Ajouter l'extension mongodb au `Dockerfile`** :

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

3.4 **(Optionnel) Ajouter MongoDB à Docker** :

Dans le fichier `compose.yaml`, ajoutez les deux services suivants, au même niveau que le service `database` :

```yaml
  mongo:
    container_name: ${APP_NAME}-mongo
    # Serveur MongoDB : base de documents (MongoService) - https://www.mongodb.com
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
    # Interface web pour explorer les documents MongoDB : http://localhost:8083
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

Dans le service `frankenphp`, ajoutez les variables de MongoDB à la liste `environment:` : dans le réseau Docker, le serveur est joignable par le nom du service (`mongo`).

```yaml
      MONGODB_URI: mongodb://mongo:27017
      MONGODB_DB: ${MONGODB_DB:-app_db}
      MONGO_UI_PORT: ${MONGO_UI_PORT:-8083}
```

Enfin, déclarez le volume de MongoDB dans la liste `volumes:` en fin de fichier :

```diff
 volumes:
   caddy_data:
   caddy_config:
   redisinsight_data:
++  mongo_data:
```

!!! tip "N'ajoutez pas de dépendance à MongoDB"

    N'ajoutez pas `mongo` dans le `depends_on:` du service `frankenphp` : l'application doit pouvoir démarrer même si MongoDB est arrêté, ou si le port `27017` est déjà utilisé par un autre projet sur votre machine (changez alors `MONGODB_PORT` dans le `.env`).

Reconstruisez l'image de l'application (étape 3.3) et démarrez les services :

```Bash
docker compose build frankenphp
docker compose up -d
```

3.5 **(Optionnel) Ajouter la configuration au `.env`** :

```diff
++ ## << Config MongoDB
++ MONGODB_DB=app_db
++ MONGODB_PORT=27017
++ MONGO_UI_PORT=8083
++ ## >> Config MongoDB
```

Ces valeurs sont celles par défaut : la section ne sert qu'à les modifier.

3.6 **(Optionnel) Installer la bibliothèque mongodb/mongodb** :

Elle exige l'extension mongodb : installez-la **dans le conteneur** de l'application.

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

3.7 **Enregistrer la migration** :
```Bash
git add composer.json composer.lock Dockerfile compose.yaml
git commit -m "chore: migration Edu Framework v2.17"
```

N'ajoutez pas le fichier `.env` : il contient vos réglages locaux et n'est jamais versionné. Si votre projet a un fichier `.env.example`, vous pouvez y recopier la section « Config MongoDB » de l'étape 3.5 pour vos coéquipiers.

## Les changements

### **La commande check:config**

`php bin/edu check:config` affiche une nouvelle section **MongoDB check** : extension mongodb, bibliothèque `mongodb/mongodb`, base de documents et connexion au serveur (le mot de passe de `MONGODB_URI` n'est jamais affiché). Sans l'extension, elle indique que MongoDB est utilisable uniquement dans Docker.

### **La commande start**

Si la variable `MONGODB_URI` est définie et que l'extension mongodb est absente, `php bin/edu start` affiche un avertissement : les pages qui utilisent MongoDB afficheront une erreur avec le serveur local.

### **La commande make:deploy**

Le fichier `frankendeploy.yaml` généré déclare l'extension `mongodb` et une section `mongodb` désactivée, à activer si l'application utilise MongoDB en production (voir [Déployer avec FrankenDeploy](../deploy/index.md)).

### **Les nouvelles variables d'environnement**

La v2.17 lit les variables `MONGODB_URI` et `MONGODB_DB`. Elles sont **optionnelles** et ne sont lues que lorsque le code utilise `MongoService`.

!!! note "Votre projet utilise déjà ces noms ?"

    `MONGODB_URI` est le nom utilisé par FrankenDeploy et par Symfony : si votre projet la définit déjà, `MongoService` l'utilise. Le nom de la base est lu dans `MONGODB_DB`, sinon dans le chemin de `MONGODB_URI` (`mongodb://hote:27017/ma_base`), sinon `app_db`.

## Les nouveautés

### **La base de documents MongoDB** (v2.17)

| Fonctionnalité | Ce que l'on apprend |
|----------------|---------------------|
| `MongoService::getCollection()`, `getDatabase()`, `getClient()` | Stocker et lire des documents JSON, imbriquer des données au lieu de les joindre |
| Bloc **MongoDB** de la barre de debug | Observer les commandes envoyées au serveur (collection, filtre, documents, durée) |
| Services Docker `mongo` et `mongo-express` | Explorer les documents d'une base MongoDB |
| Section `mongodb` de `frankendeploy.yaml` | Déployer une application qui utilise MongoDB |

Pour découvrir MongoDB pas à pas : [Stocker des documents avec MongoDB](../build/mongodb.md).
