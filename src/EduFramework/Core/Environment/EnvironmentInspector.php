<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Environment;

use Composer\InstalledVersions;
use Dotenv\Dotenv;
use PDO;
use Studoo\EduFramework\Core\Cache\CacheService;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Studoo\EduFramework\Core\Service\DatabaseService;
use Twig\Environment;

/**
 * Class EnvironmentInspector
 * Décrit l'environnement d'exécution de l'application pour la page /_debug/env :
 *     - les stacks techniques (serveur web, PHP, base de données, cache, MongoDB, mail, logs)
 *       avec leur version, leur adresse et leur état (joignable ou non) ;
 *     - les extensions PHP et les paquets Composer installés ;
 *     - les variables d'environnement, regroupées comme dans le .env, avec leur source
 *       (environnement du processus / Docker, .env.local, .env) et les valeurs remplacées.
 * Les secrets (mots de passe, clés, jetons, mot de passe d'une URL) ne sont jamais affichés.
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class EnvironmentInspector
{
    /** Le service répond */
    public const STATUS_OK = 'ok';

    /** Le service est configuré mais ne répond pas (ou un prérequis manque) */
    public const STATUS_DOWN = 'down';

    /** Le service n'est pas utilisé par l'application */
    public const STATUS_OFF = 'off';

    /** Valeur affichée à la place d'un secret */
    public const MASK = '••••••••';

    /**
     * Variables lues dans l'environnement du processus (Docker, serveur web) même si elles
     * ne figurent dans aucun fichier .env : elles sont passées par compose.yaml ou par l'hébergeur
     */
    private const PROCESS_KEYS = [
        'APP_NAME', 'APP_ENV', 'DATABASE_URL', 'REDIS_URL', 'MONGODB_URI', 'MAILER_DSN',
        'SERVER_NAME', 'CADDY_GLOBAL_OPTIONS', 'FRANKENPHP_CONFIG', 'TZ',
    ];

    /** Paquets Composer affichés (s'ils sont installés) */
    private const PACKAGES = [
        'studoo/edu-framework', 'studoo/edu-route', 'twig/twig', 'vlucas/phpdotenv', 'symfony/console',
        'symfony/yaml', 'symfony/process', 'predis/predis', 'mongodb/mongodb', 'zircote/swagger-php',
        'phpunit/phpunit',
    ];

    /** Délai maximal de connexion aux services sondés (mail), en secondes */
    private const PROBE_TIMEOUT = 1.0;

    /**
     * @param string $basePath Dossier contenant les fichiers .env, .env.local et .env.example
     */
    public function __construct(private readonly string $basePath)
    {
    }

    /**
     * Contexte d'exécution : conteneur Docker ou machine locale, nom d'hôte, système
     *
     * @return array<string, string>
     */
    public function runtime(): array
    {
        return [
            'context' => $this->isDocker() ? 'Docker' : 'Machine locale',
            'hostname' => (string) gethostname(),
            'os' => PHP_OS_FAMILY . ' ' . php_uname('r'),
            'sapi' => PHP_SAPI,
        ];
    }

    /**
     * Stacks techniques de l'application, dans l'ordre du schéma :
     * serveur web et PHP (le coeur), puis les services utilisés par l'application
     *
     * @return array<string, array<string, mixed>> Stacks indexées par leur clé (web, php, database, ...)
     */
    public function stacks(): array
    {
        return [
            'web' => $this->webStack(),
            'php' => $this->phpStack(),
            'database' => $this->databaseStack(),
            'cache' => $this->cacheStack(),
            'mongo' => $this->mongoStack(),
            'mail' => $this->mailStack(),
            'logs' => $this->logsStack(),
        ];
    }

    /**
     * Extensions PHP chargées et leur version, triées par nom
     *
     * @return array<string, string> Nom de l'extension => version
     */
    public function extensions(): array
    {
        $extensions = [];
        foreach (get_loaded_extensions() as $name) {
            $version = phpversion($name);
            $extensions[$name] = ($version === false || $version === '') ? '—' : $version;
        }
        uksort($extensions, 'strcasecmp');

        return $extensions;
    }

    /**
     * Paquets Composer principaux installés et leur version
     *
     * @return array<string, string> Nom du paquet => version
     */
    public function packages(): array
    {
        $packages = [];
        foreach (self::PACKAGES as $name) {
            if (InstalledVersions::isInstalled($name) === true) {
                $packages[$name] = (string) InstalledVersions::getPrettyVersion($name);
            }
        }

        return $packages;
    }

    /**
     * Variables d'environnement du projet, regroupées comme dans le .env (blocs "## << Config ...").
     * Pour chaque variable : valeur effective (lue par l'application), source de cette valeur,
     * valeurs des autres sources qu'elle remplace, et description (commentaire du .env.example).
     * La liste réunit les variables du .env.example, du .env, du .env.local et les variables
     * connues passées par l'environnement du processus (Docker)
     *
     * @return array<int, array{name: string, variables: array<int, array<string, mixed>>}>
     */
    public function variables(): array
    {
        $example = self::parseEnvFile($this->readFile('.env.example'));
        $env = self::parseEnvFile($this->readFile('.env'));
        $local = self::parseEnvFile($this->readFile('.env.local'));

        // Description et groupe : .env.example (documentation du framework), puis .env et .env.local
        $meta = $example['meta'] + $env['meta'] + $local['meta'];
        $order = array_keys($example['meta'] + $env['meta'] + $local['meta']);
        foreach (self::PROCESS_KEYS as $key) {
            if (in_array($key, $order, true) === false && getenv($key) !== false) {
                $order[] = $key;
            }
        }

        $groups = [];
        foreach ($order as $key) {
            $group = $meta[$key]['group'] ?? '';
            $group = $group === '' ? 'Autres' : $group;
            $groups[$group][] = $this->describeVariable(
                $key,
                $example['meta'][$key]['description'] ?? ($meta[$key]['description'] ?? ''),
                $env['values'][$key] ?? null,
                $local['values'][$key] ?? null
            );
        }

        $result = [];
        foreach ($groups as $name => $variables) {
            $result[] = ['name' => (string) $name, 'variables' => $variables];
        }

        return $result;
    }

    /**
     * Lit un fichier .env : valeurs des variables (même analyse que phpdotenv) et, pour chaque
     * variable, son groupe (bloc "## << Config Database" => "Database") et sa description
     * (lignes "## ..." qui la précèdent). Une variable commentée ("# REDIS_URL=...") est
     * documentée sans valeur : c'est une variable optionnelle
     *
     * @param string $content Contenu du fichier
     * @return array{values: array<string, string>, meta: array<string, array{group: string, description: string}>}
     */
    public static function parseEnvFile(string $content): array
    {
        try {
            $values = array_map('strval', array_filter(Dotenv::parse($content), 'is_string'));
        } catch (\Throwable) {
            // Fichier mal formé : l'application ne le lit pas non plus, seules les métadonnées sont gardées
            $values = [];
        }

        $meta = [];
        $group = '';
        $description = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^##\s*<<\s*(?:Config\s+)?(.+)$/i', $line, $match) === 1) {
                $group = trim($match[1]);
                $description = [];
            } elseif (preg_match('/^##\s*>>/', $line) === 1) {
                $group = '';
                $description = [];
            } elseif (preg_match('/^#?\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=/', $line, $match) === 1
                && str_starts_with($line, '##') === false) {
                $meta[$match[1]] ??= ['group' => $group, 'description' => implode("\n", $description)];
                $description = [];
            } elseif (str_starts_with($line, '##')) {
                $description[] = trim(substr($line, 2));
            } elseif ($line === '') {
                $description = [];
            }
        }

        return ['values' => $values, 'meta' => $meta];
    }

    /**
     * Indique si une variable contient un secret d'après son nom
     * (Exemple : DB_PASSWORD, REDIS_PASSWORD, APP_SECRET, API_KEY, GITHUB_TOKEN)
     *
     * @param string $key Nom de la variable
     * @return bool
     */
    public static function isSecret(string $key): bool
    {
        return preg_match('/(^|_)(PASS|PASSWORD|PASSWD|PWD|SECRET|TOKEN|PRIVATE|CREDENTIALS?|KEY|APIKEY)(_|$)/i', $key) === 1;
    }

    /**
     * Masque une valeur pour l'affichage : un secret est remplacé par MASK (une valeur vide reste vide)
     * et le mot de passe d'une URL est masqué (Exemple : mysql://root:studoo@db/app => mysql://root:••••••••@db/app)
     *
     * @param string $key Nom de la variable
     * @param string $value Valeur à afficher
     * @return string
     */
    public static function maskValue(string $key, string $value): string
    {
        if ($value === '') {
            return '';
        }
        if (self::isSecret($key) === true) {
            return self::MASK;
        }

        return (string) preg_replace('#(://[^:/@\s]*):[^@/\s]*@#', '$1:' . self::MASK . '@', $value);
    }

    /**
     * Décrit une variable : valeur effective, source et valeurs remplacées
     *
     * @param string $key Nom de la variable
     * @param string $description Description (commentaire du .env.example)
     * @param string|null $envValue Valeur dans le .env (null si absente)
     * @param string|null $localValue Valeur dans le .env.local (null si absente)
     * @return array<string, mixed>
     */
    private function describeVariable(string $key, string $description, ?string $envValue, ?string $localValue): array
    {
        $processValue = getenv($key);
        $processValue = $processValue === false ? null : $processValue;
        $defined = ConfigCore::existEnv($key);
        $value = $defined ? (string) ConfigCore::getEnv($key) : null;

        // Ordre de priorité de ConfigCore::loadEnv() : processus > .env.local > .env
        $layers = [
            'process' => $processValue,
            'env.local' => $localValue,
            'env' => $envValue,
        ];
        $source = 'missing';
        foreach ($layers as $layer => $layerValue) {
            if ($layerValue !== null) {
                $source = $layer;
                break;
            }
        }
        if ($source === 'missing' && $defined) {
            // Variable déduite par ConfigCore de DATABASE_URL (DB_*) ou de REDIS_URL (REDIS_*)
            $source = 'derived';
        }

        // Valeurs des sources de priorité plus faible, remplacées par la valeur effective
        $overridden = [];
        $skip = true;
        foreach ($layers as $layer => $layerValue) {
            if ($layer === $source) {
                $skip = false;
                continue;
            }
            if ($skip === false && $layerValue !== null) {
                $overridden[$this->sourceLabel($layer, $key)] = self::maskValue($key, $layerValue);
            }
        }

        return [
            'key' => $key,
            'value' => $value === null ? null : self::maskValue($key, $value),
            'secret' => self::isSecret($key),
            'source' => $source,
            'sourceLabel' => $this->sourceLabel($source, $key),
            'overridden' => $overridden,
            'description' => $description,
        ];
    }

    /**
     * Libellé d'une source de variable
     *
     * @param string $source process | env.local | env | derived | missing
     * @param string $key Nom de la variable (pour la source "derived")
     * @return string
     */
    private function sourceLabel(string $source, string $key): string
    {
        return match ($source) {
            'process' => $this->isDocker() ? 'Docker (compose.yaml)' : 'Environnement du processus',
            'env.local' => '.env.local',
            'env' => '.env',
            'derived' => 'Déduite de ' . (str_starts_with($key, 'REDIS_') ? 'REDIS_URL' : 'DATABASE_URL'),
            default => 'Non définie',
        };
    }

    /**
     * Serveur web : FrankenPHP (Caddy) dans Docker, serveur PHP intégré avec php bin/edu start
     *
     * @return array<string, mixed>
     */
    private function webStack(): array
    {
        $https = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $stack = $this->stack('web', 'Serveur web', 'Reçoit les requêtes HTTP du navigateur et exécute PHP');
        $stack['endpoint'] = ($https ? 'https://' : 'http://') . $host;
        $stack['protocol'] = $https ? 'HTTPS' : 'HTTP';
        $stack['status'] = self::STATUS_OK;
        $stack['statusText'] = 'en service';
        $stack['variables'] = ['SERVER_NAME', 'HTTP_PORT', 'HTTPS_PORT', 'CADDY_GLOBAL_OPTIONS'];

        if (PHP_SAPI === 'frankenphp') {
            $versions = $this->frankenphpVersions();
            $stack['product'] = 'FrankenPHP';
            $stack['version'] = $versions['frankenphp'] ?? '';
            $stack['details'] = [
                'Serveur HTTP' => 'Caddy ' . ($versions['caddy'] ?? ''),
                'Mode' => isset($_SERVER['FRANKENPHP_WORKER']) ? 'worker (application gardée en mémoire)' : 'classique',
                'SERVER_NAME' => (string) (getenv('SERVER_NAME') ?: ':80'),
                'Racine du site' => (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''),
            ];
        } elseif (PHP_SAPI === 'cli-server') {
            $stack['product'] = 'Serveur PHP intégré';
            $stack['version'] = PHP_VERSION;
            $stack['details'] = [
                'Lancement' => 'php bin/edu start (php -S)',
                'Racine du site' => (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''),
            ];
        } else {
            $stack['product'] = (string) ($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI);
            $stack['details'] = ['SAPI' => PHP_SAPI];
        }

        return $stack;
    }

    /**
     * PHP et le framework : versions de PHP, d'Edu Framework et de Twig, réglages utiles
     *
     * @return array<string, mixed>
     */
    private function phpStack(): array
    {
        $required = (string) ConfigCore::getConfig('php_version');
        $stack = $this->stack('php', 'Application PHP', 'Le code de l\'application et le framework');
        $stack['product'] = 'PHP';
        $stack['version'] = PHP_VERSION;
        $stack['status'] = version_compare(PHP_VERSION, $required, '>=') ? self::STATUS_OK : self::STATUS_DOWN;
        $stack['statusText'] = $stack['status'] === self::STATUS_OK ? 'OK' : 'PHP ' . $required . ' minimum';
        $stack['endpoint'] = PHP_SAPI;
        $stack['variables'] = ['APP_ENV', 'APP_NAME', 'EDU_PROFILER'];
        $opcache = function_exists('opcache_get_status') && (bool) ini_get('opcache.enable');
        $stack['details'] = [
            'Edu Framework' => (string) ConfigCore::getConfig('version'),
            'Twig' => Environment::VERSION,
            'PHP requis' => '>= ' . $required,
            'SAPI' => PHP_SAPI,
            'memory_limit' => (string) ini_get('memory_limit'),
            'OPcache' => $opcache ? 'activé' : 'désactivé',
            'Xdebug' => phpversion('xdebug') ?: 'absent',
            'Excimer (profiler)' => phpversion('excimer') ?: 'absent',
            'Drivers PDO' => implode(', ', PDO::getAvailableDrivers()),
            'Fuseau horaire' => date_default_timezone_get(),
        ];

        return $stack;
    }

    /**
     * Base de données SQL (DatabaseService) : version du serveur lue sur la connexion PDO
     *
     * @return array<string, mixed>
     */
    private function databaseStack(): array
    {
        $type = (string) ConfigCore::getEnv('DB_TYPE');
        $stack = $this->stack('database', 'Base de données', 'Données de l\'application (DatabaseService, PDO)');
        $stack['variables'] = ['DB_HOST_STATUS', 'DB_TYPE', 'DB_HOST', 'DB_SOCKET', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'DATABASE_URL'];
        $stack['product'] = match ($type) {
            'mariadb' => 'MariaDB',
            'pgsql' => 'PostgreSQL',
            'sqlite' => 'SQLite',
            default => 'MySQL',
        };

        if (ConfigCore::getEnv('DB_HOST_STATUS') !== 'true') {
            $stack['statusText'] = 'désactivée (DB_HOST_STATUS)';
            return $stack;
        }

        if ($type === 'sqlite') {
            $stack['endpoint'] = (string) ConfigCore::getEnv('DB_NAME');
            $stack['protocol'] = 'fichier';
        } else {
            $port = (string) ConfigCore::getEnv('DB_SOCKET');
            $port = $port === '' ? ($type === 'pgsql' ? '5432' : '3306') : $port;
            $host = (string) ConfigCore::getEnv('DB_HOST');
            $stack['endpoint'] = ($host === '' ? 'localhost' : $host) . ':' . $port;
            $stack['protocol'] = 'TCP ' . $port;
        }
        $stack['details'] = [
            'DB_TYPE' => $type,
            'Base' => (string) ConfigCore::getEnv('DB_NAME'),
            'Utilisateur' => (string) ConfigCore::getEnv('DB_USER'),
        ];

        try {
            $pdo = DatabaseService::getConnect();
            $serverVersion = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            // MariaDB répond au protocole MySQL : on l'identifie à sa version (Exemple : 11.4.2-MariaDB-ubu2404)
            if (stripos($serverVersion, 'mariadb') !== false) {
                $stack['product'] = 'MariaDB';
            }
            $stack['version'] = self::shortVersion($serverVersion);
            $stack['status'] = self::STATUS_OK;
            $stack['statusText'] = 'connectée';
            $stack['details']['Version complète'] = $serverVersion;
            $stack['details']['Client PDO'] = 'pdo_' . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)
                . ' ' . self::shortVersion((string) $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION));
        } catch (\Throwable $exception) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = 'non connectée';
            $stack['details']['Erreur'] = $exception->getMessage();
        }

        if ($type !== 'sqlite') {
            $stack['tools'][] = $this->tool('DbGate', 'DBGATE_PORT', '8082');
            if ($type !== 'pgsql') {
                $stack['tools'][] = $this->tool('phpMyAdmin', 'PMA_PORT', '8081');
            }
        }

        return $stack;
    }

    /**
     * Cache applicatif (CacheService) : driver et, pour Redis, version du serveur
     *
     * @return array<string, mixed>
     */
    private function cacheStack(): array
    {
        $driver = (string) ConfigCore::getEnv('CACHE_DRIVER');
        $driver = $driver === '' ? 'file' : $driver;
        $stack = $this->stack('cache', 'Cache', 'Valeurs gardées entre deux requêtes (CacheService)');
        $stack['variables'] = ['CACHE_DRIVER', 'CACHE_PREFIX', 'CACHE_TTL', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD', 'REDIS_DB', 'REDIS_URL'];
        $stack['details'] = [
            'CACHE_DRIVER' => $driver,
            // Mêmes valeurs par défaut que CacheFactory
            'Préfixe des clés' => ConfigCore::existEnv('CACHE_PREFIX') ? (string) ConfigCore::getEnv('CACHE_PREFIX') : 'edu:',
            'Durée de vie (s)' => $this->env('CACHE_TTL', '3600'),
        ];

        if ($driver === 'none') {
            $stack['product'] = 'Aucun';
            $stack['statusText'] = 'désactivé (CACHE_DRIVER=none)';
            return $stack;
        }

        if ($driver !== 'redis') {
            $stack['product'] = 'Fichiers';
            $stack['status'] = self::STATUS_OK;
            $stack['statusText'] = 'actif';
            $stack['endpoint'] = 'var/cache/data/';
            $stack['protocol'] = 'disque';
            return $stack;
        }

        $host = (string) ConfigCore::getEnv('REDIS_HOST');
        $port = (string) ConfigCore::getEnv('REDIS_PORT');
        $port = $port === '' ? '6379' : $port;
        $stack['product'] = 'Redis';
        $stack['endpoint'] = ($host === '' ? '127.0.0.1' : $host) . ':' . $port;
        $stack['protocol'] = 'TCP ' . $port;
        $stack['details']['Base Redis'] = (string) ConfigCore::getEnv('REDIS_DB');
        $stack['details']['Client'] = 'Predis ' . (InstalledVersions::getPrettyVersion('predis/predis') ?? '');
        $stack['tools'][] = $this->tool('Redis Insight', 'REDIS_UI_PORT', '5540');

        try {
            $info = CacheService::getRedis()->info('server');
            $stack['version'] = (string) ($info['Server']['redis_version'] ?? $info['redis_version'] ?? '');
            $stack['status'] = self::STATUS_OK;
            $stack['statusText'] = 'connecté';
        } catch (\Throwable $exception) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = 'injoignable';
            $stack['details']['Erreur'] = $exception->getMessage();
        }

        return $stack;
    }

    /**
     * Base de documents MongoDB (MongoService) : version du serveur (commande buildInfo)
     *
     * @return array<string, mixed>
     */
    private function mongoStack(): array
    {
        $stack = $this->stack('mongo', 'MongoDB', 'Base de documents (MongoService)');
        $stack['product'] = 'MongoDB';
        $stack['variables'] = ['MONGODB_URI', 'MONGODB_DB', 'MONGODB_PORT'];

        if (MongoService::isConfigured() === false) {
            $stack['statusText'] = 'non configurée (MONGODB_URI)';
            return $stack;
        }

        $uri = MongoService::getMaskedUri();
        $stack['endpoint'] = (string) preg_replace('#^mongodb(\+srv)?://(\*\*\*@)?#', '', $uri);
        $stack['protocol'] = 'TCP ' . (parse_url(MongoService::getUri(), PHP_URL_PORT) ?: '27017');
        $stack['details'] = [
            'Base' => MongoService::getDatabaseName(),
            'MONGODB_URI' => $uri,
            'Extension mongodb' => phpversion('mongodb') ?: 'absente',
            'Bibliothèque' => InstalledVersions::isInstalled('mongodb/mongodb')
                ? 'mongodb/mongodb ' . InstalledVersions::getPrettyVersion('mongodb/mongodb')
                : 'absente',
        ];
        $stack['tools'][] = $this->tool('Mongo Express', 'MONGO_UI_PORT', '8083');

        $error = MongoService::requirementError();
        if ($error !== null) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = extension_loaded('mongodb') ? 'bibliothèque absente' : 'extension absente';
            $stack['details']['Erreur'] = $error;
            return $stack;
        }

        try {
            // La bibliothèque mongodb/mongodb est optionnelle (suggest) : l'analyse statique ne connaît pas ses classes
            // skipcq: PHP-E1002
            $buildInfo = (array) MongoService::getDatabase('admin')->command(['buildInfo' => 1])->toArray()[0];
            $stack['version'] = (string) ($buildInfo['version'] ?? '');
            $stack['status'] = self::STATUS_OK;
            $stack['statusText'] = 'connectée';
        } catch (\Throwable $exception) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = 'injoignable';
            $stack['details']['Erreur'] = $exception->getMessage();
        }

        return $stack;
    }

    /**
     * Serveur d'envoi des mails (MAILER_DSN) : la connexion SMTP est testée en lisant
     * la bannière du serveur ; pour Mailpit, la version est lue sur son API
     *
     * @return array<string, mixed>
     */
    private function mailStack(): array
    {
        $dsn = (string) ConfigCore::getEnv('MAILER_DSN');
        $stack = $this->stack('mail', 'Mail', 'Envoi des e-mails (SMTP)');
        $stack['product'] = 'SMTP';
        $stack['variables'] = ['MAILER_DSN', 'MAILER_SMTP_PORT', 'MAILER_UI_PORT'];

        $url = parse_url($dsn);
        if ($dsn === '' || $url === false || isset($url['host']) === false) {
            $stack['statusText'] = 'non configuré (MAILER_DSN)';
            return $stack;
        }

        $host = $url['host'];
        $port = (int) ($url['port'] ?? 25);
        $stack['endpoint'] = $host . ':' . $port;
        $stack['protocol'] = 'SMTP ' . $port;
        $stack['details'] = ['MAILER_DSN' => self::maskValue('MAILER_DSN', $dsn)];

        $banner = $this->smtpBanner($host, $port);
        if ($banner === null) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = 'injoignable';
            return $stack;
        }

        $stack['status'] = self::STATUS_OK;
        $stack['statusText'] = 'joignable';
        $stack['details']['Bannière SMTP'] = $banner;
        if (stripos($banner, 'mailpit') !== false) {
            $stack['product'] = 'Mailpit';
            $stack['tools'][] = $this->tool('Mailpit', 'MAILER_UI_PORT', '8025');
            // Dans Docker, Mailpit est joignable par le nom du service (port 8025 du conteneur) ;
            // hors Docker, par le port publié sur la machine (MAILER_UI_PORT)
            $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            $uiPort = $local ? $this->env('MAILER_UI_PORT', '8025') : '8025';
            $stack['version'] = $this->mailpitVersion($host, $uiPort);
        }

        return $stack;
    }

    /**
     * Base SQLite des logs du profiler (var/logs/core_logs.sqlite)
     *
     * @return array<string, mixed>
     */
    private function logsStack(): array
    {
        $stack = $this->stack('logs', 'Logs', 'Journal des requêtes du profiler');
        $stack['product'] = 'SQLite';
        $stack['protocol'] = 'fichier';
        $stack['endpoint'] = 'var/logs/core_logs.sqlite';

        if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
            $stack['status'] = self::STATUS_DOWN;
            $stack['statusText'] = 'pdo_sqlite absente';
            return $stack;
        }

        try {
            $version = (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()');
            $stack['version'] = $version === false ? '' : (string) $version->fetchColumn();
        } catch (\Throwable) {
            $stack['version'] = '';
        }
        $file = ConfigCore::getConfig('sqlite_logs_path') . 'core_logs.sqlite';
        $stack['status'] = self::STATUS_OK;
        $stack['statusText'] = 'actif';
        $stack['details'] = [
            'Fichier' => $stack['endpoint'],
            'Taille' => is_file($file) ? number_format(filesize($file) / 1048576, 2, ',', ' ') . ' Mo' : '—',
        ];
        $stack['tools'][] = ['name' => 'Profiler', 'url' => '/_debug/profiler'];

        return $stack;
    }

    /**
     * Structure commune d'une stack
     *
     * @param string $key Clé de la stack
     * @param string $name Nom affiché
     * @param string $role Rôle de la stack dans l'application
     * @return array<string, mixed>
     */
    private function stack(string $key, string $name, string $role): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'role' => $role,
            'product' => '',
            'version' => '',
            'status' => self::STATUS_OFF,
            'statusText' => 'non utilisé',
            'endpoint' => '',
            'protocol' => '',
            'details' => [],
            'tools' => [],
            'variables' => [],
        ];
    }

    /**
     * Interface web d'administration publiée sur la machine (Docker)
     *
     * @param string $name Nom de l'outil
     * @param string $portKey Variable du port publié
     * @param string $default Port par défaut (compose.yaml)
     * @return array{name: string, url: string}
     */
    private function tool(string $name, string $portKey, string $default): array
    {
        return ['name' => $name, 'url' => 'http://localhost:' . $this->env($portKey, $default)];
    }

    /**
     * Valeur d'une variable d'environnement, ou valeur par défaut si elle est absente ou vide
     *
     * @param string $key Nom de la variable
     * @param string $default Valeur par défaut
     * @return string
     */
    private function env(string $key, string $default): string
    {
        $value = (string) ConfigCore::getEnv($key);
        return $value === '' ? $default : $value;
    }

    /**
     * Versions de FrankenPHP et de Caddy (commande "frankenphp version")
     * Exemple de sortie : FrankenPHP v1.13.0 PHP 8.4.26 Caddy v2.11.7 h1:...
     *
     * @return array<string, string>
     */
    private function frankenphpVersions(): array
    {
        $output = function_exists('shell_exec') ? (string) @shell_exec('frankenphp version 2>/dev/null') : '';
        $versions = [];
        if (preg_match('/FrankenPHP\s+v?([\w.\-]+)/i', $output, $match) === 1) {
            $versions['frankenphp'] = $match[1];
        }
        if (preg_match('/Caddy\s+v?([\w.\-]+)/i', $output, $match) === 1) {
            $versions['caddy'] = $match[1];
        }

        return $versions;
    }

    /**
     * Bannière d'accueil d'un serveur SMTP (Exemple : 220 mailer Mailpit ESMTP Service ready)
     *
     * @param string $host Hôte du serveur
     * @param int $port Port SMTP
     * @return string|null Bannière, null si le serveur ne répond pas
     */
    private function smtpBanner(string $host, int $port): ?string
    {
        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, self::PROBE_TIMEOUT);
        if ($socket === false) {
            return null;
        }
        stream_set_timeout($socket, (int) ceil(self::PROBE_TIMEOUT));
        $banner = fgets($socket, 512);
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return ($banner === false || str_starts_with($banner, '220') === false) ? null : trim($banner);
    }

    /**
     * Version de Mailpit lue sur son API (/api/v1/info)
     *
     * @param string $host Hôte de Mailpit
     * @param string $port Port de l'interface web
     * @return string Version, chaine vide si l'API ne répond pas
     */
    private function mailpitVersion(string $host, string $port): string
    {
        $context = stream_context_create(['http' => ['timeout' => self::PROBE_TIMEOUT, 'ignore_errors' => true]]);
        $json = @file_get_contents('http://' . $host . ':' . $port . '/api/v1/info', false, $context);
        $info = is_string($json) ? json_decode($json, true) : null;

        return is_array($info) ? ltrim((string) ($info['Version'] ?? ''), 'v') : '';
    }

    /**
     * Numéro de version seul (Exemple : 5.5.5-11.4.2-MariaDB-ubu2404 => 11.4.2, mysqlnd 8.4.26 => 8.4.26)
     *
     * @param string $version Version complète
     * @return string
     */
    public static function shortVersion(string $version): string
    {
        // Préfixe 5.5.5- ajouté par MariaDB pour la compatibilité avec les anciens clients MySQL
        $version = (string) preg_replace('/^5\.5\.5-/', '', $version);
        return preg_match('/\d+(\.\d+)+/', $version, $match) === 1 ? $match[0] : $version;
    }

    /**
     * Indique si l'application s'exécute dans un conteneur Docker
     *
     * @return bool
     */
    private function isDocker(): bool
    {
        return is_file('/.dockerenv');
    }

    /**
     * Contenu d'un fichier du dossier du projet, chaine vide s'il est absent
     *
     * @param string $name Nom du fichier (.env, .env.local, .env.example)
     * @return string
     */
    private function readFile(string $name): string
    {
        $path = rtrim($this->basePath, '/') . '/' . $name;
        return is_file($path) && is_readable($path) ? (string) file_get_contents($path) : '';
    }
}
