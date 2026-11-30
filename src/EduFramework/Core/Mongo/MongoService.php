<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Mongo;

use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Exception\ErrorMongoException;

/**
 * Class MongoService
 * Point d'accès à la base de documents MongoDB (https://www.mongodb.com), depuis un controller,
 * un repository ou une commande CLI. MongoDB s'utilise à côté de la base SQL (DatabaseService).
 *
 * Configuration (.env) :
 *     - MONGODB_URI : adresse du serveur (mongodb://127.0.0.1:27017 par défaut)
 *     - MONGODB_DB  : nom de la base (sinon celui de MONGODB_URI, sinon app_db)
 *
 * Prérequis : l'extension PHP mongodb (installée dans l'image Docker) et la bibliothèque
 * mongodb/mongodb (docker compose exec frankenphp composer require mongodb/mongodb).
 * Le serveur local (php bin/edu start) ne permet pas d'utiliser MongoDB sans l'extension.
 *
 * La connexion n'est ouverte qu'à la première requête : une page qui n'utilise pas MongoDB
 * ne contacte jamais le serveur.
 *
 * Exemple :
 * ```
 * use Studoo\EduFramework\Core\Mongo\MongoService;
 *
 * $villes = MongoService::getCollection('villes');
 * $villes->insertOne(['nom' => 'Paris', 'codePostal' => '75000']);
 * $paris = $villes->findOne(['nom' => 'Paris']);
 * ```
 * @package Studoo\EduFramework\Core\Mongo
 */
class MongoService
{
    /**
     * Adresse du serveur si MONGODB_URI n'est pas définie
     */
    public const DEFAULT_URI = 'mongodb://127.0.0.1:27017';

    /**
     * Nom de la base si ni MONGODB_DB ni MONGODB_URI ne l'indiquent
     */
    public const DEFAULT_DATABASE = 'app_db';

    /**
     * Délais d'attente du serveur en millisecondes (connexion : 10 secondes par défaut dans le pilote,
     * choix du serveur : 30 secondes) : une page ne doit pas rester bloquée si MongoDB est arrêté
     */
    private const TIMEOUTS_MS = [
        'connectTimeoutMS' => 2000,
        'serverSelectionTimeoutMS' => 2000,
    ];

    /**
     * Message affiché sans l'extension PHP mongodb (%s : version de PHP, %s : SAPI)
     */
    private const ERROR_EXTENSION = "MongoDB n'est pas disponible : l'extension PHP mongodb n'est pas installée (PHP %s, %s). Le serveur local (php bin/edu start) ne permet pas d'utiliser MongoDB : lancez l'application dans Docker (docker compose up -d). Dans Docker, vérifiez que mongodb figure dans install-php-extensions du Dockerfile, puis reconstruisez l'image (docker compose build).";

    /**
     * Message affiché sans la bibliothèque mongodb/mongodb
     */
    private const ERROR_LIBRARY = "La bibliothèque mongodb/mongodb n'est pas installée. Installez-la dans le conteneur : docker compose exec frankenphp composer require mongodb/mongodb";

    /**
     * Client MongoDB, créé à la première utilisation
     * @var Client|null
     */
    private static ?Client $client = null;

    /**
     * Retourne le client MongoDB
     * @return Client
     * @throws ErrorMongoException Si l'extension mongodb ou la bibliothèque mongodb/mongodb est absente
     */
    public static function getClient(): Client
    {
        if (self::$client !== null) {
            return self::$client;
        }

        $error = self::requirementError();
        if ($error !== null) {
            throw new ErrorMongoException($error);
        }

        $uri = self::getUri();
        $uriOptions = [];
        foreach (self::TIMEOUTS_MS as $option => $milliseconds) {
            // Un délai indiqué dans MONGODB_URI est prioritaire
            if (stripos($uri, $option) === false) {
                $uriOptions[$option] = $milliseconds;
            }
        }

        $client = new Client($uri, $uriOptions);
        if (self::isDev() === true) {
            // Mode développement : chaque commande envoyée au serveur alimente la barre de debug
            $client->addSubscriber(new MongoCommandSubscriber());
        }

        return self::$client = $client;
    }

    /**
     * Retourne la base de documents de l'application (MONGODB_DB)
     * @param string|null $name Nom d'une autre base, null => base de l'application
     * @return Database
     * @throws ErrorMongoException
     */
    public static function getDatabase(?string $name = null): Database
    {
        return self::getClient()->getDatabase($name ?? self::getDatabaseName());
    }

    /**
     * Retourne une collection de la base de l'application
     * (l'équivalent d'une table : elle est créée au premier document enregistré)
     * @param string $name Nom de la collection (Exemple : villes)
     * @return Collection
     * @throws ErrorMongoException
     */
    public static function getCollection(string $name): Collection
    {
        return self::getDatabase()->getCollection($name);
    }

    /**
     * Adresse du serveur MongoDB (MONGODB_URI)
     * @return string
     */
    public static function getUri(): string
    {
        $uri = trim(ConfigCore::getEnv('MONGODB_URI'));
        if ($uri === '') {
            return self::DEFAULT_URI;
        }

        return $uri;
    }

    /**
     * Adresse du serveur sans l'identifiant ni le mot de passe, pour l'affichage
     * (Exemple : mongodb://***@mongo:27017/ecole)
     * @return string
     */
    public static function getMaskedUri(): string
    {
        return (string) preg_replace('#//[^@/]*@#', '//***@', self::getUri());
    }

    /**
     * Nom de la base : MONGODB_DB, sinon le chemin de MONGODB_URI (mongodb://hote/ma_base), sinon app_db
     * @return string
     */
    public static function getDatabaseName(): string
    {
        $name = trim(ConfigCore::getEnv('MONGODB_DB'));
        if ($name !== '') {
            return $name;
        }

        $path = parse_url(self::getUri(), PHP_URL_PATH);
        if (is_string($path) === false || trim($path, '/') === '') {
            return self::DEFAULT_DATABASE;
        }

        return rawurldecode(trim($path, '/'));
    }

    /**
     * Indique si le projet configure MongoDB (variable MONGODB_URI définie)
     * @return bool
     */
    public static function isConfigured(): bool
    {
        return trim(ConfigCore::getEnv('MONGODB_URI')) !== '';
    }

    /**
     * Vérifie les prérequis de MongoDB : extension PHP mongodb et bibliothèque mongodb/mongodb
     * @param bool|null $extensionLoaded Extension chargée (null => vérifiée, valeur forcée dans les tests)
     * @param bool|null $libraryInstalled Bibliothèque installée (null => vérifiée, valeur forcée dans les tests)
     * @return string|null Message à afficher, null si MongoDB est utilisable
     */
    public static function requirementError(?bool $extensionLoaded = null, ?bool $libraryInstalled = null): ?string
    {
        if (($extensionLoaded ?? extension_loaded('mongodb')) === false) {
            return sprintf(self::ERROR_EXTENSION, PHP_VERSION, PHP_SAPI);
        }

        if (($libraryInstalled ?? class_exists(Client::class)) === false) {
            return self::ERROR_LIBRARY;
        }

        return null;
    }

    /**
     * Remplace le client MongoDB (tests unitaires)
     * @param Client|null $client Client à utiliser, null => recréé depuis la configuration
     * @return void
     */
    public static function setClient(?Client $client): void
    {
        self::$client = $client;
    }

    /**
     * Mode développement : la barre de debug affiche les commandes MongoDB
     * @return bool
     */
    private static function isDev(): bool
    {
        return ConfigCore::getEnv('APP_ENV') === 'dev';
    }
}
