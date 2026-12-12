<?php

namespace Core\Environment;

use Studoo\EduFramework\Core\Environment\RuntimeStacks;
use Studoo\EduFramework\Core\Environment\ServiceStacks;
use Studoo\EduFramework\Core\Environment\Stack;

/**
 * Stacks de la page /_debug/env : état, version et adresse de chaque stack selon la configuration.
 * Les serveurs sont remplacés par des sondes factices (aucun service n'est nécessaire)
 */
class StacksTest extends EnvironmentTestCase
{
    /**
     * FrankenPHP : versions de FrankenPHP et de Caddy lues dans "frankenphp version", mode worker
     */
    public function testWebStackWithFrankenphp(): void
    {
        $probe = $this->fakeProbe(['frankenphpVersion' => 'FrankenPHP v1.13.0 PHP 8.4.26 Caddy v2.11.7 h1:abc']);
        $server = ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost', 'FRANKENPHP_WORKER' => '1', 'DOCUMENT_ROOT' => '/app/public'];

        $web = (new RuntimeStacks($probe, 'frankenphp', $server))->web();

        self::assertSame('FrankenPHP', $web['product']);
        self::assertSame('1.13.0', $web['version']);
        self::assertSame('Caddy 2.11.7', $web['details']['Serveur HTTP']);
        self::assertSame('worker (application gardée en mémoire)', $web['details']['Mode']);
        self::assertSame('https://localhost', $web['endpoint']);
        self::assertSame('HTTPS', $web['protocol']);
        self::assertSame(Stack::OK, $web['status']);
    }

    /**
     * Serveur PHP intégré (php bin/edu start) et autre serveur (Apache, CLI...)
     */
    public function testWebStackWithBuiltInServerAndOtherSapi(): void
    {
        $server = ['HTTP_HOST' => 'localhost:8042', 'HTTPS' => 'off'];

        $builtIn = (new RuntimeStacks($this->fakeProbe(), 'cli-server', $server))->web();
        self::assertSame('Serveur PHP intégré', $builtIn['product']);
        self::assertSame(PHP_VERSION, $builtIn['version']);
        self::assertSame('http://localhost:8042', $builtIn['endpoint']);

        $apache = (new RuntimeStacks($this->fakeProbe(), 'apache2handler', ['SERVER_SOFTWARE' => 'Apache/2.4']))->web();
        self::assertSame('Apache/2.4', $apache['product']);
        self::assertSame(['SAPI' => 'apache2handler'], $apache['details']);
    }

    /**
     * PHP et framework, base SQLite des logs
     */
    public function testPhpAndLogsStacks(): void
    {
        $runtime = new RuntimeStacks($this->fakeProbe(['sqliteVersion' => '3.54.1']), 'cli', []);

        $php = $runtime->php();
        self::assertSame(Stack::OK, $php['status']);
        self::assertSame(PHP_VERSION, $php['version']);
        self::assertArrayHasKey('Twig', $php['details']);

        $logs = $runtime->logs();
        self::assertSame(Stack::OK, $logs['status']);
        self::assertSame('3.54.1', $logs['version']);
        self::assertSame('/_debug/profiler', $logs['tools'][0]['url']);
    }

    /**
     * Base de données désactivée (DB_HOST_STATUS) ou injoignable
     */
    public function testDatabaseOffOrDown(): void
    {
        $this->setEnv(['DB_HOST_STATUS' => 'false', 'DB_TYPE' => 'mysql']);
        $off = (new ServiceStacks($this->fakeProbe()))->database();
        self::assertSame(Stack::OFF, $off['status']);

        $this->setEnv(['DB_HOST_STATUS' => 'true', 'DB_TYPE' => 'pgsql', 'DB_HOST' => 'db']);
        $down = (new ServiceStacks($this->fakeProbe()))->database();
        self::assertSame(Stack::DOWN, $down['status']);
        self::assertSame('db:5432', $down['endpoint']);
        self::assertSame('Connexion fermée', $down['details']['Erreur']);
        // PostgreSQL : DbGate uniquement (phpMyAdmin ne gère que MySQL / MariaDB)
        self::assertSame(['DbGate'], array_column($down['tools'], 'name'));
    }

