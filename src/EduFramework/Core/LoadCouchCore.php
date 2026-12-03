<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core;

use PDO;
use Studoo\EduFramework\Core\Cache\CacheCollector;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\Debug\DebugCodeProfileController;
use Studoo\EduFramework\Core\Controller\Debug\DebugEnvController;
use Studoo\EduFramework\Core\Controller\Debug\DebugLogsController;
use Studoo\EduFramework\Core\Controller\Debug\DebugSqlExplainController;
use Studoo\EduFramework\Core\Controller\Debug\DebugSqlLogsController;
use Studoo\EduFramework\Core\Controller\Debug\ProfilerController;
use Studoo\EduFramework\Core\Controller\Error\HttpError403Controller;
use Studoo\EduFramework\Core\Controller\Error\HttpError404Controller;
use Studoo\EduFramework\Core\Controller\Error\HttpError405Controller;
use Studoo\EduFramework\Core\Controller\Error\HttpErrorDefaultController;
use Studoo\EduFramework\Core\Controller\FastRouteCore;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Exception\ErrorHttpStatusException;
use Studoo\EduFramework\Core\Logs\HttpRequestLogger;
use Studoo\EduFramework\Core\Logs\LogsService;
use Studoo\EduFramework\Core\Logs\SqlQueryLogger;
use Studoo\EduFramework\Core\Mongo\MongoCollector;
use Studoo\EduFramework\Core\Profiler\CodeProfiler;
use Studoo\EduFramework\Core\Service\DatabaseService;
use Studoo\EduFramework\Core\View\TwigCore;
use Studoo\EduFramework\Core\View\studooBarreDebug;

/**
 * Class LoadCouchCore
 * Elle permet de charger les différentes couches de l'application
 */
class LoadCouchCore
{
    /**
     * Permet de lancer l'application
     * @return void
     */
    public function run(): void
    {
        // Gestion des variables d'environnement (environnement, .env.local, .env)
        ConfigCore::loadEnv(ConfigCore::getConfig('base_path'));

        // Gestion de la couche View
        TwigCore::setEnvironment();

        // Gestion de la couche Model et de la connexion à la base de données
        if (ConfigCore::getEnv('DB_HOST_STATUS') === 'true') {
            (new DatabaseService());
        }

        // Gestion du cache applicatif (CacheService) : le cache est créé à sa première
        // utilisation, selon CACHE_DRIVER. On vide ici les opérations collectées pour la
        // barre de debug, l'application pouvant rester en mémoire entre deux requêtes
        // (mode worker de FrankenPHP)
        CacheCollector::reset();

        // Base de documents MongoDB (MongoService) : même principe, la connexion n'est ouverte
        // qu'à la première commande et les commandes collectées sont vidées à chaque requête
        MongoCollector::reset();

        // Gestion des logs (le service de logs nécessite le driver PDO SQLite)
        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            (new LogsService());
        }

        // Journalisation de la requête HTTP : la ligne de log est réservée ici afin que
        // son identifiant soit disponible pour la barre de debug (lien vers le descriptif
        // de la requête), puis complétée en fin de requête (statut final, temps
        // d'exécution et mémoire) dans le bloc finally
        HttpRequestLogger::start();

        // Profiler de code de la barre de debug : démarre le profilage de la requête
        // si elle est journalisée et si le profilage est demandé (bouton Code de la barre)
        CodeProfiler::start();

        // Gestion des routes
        $route = new FastRouteCore();

        try {
            // Chargement des routes : fichier app/Config/routes.yaml puis attributs #[Route] des controllers
            $route->loadRoutes();

            $isDev = ConfigCore::existEnv('APP_ENV') === true && ConfigCore::getEnv('APP_ENV') === 'dev';

            // Page Environnement de la barre de debug (uniquement en mode dev) : stacks, versions
            // et variables d'environnement, sans la base des logs
            if ($isDev === true) {
                $route->addRoute('GET', '/_debug/env', DebugEnvController::class);
            }

            // Route interne de la barre de debug (uniquement en mode dev)
            if ($isDev === true && in_array('sqlite', PDO::getAvailableDrivers(), true) === true) {
                $route->addRoute('GET', '/_debug/profiler', ProfilerController::class);
                $route->addRoute('GET', '/edu-logs', DebugLogsController::class);
                $route->addRoute('GET', '/edu-sql-logs', DebugSqlLogsController::class);
                $route->addRoute('GET', '/edu-sql-explain', DebugSqlExplainController::class);
                $route->addRoute('GET', '/edu-code-profile', DebugCodeProfileController::class);
            }

            // Récupération de la route à appeler, puis ajout de la barre de debug à la page (mode dev)
            echo studooBarreDebug::inject((string) $route->getRoute());
        } catch (ErrorHttpStatusException $exception) {
            // Une erreur HTTP a été levée par un controller (Exemple: accès interdit 403)
            // On journalise l'erreur pour aider les développeurs à l'identifier,
            // puis on affiche la page d'erreur correspondant au code HTTP de l'exception
            HttpRequestLogger::setError($exception);
            $response = match ($exception->getCode()) {
                403 => (new HttpError403Controller($exception))->execute($this->getRequest()),
                404 => (new HttpError404Controller($exception))->execute($this->getRequest()),
                405 => (new HttpError405Controller($exception))->execute($this->getRequest()),
                default => (new HttpErrorDefaultController($exception))->execute($this->getRequest()),
            };
            echo studooBarreDebug::inject($response);
        } catch (\Throwable $exception) {
            // Toute autre erreur non gérée (y compris les erreurs de configuration)
            // On journalise l'erreur pour aider les développeurs à l'identifier,
            // puis on affiche la page d'erreur 500 avec le message de l'exception en mode développement
            HttpRequestLogger::setError($exception);
            echo studooBarreDebug::inject((new HttpErrorDefaultController($exception))->execute($this->getRequest()));
        } finally {
            // Arrête le profilage avant d'écrire les logs, pour ne pas profiler la journalisation,
            // puis enregistre le profil de code rattaché au token de la requête
            CodeProfiler::stop();
            // Écrit les requêtes SQL collectées pendant la requête (table serv_sql_logs),
            // rattachées par le token de la requête HTTP, puis complète la ligne de
            // log réservée en début de requête : statut final, temps d'exécution et mémoire
            SqlQueryLogger::flush();
            HttpRequestLogger::finish();
        }
    }

    /**
     * Renvoi la requête HTTP en cours
     * Si la requête n'est pas encore renseignée (erreur avant le dispatch), une requête par défaut est créée
     * @return Request
     */
    private function getRequest(): Request
    {
        if (ConfigCore::hasRequest() === true) {
            return ConfigCore::getRequest();
        }
        return new Request('/', 'GET');
    }
}
