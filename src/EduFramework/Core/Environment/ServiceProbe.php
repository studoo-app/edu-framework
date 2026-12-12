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

use PDO;
use Studoo\EduFramework\Core\Cache\CacheService;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Studoo\EduFramework\Core\Service\DatabaseService;
use Symfony\Component\Process\Process;

/**
 * Class ServiceProbe
 * Interroge les serveurs utilisés par l'application pour la page Environnement (/_debug/env) :
 * version de la base de données, de Redis, de MongoDB, de FrankenPHP, bannière du serveur SMTP...
 * Les sondes ont un délai court : la page reste rapide si un service est arrêté.
 * Elles sont regroupées ici pour être remplacées par des valeurs fixes dans les tests.
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class ServiceProbe
{
    /** Délai maximal de connexion aux services sondés (mail), en secondes */
    private const TIMEOUT = 1.0;

    /**
     * Indique si l'application s'exécute dans un conteneur Docker
     *
     * @return bool
     */
    public function isDocker(): bool
    {
        return is_file('/.dockerenv');
    }

    /**
     * Sortie de la commande "frankenphp version"
     * (Exemple : FrankenPHP v1.13.0 PHP 8.4.26 Caddy v2.11.7 h1:...)
     *
     * @return string Sortie de la commande, chaine vide si elle n'a pas pu être exécutée
     */
    public function frankenphpVersion(): string
    {
        try {
            $process = new Process(['frankenphp', 'version']);
            $process->setTimeout(2);
            $process->run();

            return $process->getOutput();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Version du serveur de base de données, lue sur la connexion PDO de DatabaseService
     *
     * @return array{server: string, client: string, driver: string}
     * @throws \Throwable Si la connexion n'est pas ouverte
     */
    public function databaseVersion(): array
    {
        return self::versionOf(DatabaseService::getConnect());
    }

    /**
     * Version du serveur slave de la base de données (connexion de lecture de DatabaseService)
     *
     * @return array{server: string, client: string, driver: string}
     * @throws \Throwable Si le slave est injoignable (DatabaseService se replie alors sur le master)
     */
    public function databaseSlaveVersion(): array
    {
        $pdo = DatabaseService::getReadConnect();
        if ($pdo === DatabaseService::getConnect()) {
            throw new \RuntimeException('injoignable : les lectures se font sur le master (voir les logs PHP)');
        }

        return self::versionOf($pdo);
    }

    /**
     * Versions du serveur, du client et nom du pilote d'une connexion PDO
     *
     * @param PDO $pdo Connexion ouverte
     * @return array{server: string, client: string, driver: string}
     */
    private static function versionOf(PDO $pdo): array
    {
        return [
            'server' => (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
            'client' => (string) $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION),
            'driver' => (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
        ];
    }

    /**
     * Version du serveur Redis du cache applicatif (commande INFO server)
     *
     * @return string
     * @throws \Throwable Si le serveur est injoignable
     */
    public function redisVersion(): string
    {
        $info = CacheService::getRedis()->info('server');

        return (string) ($info['Server']['redis_version'] ?? $info['redis_version'] ?? '');
    }

    /**
     * Erreur de prérequis de MongoDB (extension PHP ou bibliothèque absente)
     *
     * @return string|null Message d'erreur, null si MongoDB est utilisable
     */
    public function mongoRequirementError(): ?string
    {
        return MongoService::requirementError();
    }

    /**
     * Version du serveur MongoDB (commande buildInfo)
     *
     * @return string
     * @throws \Throwable Si le serveur est injoignable
     */
    public function mongoVersion(): string
    {
        // La bibliothèque mongodb/mongodb est optionnelle (suggest) : l'analyse statique ne connaît pas ses classes
        // skipcq: PHP-E1002
        $buildInfo = (array) MongoService::getDatabase('admin')->command(['buildInfo' => 1])->toArray()[0];

        return (string) ($buildInfo['version'] ?? '');
    }

    /**
     * Version de SQLite (base des logs du profiler)
     *
     * @return string
     */
    public function sqliteVersion(): string
    {
        $statement = (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()');
        if ($statement === false) {
            return '';
        }

        return (string) $statement->fetchColumn();
    }

    /**
     * Bannière d'accueil d'un serveur SMTP (Exemple : 220 mailer Mailpit ESMTP Service ready)
     *
     * @param string $host Hôte du serveur
     * @param int $port Port SMTP
     * @return string|null Bannière, null si le serveur ne répond pas
     */
    public function smtpBanner(string $host, int $port): ?string
    {
        $banner = $this->withoutWarnings(static function () use ($host, $port): string|false {
            $socket = fsockopen($host, $port, timeout: self::TIMEOUT);
            if ($socket === false) {
                return false;
            }

            stream_set_timeout($socket, (int) ceil(self::TIMEOUT));
            $line = fgets($socket, 512);
            fwrite($socket, "QUIT\r\n");
            fclose($socket);

            return $line;
        });

        if (is_string($banner) === false || str_starts_with($banner, '220') === false) {
            return null;
        }

        return trim($banner);
    }

    /**
     * Version de Mailpit lue sur son API (/api/v1/info)
     *
     * @param string $host Hôte de Mailpit
     * @param string $port Port de l'interface web
     * @return string Version, chaine vide si l'API ne répond pas
     */
    public function mailpitVersion(string $host, string $port): string
    {
        $url = 'http://' . $host . ':' . $port . '/api/v1/info';
        $json = $this->withoutWarnings(static function () use ($url): string|false {
            $context = stream_context_create([
                'http' => [
                    'timeout' => self::TIMEOUT,
                    'ignore_errors' => true,
                ],
            ]);

            return file_get_contents($url, false, $context);
        });

        $info = null;
        if (is_string($json) === true) {
            $info = json_decode($json, true);
        }

        if (is_array($info) === false) {
            return '';
        }

        return ltrim((string) ($info['Version'] ?? ''), 'v');
    }

    /**
     * Exécute une sonde réseau sans afficher d'avertissement PHP si le service ne répond pas
     * (connexion refusée, délai dépassé) : l'échec est signalé par la valeur de retour
     *
     * @param callable(): (string|false) $probe Sonde à exécuter
     * @return string|false Résultat de la sonde, false en cas d'erreur
     */
    private function withoutWarnings(callable $probe): string|false
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $probe();
        } catch (\Throwable) {
            return false;
        } finally {
            restore_error_handler();
        }
    }
}
