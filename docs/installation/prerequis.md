# Avant de démarrer

Deux façons de travailler avec le framework s'offrent à vous :

- **Installation sur votre système** : PHP, Composer et les outils sont installés directement sur votre poste, l'application démarre avec `php bin/edu start`.
- **Installation via Docker** : l'application et ses services tournent dans des conteneurs, seul Docker est installé sur votre poste.

Chaque option a ses avantages et ses inconvénients : comparez-les, puis installez uniquement les composants de l'option choisie.

## Choisir son mode d'installation

|                                   | :octicons-device-desktop-16: Sur son système                                                                     | :simple-docker: Via Docker                                                                                      |
|-----------------------------------|------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------|
| **Composants à installer**        | Gestionnaire de paquets, Git, PHP 8.4 et ses extensions, Composer, cURL                                          | Git et Docker Desktop                                                                                           |
| **Mise en route**                 | :material-alert: Plusieurs installations, extensions à activer à la main dans le `php.ini`                       | :material-check: Une commande : `docker compose up -d --build` (le premier build prend quelques minutes)        |
| **Version de PHP**                | :material-alert: Celle de votre poste : à mettre à jour vous-même, partagée par tous vos projets                 | :material-check: PHP 8.4 et toutes les extensions sont fournis par l'image, identiques pour tout le monde       |
| **Proximité avec la production**  | :material-alert: Votre poste diffère du serveur (OS, versions, configuration)                                    | :material-check: Même base que l'image de [production](../deploy/index.md)                                      |
| **Performances**                  | :material-check: Natives : démarrage et exécution rapides                                                        | :material-alert: Plus lent sur macOS et Windows, à cause du partage des fichiers entre le poste et le conteneur |
| **Ressources de la machine**      | :material-check: Légères                                                                                         | :material-alert: Docker Desktop consomme de la mémoire et de l'espace disque, pénible sur une machine modeste   |
| **Prérequis matériel**            | :material-check: Aucun                                                                                           | :material-alert: Virtualisation activée (WSL 2 sous Windows)                                                    |
| **Commandes du framework**        | :material-check: Directes : `php bin/edu ...`                                                                    | :material-alert: Préfixées : `docker compose exec frankenphp php bin/edu ...`                                   |
| **Débogage dans l'IDE**           | :material-check: L'IDE utilise directement le PHP du poste                                                       | :material-alert: Configuration supplémentaire (interpréteur distant, correspondance des chemins)                |
| **Plusieurs projets en parallèle**| :material-alert: Une seule version de PHP active à la fois                                                       | :material-check: Chaque projet a ses conteneurs, ports paramétrables dans le `.env`                             |
| **Apprentissage**                 | :material-check: Vous apprenez à maîtriser chaque brique de votre poste de travail                               | :material-alert: Notions Docker à acquérir (image, conteneur, volume)                                           |
| **Désinstallation**               | :material-alert: Chaque outil est à désinstaller séparément                                                      | :material-check: `docker compose down` puis suppression des images                                              |

!!! tip "Le meilleur des deux mondes"

    Rien ne vous empêche de combiner les deux : PHP sur votre poste pour la rapidité, et les services (MariaDB, Mailpit...) dans Docker pour ne pas les installer. C'est le flux décrit dans [Démarrer les services](start-services.md).

## Liste des composants nécessaires

Pour chaque composant, nous avons réalisé une page d'aide à l'installation et à l'utilisation :

