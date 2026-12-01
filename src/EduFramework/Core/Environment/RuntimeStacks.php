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
use Studoo\EduFramework\Core\ConfigCore;
use Twig\Environment;

/**
 * Class RuntimeStacks
 * Stacks qui exécutent l'application, pour la page Environnement (/_debug/env) :
 * serveur web (FrankenPHP / Caddy ou serveur PHP intégré), PHP et le framework,
 * base SQLite des logs du profiler
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class RuntimeStacks
{
    /**
     * @param ServiceProbe $probe Sondes des services
     * @param string $sapi Interface entre le serveur web et PHP (PHP_SAPI : frankenphp, cli-server...)
     * @param array<string, mixed> $server Variables du serveur de la requête en cours ($_SERVER)
     */
    public function __construct(
        private readonly ServiceProbe $probe,
        private readonly string $sapi,
        private readonly array $server
    ) {
    }

    /**
     * Serveur web : FrankenPHP (Caddy) dans Docker, serveur PHP intégré avec php bin/edu start
     *
     * @return array<string, mixed>
     */
    public function web(): array
    {
        $scheme = 'http';
        $https = (string) ($this->server['HTTPS'] ?? '');
        if ($https !== '' && $https !== 'off') {
            $scheme = 'https';
        }

        $stack = Stack::create('web', 'Serveur web', 'Reçoit les requêtes HTTP du navigateur et exécute PHP');
        $stack['endpoint'] = $scheme . '://' . $this->serverValue('HTTP_HOST', 'localhost');
        $stack['protocol'] = strtoupper($scheme);
        $stack['status'] = Stack::OK;
        $stack['statusText'] = 'en service';
        $stack['variables'] = ['SERVER_NAME', 'HTTP_PORT', 'HTTPS_PORT', 'CADDY_GLOBAL_OPTIONS'];
        $stack['product'] = $this->serverValue('SERVER_SOFTWARE', $this->sapi);
        $stack['details'] = ['SAPI' => $this->sapi];

        if ($this->sapi === 'frankenphp') {
            return $this->frankenphp($stack);
        }

        if ($this->sapi === 'cli-server') {
            $stack['product'] = 'Serveur PHP intégré';
            $stack['version'] = PHP_VERSION;
            $stack['details'] = [
                'Lancement' => 'php bin/edu start (php -S)',
                'Racine du site' => $this->serverValue('DOCUMENT_ROOT', ''),
            ];
        }

        return $stack;
    }

    /**
     * PHP et le framework : versions de PHP, d'Edu Framework et de Twig, réglages utiles
     *
     * @return array<string, mixed>
     */
    public function php(): array
    {
        $required = (string) ConfigCore::getConfig('php_version');
        $stack = Stack::create('php', 'Application PHP', 'Le code de l\'application et le framework');
        $stack['product'] = 'PHP';
        $stack['version'] = PHP_VERSION;
        $stack['status'] = Stack::OK;
        $stack['statusText'] = 'OK';
        $stack['endpoint'] = $this->sapi;
        $stack['variables'] = ['APP_ENV', 'APP_NAME', 'EDU_PROFILER'];
        if (version_compare(PHP_VERSION, $required, '<') === true) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'PHP ' . $required . ' minimum';
        }

        $stack['details'] = [
            'Edu Framework' => (string) ConfigCore::getConfig('version'),
            'Twig' => Environment::VERSION,
            'PHP requis' => '>= ' . $required,
            'SAPI' => $this->sapi,
            'memory_limit' => (string) ini_get('memory_limit'),
            'OPcache' => $this->opcacheStatus(),
            'Xdebug' => self::extensionVersion('xdebug'),
            'Excimer (profiler)' => self::extensionVersion('excimer'),
            'Drivers PDO' => implode(', ', PDO::getAvailableDrivers()),
            'Fuseau horaire' => date_default_timezone_get(),
        ];

        return $stack;
    }

    /**
     * Base SQLite des logs du profiler (var/logs/core_logs.sqlite)
     *
     * @return array<string, mixed>
     */
    public function logs(): array
    {
        $stack = Stack::create('logs', 'Logs', 'Journal des requêtes du profiler');
        $stack['product'] = 'SQLite';
        $stack['protocol'] = 'fichier';
        $stack['endpoint'] = 'var/logs/core_logs.sqlite';

        if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
            $stack['status'] = Stack::DOWN;
            $stack['statusText'] = 'pdo_sqlite absente';
            return $stack;
        }

        $file = ConfigCore::getConfig('sqlite_logs_path') . 'core_logs.sqlite';
        $size = '—';
        if (is_file($file) === true) {
            $size = number_format((filesize($file) / 1048576), 2, ',', ' ') . ' Mo';
        }

        $stack['version'] = $this->probe->sqliteVersion();
        $stack['status'] = Stack::OK;
        $stack['statusText'] = 'actif';
        $stack['details'] = [
            'Fichier' => $stack['endpoint'],
            'Taille' => $size,
        ];
        $stack['tools'][] = [
            'name' => 'Profiler',
            'url' => '/_debug/profiler',
        ];

        return $stack;
    }

    /**
     * Détail du serveur FrankenPHP : versions de FrankenPHP et de Caddy, mode worker
     *
     * @param array<string, mixed> $stack Stack du serveur web
     * @return array<string, mixed>
     */
    private function frankenphp(array $stack): array
    {
        $output = $this->probe->frankenphpVersion();
        $mode = 'classique';
        if (array_key_exists('FRANKENPHP_WORKER', $this->server) === true) {
            $mode = 'worker (application gardée en mémoire)';
        }

        $stack['product'] = 'FrankenPHP';
        $stack['version'] = self::match('/FrankenPHP\s+v?([\w.\-]+)/i', $output);
        $stack['details'] = [
            'Serveur HTTP' => trim('Caddy ' . self::match('/Caddy\s+v?([\w.\-]+)/i', $output)),
            'Mode' => $mode,
            'SERVER_NAME' => Stack::env('SERVER_NAME', ':80'),
            'Racine du site' => $this->serverValue('DOCUMENT_ROOT', ''),
        ];

        return $stack;
    }

    /**
     * État d'OPcache (cache du code PHP compilé)
     *
     * @return string
     */
    private function opcacheStatus(): string
    {
        if (function_exists('opcache_get_status') === true && (bool) ini_get('opcache.enable') === true) {
            return 'activé';
        }

        return 'désactivé';
    }

    /**
     * Version d'une extension PHP
     *
     * @param string $name Nom de l'extension
     * @return string Version, "absent" si l'extension n'est pas chargée
     */
    private static function extensionVersion(string $name): string
    {
        $version = phpversion($name);
        if ($version === false) {
            return 'absent';
        }

        return $version;
    }

    /**
     * Variable du serveur de la requête, ou valeur par défaut si elle est absente
     *
     * @param string $key Nom de la variable (Exemple : HTTP_HOST)
     * @param string $default Valeur par défaut
     * @return string
     */
    private function serverValue(string $key, string $default): string
    {
        return (string) ($this->server[$key] ?? $default);
    }

    /**
     * Première capture d'une expression régulière, chaine vide si elle ne correspond pas
     *
     * @param string $pattern Expression régulière avec une capture
     * @param string $subject Texte analysé
     * @return string
     */
    private static function match(string $pattern, string $subject): string
    {
        if (preg_match($pattern, $subject, $match) === 1) {
            return $match[1];
        }

        return '';
    }
}