    /**
     * MariaDB est reconnue à sa version, même avec DB_TYPE=mysql ; SQLite est un fichier
     */
    public function testDatabaseConnected(): void
    {
        $this->setEnv(['DB_HOST_STATUS' => 'true', 'DB_TYPE' => 'mysql', 'DB_SOCKET' => '3307']);
        $probe = $this->fakeProbe([
            'databaseVersion' => ['server' => '5.5.5-11.4.2-MariaDB-ubu2404', 'client' => 'mysqlnd 8.4.26', 'driver' => 'mysql'],
        ]);

        $database = (new ServiceStacks($probe))->database();
        self::assertSame(Stack::OK, $database['status']);
        self::assertSame('MariaDB', $database['product']);
        self::assertSame('11.4.2', $database['version']);
        self::assertSame('localhost:3307', $database['endpoint']);
        self::assertSame('pdo_mysql 8.4.26', $database['details']['Client PDO']);

        $this->setEnv(['DB_TYPE' => 'sqlite', 'DB_NAME' => 'var/app.sqlite']);
        $sqlite = (new ServiceStacks($probe))->database();
        self::assertSame('var/app.sqlite', $sqlite['endpoint']);
        self::assertSame('fichier', $sqlite['protocol']);
    }

    /**
     * Le slave configuré (DB_SLAVE_*) est affiché avec son état : connecté, ou injoignable sans
     * rendre la base indisponible ; sans DB_SLAVE_HOST ou avec SQLite, rien n'est affiché
     */
    public function testDatabaseSlave(): void
    {
        $master = ['server' => '11.4.2-MariaDB', 'client' => 'mysqlnd 8.4.26', 'driver' => 'mysql'];
        $this->setEnv(['DB_HOST_STATUS' => 'true', 'DB_TYPE' => 'mariadb', 'DB_USER' => 'app']);

        $none = (new ServiceStacks($this->fakeProbe(['databaseVersion' => $master])))->database();
        self::assertArrayNotHasKey('Slave', $none['details']);

        $this->setEnv(['DB_SLAVE_HOST' => 'db-slave', 'DB_SLAVE_USER' => 'reader']);
        $probe = $this->fakeProbe(['databaseVersion' => $master, 'databaseSlaveVersion' => $master]);
        $up = (new ServiceStacks($probe))->database();
        self::assertSame(Stack::OK, $up['status']);
        self::assertSame('db-slave:3306', $up['details']['Slave']);
        self::assertSame('reader', $up['details']['Utilisateur du slave']);
        self::assertSame('connecté (lectures sur le slave)', $up['details']['État du slave']);
        self::assertArrayNotHasKey('Erreur du slave', $up['details']);

        $down = (new ServiceStacks($this->fakeProbe(['databaseVersion' => $master])))->database();
        self::assertSame(Stack::OK, $down['status']);
        self::assertSame('injoignable (lectures sur le master)', $down['details']['État du slave']);
        self::assertSame('Connexion fermée', $down['details']['Erreur du slave']);

        $this->setEnv(['DB_TYPE' => 'sqlite']);
        $sqlite = (new ServiceStacks($probe))->database();
        self::assertArrayNotHasKey('Slave', $sqlite['details']);
    }

    /**
     * Cache désactivé, sur fichiers, sur Redis joignable ou injoignable
     */
    public function testCacheDrivers(): void
    {
        $this->setEnv(['CACHE_DRIVER' => 'none']);
        self::assertSame(Stack::OFF, (new ServiceStacks($this->fakeProbe()))->cache()['status']);

        $this->setEnv(['CACHE_DRIVER' => 'file']);
        $file = (new ServiceStacks($this->fakeProbe()))->cache();
        self::assertSame(Stack::OK, $file['status']);
        self::assertSame('edu:', $file['details']['Préfixe des clés']);

        $this->setEnv(['CACHE_DRIVER' => 'redis', 'REDIS_HOST' => 'redis', 'CACHE_PREFIX' => 'app:']);
        $redis = (new ServiceStacks($this->fakeProbe(['redisVersion' => '8.2.1'])))->cache();
        self::assertSame(Stack::OK, $redis['status']);
        self::assertSame('8.2.1', $redis['version']);
        self::assertSame('redis:6379', $redis['endpoint']);
        self::assertSame('app:', $redis['details']['Préfixe des clés']);

        $down = (new ServiceStacks($this->fakeProbe()))->cache();
        self::assertSame(Stack::DOWN, $down['status']);
        self::assertSame('Connection refused', $down['details']['Erreur']);
    }