=== ":octicons-device-desktop-16: Installation sur son système"

    - [ ] [:simple-homebrew: Gestionnaire de paquets](prerequis.md#gestionnaire-de-paquets)
    - [ ] [:simple-git: Gestionnaire des versions](prerequis.md#gestionnaire-des-versions)
    - [ ] [:simple-php: Environnement de développement](prerequis.md#environnement-de-developpement) 
        * [ ] OpenSSL extension
        * [ ] mbstring extension
        * [ ] pdo_mysql extension
        * [ ] pdo_sqlite extension
    - [ ] [:simple-composer: Gestionnaire de dépendance](prerequis.md#gestionnaire-de-dependance)
    - [ ] [:simple-curl: Commande CURL](prerequis.md#commande-curl) 
    - [ ] [:simple-docker: Environnement local](prerequis.md#environnement-local) (conseillé pour les services)

=== ":simple-docker: Installation via Docker"

    - [ ] [:simple-git: Gestionnaire des versions](prerequis.md#gestionnaire-des-versions)
    - [ ] [:simple-docker: Environnement local](prerequis.md#environnement-local)

    Sans PHP ni Composer sur votre poste, créez le projet avec l'image Docker officielle de Composer (remplacez **NOM_DU_PROJET** par le nom de votre projet) :

    ```bash
    docker run --rm -v "$PWD":/app -w /app composer create-project studoo/edu-framework-skeleton NOM_DU_PROJET --ignore-platform-reqs
    ```

    Puis suivez la page [L'application dans Docker](docker.md).

___

## :simple-homebrew: Gestionnaire de paquets

Un poste de développeur (ou toute personne qui travaille dans l'informatique), se doit de bien maitriser son poste de travail. (appelé aussi "setup")

Pour faciliter les installations et la maintenance de votre setup, nous vous recommandons d'utiliser un "gestionnaire de paquets"

**"Gestionnaire de paquets"** (système) installe les programmes que vous connaissez et aimez à partir de la ligne de commande (CLI) avec un minimum de friction. Il :

- Élimine les fenêtres contextuelles de permission
- Masque les installations de type assistant GUI
- Évite la pollution PATH de l'installation de nombreux programmes
- Évite les effets secondaires inattendus de l'installation et de la désinstallation de programmes
- Trouve et installe automatiquement les dépendances
- Effectue toutes les étapes de configuration supplémentaires pour obtenir un programme fonctionnel

**Installation**

=== ":fontawesome-brands-windows: WINDOWS via Scoop"

    !!! warning "Information importante"
    
        Ne pas ouvrir le PowerShell en mode administrateur

    Pour installer "Scoop", suivre les instructions :

    Ouvrir un terminal PowerShell et taper les commandes suivantes :
    ```bash
    Set-ExecutionPolicy -ExecutionPolicy RemoteSigned -Scope CurrentUser
    ```
    ```bash
    Invoke-RestMethod -Uri https://get.scoop.sh | Invoke-Expression
    ```

    Pour plus informations, visitez le site [https://scoop.sh](https://scoop.sh){:target="_blank"}

=== ":fontawesome-brands-windows: WINDOWS via Chocolatey"

    Suivre les instructions sur :simple-chocolatey: [https://community.chocolatey.org](https://community.chocolatey.org/){:target="_blank"}

=== ":fontawesome-brands-apple: MAC OS"

    !!! warning "Information importante"
    
        L'installation de Xcode Command Line tools d'Apple peut être nécessaire.

        Tapez la commande dans un terminal `xcode-select --install`

    Pour installer "Brew", suivre les instructions dans le "Installer Homebrew" :
    
    ```bash
    /bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"
    ```

    Pour plus informations, visitez le site [https://brew.sh](https://brew.sh){:target="_blank"}

___

## :simple-git: Gestionnaire des versions

Nous allons utiliser un système de contrôle de version distribué appelé "GIT"

Il permet de suivre les modifications apportées à un ensemble de fichiers au fil du temps, ce qui facilite la collaboration entre les développeurs.

Il offre également des fonctionnalités avancées telles que la possibilité de revenir à des versions antérieures de fichiers, de gérer les conflits de fusion et de collaborer avec d'autres développeurs.

Pour savoir sur GIT est installé sur votre poste de travail, tapez cette commande dans un terminal

````Bash
git --version
````

!!! note "Résultat attendu"

    Ce résultat est un exemple et il ne sera probablement pas le vôtre.

    ````Bash
    git version 2.39.2 (Apple Git-143)
    ````

**Installation**

=== ":fontawesome-brands-windows: WINDOWS via Scoop"

     Pour installation GIT, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    scoop bucket add main
    ```
    ```bash
    scoop install main/git
    ```

    Pour plus informations, visitez le site [https://scoop.sh/#/apps?q=git](https://scoop.sh/#/apps?q=git&id=95a0a6fa98a17215837dbe3e38b75262d6d4d7ae){:target="_blank"}

=== ":fontawesome-brands-windows: WINDOWS via Chocolatey"

     Pour installation GIT, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    choco install git
    ```

    Pour plus informations, visitez le site [https://community.chocolatey.org/packages/git](https://community.chocolatey.org/packages/git){:target="_blank"}

=== ":fontawesome-brands-apple: MAC OS"

    Pour installation GIT, ouvrez un terminal
    
    ```bash
    brew install git
    ```

    Pour plus informations, visitez le site [https://formulae.brew.sh/formula/git](https://formulae.brew.sh/formula/git#default){:target="_blank"}

___

## :simple-php: Environnement de développement

Ce framework utilise le langage PHP, plus information sur [https://www.php.net](https://www.php.net){:target="_blank"}

Pour savoir si PHP est installé sur votre machine, ouvrez un terminal et saisir cette commande :

````Bash
php -v
````

!!! note "Résultat attendu"

    Ce résultat est un exemple et il ne sera probablement pas le vôtre.

    ````Bash
    PHP 8.4.11 (cli) (built: Sep  2 2026 16:08:36) (NTS)
    Copyright (c) The PHP Group
    Zend Engine v4.4.11, Copyright (c) Zend Technologies
    with Zend OPcache v8.4.11, Copyright (c), by Zend Technologies
    ````

**Installation**

!!! warning "Version obligatoire"

    Le framework nécessite au minimum la version PHP 8.4, nous vous recommandons d'installer la version 8.4 ou plus (8.5)

=== ":fontawesome-brands-windows: WINDOWS via Scoop"

     Pour installation PHP, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    scoop bucket add versions
    ```
    ```bash
    scoop install versions/php84
    ```

    Pour plus informations, visitez le site [https://scoop.sh/#/apps?q=php](https://scoop.sh/#/apps?q=php&id=5101819badef2a2c45455bdb63c0036655741250){:target="_blank"}

=== ":fontawesome-brands-windows: WINDOWS via Chocolatey"

     Pour installation PHP, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    choco install php
    ```

    Pour plus informations, visitez le site [https://community.chocolatey.org/packages/php](https://community.chocolatey.org/packages/php){:target="_blank"}

=== ":fontawesome-brands-apple: MAC OS"

    Pour installation PHP, ouvrez un terminal
    
    ```bash
    brew install php@8.4
    ```

    Pour plus informations, visitez le site [https://formulae.brew.sh/formula/php](https://formulae.brew.sh/formula/php#default){:target="_blank"}

### Activation des extensions

#### Ou se trouve votre fichier php.ini
Pour savoir ou se trouve votre fichier php.ini, vous pouvez utiliser la commande suivante :

````Bash
php --ini
````
Vous aurez un résultat similaire à celui-ci :

````Bash
Configuration File (php.ini) Path: /usr/local/etc/php/8.4
Loaded Configuration File:         /usr/local/etc/php/8.4/php.ini
Scan for additional .ini files in: /usr/local/etc/php/8.4/conf.d 
Additional .ini files parsed:      /usr/local/etc/php/8.4/conf.d/ext-opcache.ini
````
Dans cet exemple, le fichier php.ini se trouve dans le dossier "/usr/local/etc/php/8.4". 

#### OpenSSL extension
Pour cela, vous devez ouvrir votre fichier php.ini et décommenter la ligne suivante :

````text title="php.ini"
;extension=openssl
````
Enlever le point-virgule pour activer l'extension.

#### mbstring extension
Pour cela, vous devez ouvrir votre fichier php.ini et décommenter la ligne suivante :

````Bash
;extension=mbstring
````
Enlever le point-virgule pour activer l'extension.

#### pdo_mysql extension
Pour cela, vous devez ouvrir votre fichier php.ini et décommenter la ligne suivante :

````Bash
;extension=pdo_mysql
````
Enlever le point-virgule pour activer l'extension.

#### pdo_sqlite extension

!!! warning "A partir de la version v2.3.0"

    L'extension `pdo_sqlite` est nécessaire au fonctionnement du service de logs,
    de la [barre de debug et du profiler](../build/debug-bar.md).

Pour cela, vous devez ouvrir votre fichier php.ini et décommenter la ligne suivante :

````Bash
;extension=pdo_sqlite
````
Enlever le point-virgule pour activer l'extension.

#### excimer extension (optionnelle)

L'extension `excimer` active le [profiler de code](../build/debug-bar.md#le-profiler-de-code) de la barre de debug.
Elle est déjà installée dans l'image Docker du framework. Hors Docker :

````Bash
pecl install excimer
````
Puis ajoutez la ligne `extension=excimer` dans votre fichier php.ini.

___

## :simple-composer: Gestionnaire de dépendance

Pour gérer les installations des libraries ou des packages dans le projet, nous utilisons un gestionnaire de dépendance appelé "COMPOSER".

Pour savoir si COMPOSER est installé sur votre machine, ouvrez un terminal et saisir cette commande :

```Bash
composer --version
```

!!! note "Résultat attendu"

    Ce résultat est un exemple et il ne sera probablement pas le vôtre.

    ````Bash
    Composer version 2.5.8 
    ````

**Installation**

=== ":fontawesome-brands-windows: WINDOWS via Scoop"

     Pour installation COMPOSER, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    scoop bucket add main
    ```
    ```bash
    scoop install main/composer
    ```

    Pour plus informations, visitez le site [https://scoop.sh/#/apps?q=composer](https://scoop.sh/#/apps?q=composer&id=9ce50f006acbb8649de41c1a38794e190a8c4453){:target="_blank"}

=== ":fontawesome-brands-windows: WINDOWS via Chocolatey"

     Pour installation composer, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    choco install composer
    ```

    Pour plus informations, visitez le site [https://community.chocolatey.org/packages/composer](https://community.chocolatey.org/packages/composer){:target="_blank"}

=== ":fontawesome-brands-apple: MAC OS"

    Pour installation COMPOSER, ouvrez un terminal
    
    ```bash
    brew install composer
    ```

    Pour plus informations, visitez le site [https://formulae.brew.sh/formula/composer](https://formulae.brew.sh/formula/composer#default){:target="_blank"}

___

## :simple-curl: Commande CURL

Souvent utilisé pour les requêtes HTTP, CURL est un outil en ligne de commande pour transférer des données avec des URL.

Il est souvent utilisé pour tester des API, des scripts ou télécharger des fichiers.

Plus d'information sur [https://curl.se](https://curl.se){:target="_blank"}


```Bash
curl --version
```

!!! note "Résultat attendu"

    Ce résultat est un exemple et il ne sera probablement pas le vôtre.

    ````Bash
    curl 7.79.1 (x86_64-apple-darwin21.1.0) libcurl/7.79.1 (SecureTransport) LibreSSL/2.8.3 zlib/1.2.11 nghttp2/1.45.1
    Release-Date: 2021-09-22
    Protocols: dict file ftp ftps gopher http https imap imaps ldap ldaps pop3 pop3s rtsp smb smbs smtp smtps telnet tftp
    Features: alt-svc AsynchDNS GSS-API HTTP2 HTTPS-proxy IPv6 Kerberos Largefile libz MultiSSL NTLM NTLM_WB SPNEGO SSL UnixSockets
    ````

**Installation**


=== ":fontawesome-brands-windows: WINDOWS via Scoop"

    Pour installer la commande "curl", suivre les instructions :

    ```bash
    scoop bucket add main
    ```
    ```bash
    scoop install main/curl
    ```

    Pour plus informations, visitez le site [https://scoop.sh/#/apps?q=curl](https://scoop.sh/#/apps?q=curl&id=09e3750a1f0a703b6de0f8fa4ca1263ef5d59ad3){:target="_blank"}

=== ":fontawesome-brands-windows: WINDOWS via Chocolatey"

     Pour installation CURL, ouvrez un terminal (PowerShell) pour installer le bucket :

    ```bash
    choco install curl
    ```

    Pour plus informations, visitez le site [https://community.chocolatey.org/packages/curl](https://community.chocolatey.org/packages/curl){:target="_blank"}

=== ":fontawesome-brands-apple: MAC OS"

    Pour installer la commande "curl", suivre les instructions :
    
    ```bash
    brew install curl
    ```

    Pour plus informations, visitez le site [https://formulae.brew.sh/formula/curl](https://formulae.brew.sh/formula/curl#default){:target="_blank"}

___

## :simple-docker: Environnement local

Pour émuler les services utilisés par le framework, comme MySQL par exemple, nous vous encourageons vivement à utiliser Docker.

Docker est une plateforme de virtualisation légère qui permet d'isoler et de gérer facilement des applications dans des conteneurs. En utilisant Docker, vous pouvez créer et exécuter des conteneurs pour les différents services nécessaires à votre framework, tels que MySQL, sans avoir à les installer directement sur votre machine. Cela vous permet de gagner du temps et de simplifier le processus de développement. Alors n'hésitez pas à utiliser Docker pour émuler vos services !

Plus d'information sur l'installation [Docker desktop](https://www.docker.com){:target="_blank"}

La framework est livré avec un fichier `compose.yml` qui vous permet de démarrer rapidement les services nécessaires à votre projet.
Pour plus d'informations, on en reparle dans la section "Démarrer les services".

!!! info "Information importante"

    L'utilisation de DOCKER n'est pas obligatoire. Néanmoins, Docker est un outil essentiel pour les développeurs modernes.

    Vous pouvez utiliser les services directement sur votre machine (mysql, wamp ...), mais cela peut être plus complexe et plus long. Il fige également les versions des services installés. Ce qui peut poser des problèmes de compatibilité avec les versions utilisées par le framework.