<?php

/**
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Environment;

use Composer\InstalledVersions;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Studoo\EduFramework\Core\Service\DatabaseReplicaEnv;

/**
 * Class ServiceStacks
 * Services auxquels l'application se connecte, pour la page Environnement (/_debug/env) :
 * base de données (DatabaseService), cache (CacheService), MongoDB (MongoService) et mail (SMTP).
 * Pour chacun : version lue sur le serveur, adresse, état et outil d'administration
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class ServiceStacks
{
    /** Nom affiché de chaque type de base de données (DB_TYPE) */
    private const DATABASE_PRODUCTS = [
        'mysql' => 'MySQL',
        'mariadb' => 'MariaDB',
        'pgsql' => 'PostgreSQL',
        'sqlite' => 'SQLite',
    ];

    /** Variables d'environnement qui configurent la base de données (master, puis slave) */
    private const DATABASE_VARIABLES = [
        'DB_HOST_STATUS',
        'DB_TYPE',
        'DB_HOST',
        'DB_SOCKET',
        'DB_USER',
        'DB_PASSWORD',
        'DB_NAME',
        'DATABASE_URL',
        'DB_SLAVE_HOST',
        'DB_SLAVE_SOCKET',
        'DB_SLAVE_USER',
        'DB_SLAVE_PASSWORD',
        'DB_SLAVE_NAME',
    ];

    /**
     * @param ServiceProbe $probe Sondes des services
     */
    public function __construct(private readonly ServiceProbe $probe)
    {
    }

    /**
     * Base de données SQL (DatabaseService) : version du serveur lue sur la connexion PDO
     *
     * @return array<string, mixed>
     */
    public function database(): array
    {
        $type = (string) ConfigCore::getEnv('DB_TYPE');
        $stack = Stack::create('database', 'Base de données', 'Données de l\'application (DatabaseService, PDO)');
        $stack['variables'] = self::DATABASE_VARIABLES;
        $stack['product'] = self::DATABASE_PRODUCTS[$type] ?? 'MySQL';

        if (ConfigCore::getEnv('DB_HOST_STATUS') !== 'true') {
            $stack['statusText'] = 'désactivée (DB_HOST_STATUS)';
            return $stack;
        }

        $stack = $this->databaseEndpoint($stack, $type);
        $stack['details'] = [
            'DB_TYPE' => $type,
            'Base' => (string) ConfigCore::getEnv('DB_NAME'),
            'Utilisateur' => (string) ConfigCore::getEnv('DB_USER'),
        ];

        try {
            $version = $this->probe->databaseVersion();
            // MariaDB répond au protocole MySQL : on l'identifie à sa version (Exemple : 11.4.2-MariaDB-ubu2404)
            if (stripos($version['server'], 'mariadb') !== false) {
                $stack['product'] = 'MariaDB';
            }

            $stack['version'] = Stack::shortVersion($version['server']);
            $stack['status'] = Stack::OK;
            $stack['statusText'] = 'connectée';
            $stack['details']['Version complète'] = $version['server'];
            $stack['details']['Client PDO'] = 'pdo_' . $version['driver'] . ' ' . Stack::shortVersion($version['client']);
        } catch (\Throwable $exception) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'non connectée';
            $stack['details']['Erreur'] = $exception->getMessage();
            return $stack;
        }

        return $this->databaseSlave($stack, $type);
    }

    /**
     * Serveur slave de la base de données (DB_SLAVE_HOST), s'il est configuré : adresse,
     * utilisateur et état. Un slave injoignable ne rend pas la base indisponible
     * (les lectures se font alors sur le master) : l'erreur est indiquée dans les détails
     *
     * @param array<string, mixed> $stack Stack de la base de données (master connecté)
     * @param string $type DB_TYPE
     * @return array<string, mixed>
     */
    private function databaseSlave(array $stack, string $type): array
    {
        if ($type === 'sqlite' || DatabaseReplicaEnv::isConfigured() === false) {
            return $stack;
        }

        $port = DatabaseReplicaEnv::get('SOCKET');
        if ($port === '' && $type === 'pgsql') {
            $port = '5432';
        }

        if ($port === '') {
            $port = '3306';
        }


        $stack['details']['Slave'] = DatabaseReplicaEnv::get('HOST') . ':' . $port;
        $stack['details']['Utilisateur du slave'] = DatabaseReplicaEnv::get('USER');

        try {
            $version = $this->probe->databaseSlaveVersion();
            $stack['details']['État du slave'] = 'connecté (lectures sur le slave)';
            $stack['details']['Version du slave'] = $version['server'];
        } catch (\Throwable $exception) {
            $stack['details']['État du slave'] = 'injoignable (lectures sur le master)';
            $stack['details']['Erreur du slave'] = $exception->getMessage();
        }

        return $stack;
    }

    /**
     * Cache applicatif (CacheService) : driver et, pour Redis, version du serveur
     *
     * @return array<string, mixed>
     */
    public function cache(): array
    {
        $driver = Stack::env('CACHE_DRIVER', 'file');
        // Mêmes valeurs par défaut que CacheFactory
        $prefix = 'edu:';
        if (ConfigCore::existEnv('CACHE_PREFIX') === true) {
            $prefix = (string) ConfigCore::getEnv('CACHE_PREFIX');
        }

        $stack = Stack::create('cache', 'Cache', 'Valeurs gardées entre deux requêtes (CacheService)');
        $stack['variables'] = ['CACHE_DRIVER', 'CACHE_PREFIX', 'CACHE_TTL', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD', 'REDIS_DB', 'REDIS_URL'];
        $stack['details'] = [
            'CACHE_DRIVER' => $driver,
            'Préfixe des clés' => $prefix,
            'Durée de vie (s)' => Stack::env('CACHE_TTL', '3600'),
        ];

        if ($driver === 'none') {
            $stack['product'] = 'Aucun';
            $stack['statusText'] = 'désactivé (CACHE_DRIVER=none)';
            return $stack;
        }

        if ($driver !== 'redis') {
            $stack['product'] = 'Fichiers';
            $stack['status'] = Stack::OK;
            $stack['statusText'] = 'actif';
            $stack['endpoint'] = 'var/cache/data/';
            $stack['protocol'] = 'disque';
            return $stack;
        }

        return $this->redis($stack);
    }

    /**
     * Base de documents MongoDB (MongoService) : version du serveur (commande buildInfo)
     *
     * @return array<string, mixed>
     */
    public function mongo(): array
    {
        $stack = Stack::create('mongo', 'MongoDB', 'Base de documents (MongoService)');
        $stack['product'] = 'MongoDB';
        $stack['variables'] = ['MONGODB_URI', 'MONGODB_DB', 'MONGODB_PORT'];

        if (MongoService::isConfigured() === false) {
            $stack['statusText'] = 'non configurée (MONGODB_URI)';
            return $stack;
        }

        $uri = MongoService::getMaskedUri();
        $stack['endpoint'] = (string) preg_replace('#^mongodb(\+srv)?://(\*\*\*@)?#', '', $uri);
        $stack['protocol'] = 'TCP ' . (parse_url(MongoService::getUri(), PHP_URL_PORT) ?? '27017');
        $stack['details'] = [
            'Base' => MongoService::getDatabaseName(),
            'MONGODB_URI' => $uri,
            'Extension mongodb' => self::version(phpversion('mongodb')),
            'Bibliothèque' => self::packageVersion('mongodb/mongodb'),
        ];
        $stack['tools'][] = Stack::tool('Mongo Express', 'MONGO_UI_PORT', '8083');

        $error = $this->probe->mongoRequirementError();
        if ($error !== null) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'prérequis manquant';
            $stack['details']['Erreur'] = $error;
            return $stack;
        }

        return $this->ping($stack, fn (): string => $this->probe->mongoVersion(), 'connectée');
    }

    /**
     * Serveur d'envoi des mails (MAILER_DSN) : la connexion SMTP est testée en lisant
     * la bannière du serveur ; pour Mailpit, la version est lue sur son API
     *
     * @return array<string, mixed>
     */
    public function mail(): array
    {
        $dsn = (string) ConfigCore::getEnv('MAILER_DSN');
        $stack = Stack::create('mail', 'Mail', 'Envoi des e-mails (SMTP)');
        $stack['product'] = 'SMTP';
        $stack['variables'] = ['MAILER_DSN', 'MAILER_SMTP_PORT', 'MAILER_UI_PORT'];

        $url = parse_url($dsn);
        if (is_array($url) === false || isset($url['host']) === false) {
            $stack['statusText'] = 'non configuré (MAILER_DSN)';
            return $stack;
        }

        $host = $url['host'];
        $port = (int) ($url['port'] ?? 25);
        $stack['endpoint'] = $host . ':' . $port;
        $stack['protocol'] = 'SMTP ' . $port;
        $stack['details'] = ['MAILER_DSN' => SecretMasker::mask('MAILER_DSN', $dsn)];

        $banner = $this->probe->smtpBanner($host, $port);
        if ($banner === null) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'injoignable';
            return $stack;
        }

        $stack['status'] = Stack::OK;
        $stack['statusText'] = 'joignable';
        $stack['details']['Bannière SMTP'] = $banner;
        if (stripos($banner, 'mailpit') !== false) {
            return $this->mailpit($stack, $host);
        }

        return $stack;
    }

    /**
     * Adresse de la base de données : fichier pour SQLite, hôte et port sinon
     * (port par défaut : 5432 pour PostgreSQL, 3306 pour MySQL / MariaDB)
     *
     * @param array<string, mixed> $stack Stack de la base de données
     * @param string $type DB_TYPE
     * @return array<string, mixed>
     */
    private function databaseEndpoint(array $stack, string $type): array
    {
        if ($type === 'sqlite') {
            $stack['endpoint'] = (string) ConfigCore::getEnv('DB_NAME');
            $stack['protocol'] = 'fichier';
            return $stack;
        }

        $defaultPort = '3306';
        if ($type === 'pgsql') {
            $defaultPort = '5432';
        }

        $port = Stack::env('DB_SOCKET', $defaultPort);
        $stack['endpoint'] = Stack::env('DB_HOST', 'localhost') . ':' . $port;
        $stack['protocol'] = 'TCP ' . $port;
        $stack['tools'][] = Stack::tool('DbGate', 'DBGATE_PORT', '8082');
        if ($type !== 'pgsql') {
            $stack['tools'][] = Stack::tool('phpMyAdmin', 'PMA_PORT', '8081');
        }

        return $stack;
    }

    /**
     * Cache Redis : serveur, client Predis et version du serveur
     *
     * @param array<string, mixed> $stack Stack du cache
     * @return array<string, mixed>
     */
    private function redis(array $stack): array
    {
        $port = Stack::env('REDIS_PORT', '6379');
        $stack['product'] = 'Redis';
        $stack['endpoint'] = Stack::env('REDIS_HOST', '127.0.0.1') . ':' . $port;
        $stack['protocol'] = 'TCP ' . $port;
        $stack['details']['Base Redis'] = Stack::env('REDIS_DB', '0');
        $stack['details']['Client'] = 'Predis ' . self::packageVersion('predis/predis');
        $stack['tools'][] = Stack::tool('Redis Insight', 'REDIS_UI_PORT', '5540');

        return $this->ping($stack, fn (): string => $this->probe->redisVersion(), 'connecté');
    }

    /**
     * Mailpit (serveur SMTP de développement) : version et lien vers son interface web.
     * Dans Docker, Mailpit est joignable par le nom du service (port 8025 du conteneur) ;
     * hors Docker, par le port publié sur la machine (MAILER_UI_PORT)
     *
     * @param array<string, mixed> $stack Stack du mail
     * @param string $host Hôte du serveur SMTP
     * @return array<string, mixed>
     */
    private function mailpit(array $stack, string $host): array
    {
        $uiPort = '8025';
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) === true) {
            $uiPort = Stack::env('MAILER_UI_PORT', '8025');
        }

        $stack['product'] = 'Mailpit';
        $stack['version'] = $this->probe->mailpitVersion($host, $uiPort);
        $stack['tools'][] = Stack::tool('Mailpit', 'MAILER_UI_PORT', '8025');

        return $stack;
    }

    /**
     * Interroge un serveur : la stack est "ok" avec sa version s'il répond, "down" avec l'erreur sinon
     *
     * @param array<string, mixed> $stack Stack du service
     * @param callable(): string $version Sonde qui retourne la version du serveur
     * @param string $connected Libellé de l'état connecté
     * @return array<string, mixed>
     */
    private function ping(array $stack, callable $version, string $connected): array
    {
        try {
            $stack['version'] = $version();
            $stack['status'] = Stack::OK;
            $stack['statusText'] = $connected;
        } catch (\Throwable $exception) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'injoignable';
            $stack['details']['Erreur'] = $exception->getMessage();
        }

        return $stack;
    }

    /**
     * Version installée d'un paquet Composer
     *
     * @param string $name Nom du paquet
     * @return string Version, "absente" si le paquet n'est pas installé
     */
    private static function packageVersion(string $name): string
    {
        if (InstalledVersions::isInstalled($name) === false) {
            return 'absente';
        }

        return (string) InstalledVersions::getPrettyVersion($name);
    }

    /**
     * Version d'une extension PHP
     *
     * @param string|false $version Résultat de phpversion()
     * @return string Version, "absente" si l'extension n'est pas chargée
     */
    private static function version(string|false $version): string
    {
        if ($version === false) {
            return 'absente';
        }

        return $version;
    }
}