    /**
     * MongoDB non configuré, prérequis manquant, joignable ou injoignable
     */
    public function testMongo(): void
    {
        self::assertSame(Stack::OFF, (new ServiceStacks($this->fakeProbe()))->mongo()['status']);

        $this->setEnv(['MONGODB_URI' => 'mongodb://user:secret@mongo:27017', 'MONGODB_DB' => 'app']);
        $missing = (new ServiceStacks($this->fakeProbe(['mongoRequirementError' => 'extension absente'])))->mongo();
        self::assertSame(Stack::DOWN, $missing['status']);
        self::assertSame('extension absente', $missing['details']['Erreur']);
        self::assertSame('mongo:27017', $missing['endpoint']);
        self::assertStringNotContainsString('secret', $missing['details']['MONGODB_URI']);

        $connected = (new ServiceStacks($this->fakeProbe(['mongoVersion' => '8.0.4'])))->mongo();
        self::assertSame(Stack::OK, $connected['status']);
        self::assertSame('8.0.4', $connected['version']);

        $down = (new ServiceStacks($this->fakeProbe()))->mongo();
        self::assertSame(Stack::DOWN, $down['status']);
    }

    /**
     * Mail non configuré, injoignable, serveur SMTP quelconque ou Mailpit (version et interface web)
     */
    public function testMail(): void
    {
        self::assertSame(Stack::OFF, (new ServiceStacks($this->fakeProbe()))->mail()['status']);

        $this->setEnv(['MAILER_DSN' => 'smtp://user:secret@smtp.example:587']);
        $down = (new ServiceStacks($this->fakeProbe()))->mail();
        self::assertSame(Stack::DOWN, $down['status']);
        self::assertSame('smtp.example:587', $down['endpoint']);
        self::assertStringNotContainsString('secret', $down['details']['MAILER_DSN']);

        $smtp = (new ServiceStacks($this->fakeProbe(['smtpBanner' => '220 smtp.example ESMTP'])))->mail();
        self::assertSame(Stack::OK, $smtp['status']);
        self::assertSame('SMTP', $smtp['product']);

        // Hors Docker, l'API de Mailpit est lue sur le port publié (MAILER_UI_PORT)
        $this->setEnv(['MAILER_DSN' => 'smtp://localhost:1025', 'MAILER_UI_PORT' => '9025']);
        $probe = $this->fakeProbe(['smtpBanner' => '220 mailer Mailpit ESMTP Service ready', 'mailpitVersion' => '1.31.4']);
        $mailpit = (new ServiceStacks($probe))->mail();
        self::assertSame('Mailpit', $mailpit['product']);
        self::assertSame('1.31.4@localhost:9025', $mailpit['version']);
        self::assertSame('http://localhost:9025', $mailpit['tools'][0]['url']);

        // Dans Docker, Mailpit est joignable par le nom du service, sur le port du conteneur
        $this->setEnv(['MAILER_DSN' => 'smtp://mailer:1025']);
        self::assertSame('1.31.4@mailer:8025', (new ServiceStacks($probe))->mail()['version']);
    }

    /**
     * Numéro de version seul
     */
    public function testShortVersion(): void
    {
        self::assertSame('11.4.2', Stack::shortVersion('5.5.5-11.4.2-MariaDB-ubu2404'));
        self::assertSame('8.4.26', Stack::shortVersion('mysqlnd 8.4.26'));
        self::assertSame('inconnue', Stack::shortVersion('inconnue'));
    }
}
