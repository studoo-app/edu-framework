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
    /** Paquets Composer affichés (s'ils sont installés) */
    private const PACKAGES = [
        'studoo/edu-framework',
        'studoo/edu-route',
        'twig/twig',
        'vlucas/phpdotenv',
        'symfony/console',
        'symfony/yaml',
        'symfony/process',
        'predis/predis',
        'mongodb/mongodb',
        'zircote/swagger-php',
        'phpunit/phpunit',
    ];

    private readonly ServiceProbe $probe;

    /**
     * @param string $basePath Dossier contenant les fichiers .env, .env.local et .env.example
     * @param array<string, mixed> $server Variables du serveur de la requête en cours ($_SERVER)
     * @param string $sapi Interface entre le serveur web et PHP (PHP_SAPI)
     * @param ServiceProbe|null $probe Sondes des services (remplacées dans les tests)
     */
    public function __construct(
        private readonly string $basePath,
        private readonly array $server = [],
        private readonly string $sapi = PHP_SAPI,
        ?ServiceProbe $probe = null
    ) {
        $this->probe = $probe ?? new ServiceProbe();
    }

    /**
     * Contexte d'exécution : conteneur Docker ou machine locale, nom d'hôte, système
     *
     * @return array<string, string>
     */
    public function runtime(): array
    {
        $context = 'Machine locale';
        if ($this->probe->isDocker() === true) {
            $context = 'Docker';
        }

        return [
            'context' => $context,
            'hostname' => (string) gethostname(),
            'os' => PHP_OS_FAMILY . ' ' . php_uname('r'),
            'sapi' => $this->sapi,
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
        $runtime = new RuntimeStacks($this->probe, $this->sapi, $this->server);
        $services = new ServiceStacks($this->probe);

        return [
            'web' => $runtime->web(),
            'php' => $runtime->php(),
            'database' => $services->database(),
            'cache' => $services->cache(),
            'mongo' => $services->mongo(),
            'mail' => $services->mail(),
            'logs' => $runtime->logs(),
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
            $version = (string) phpversion($name);
            if ($version === '') {
                $version = '—';
            }

            $extensions[$name] = $version;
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
     * Variables d'environnement du projet, regroupées comme dans le .env
     * (voir EnvironmentVariables)
     *
     * @return array<int, array{name: string, variables: array<int, array<string, mixed>>}>
     */
    public function variables(): array
    {
        $processLabel = 'Environnement du processus';
        if ($this->probe->isDocker() === true) {
            $processLabel = 'Docker (compose.yaml)';
        }

        return (new EnvironmentVariables($this->basePath, $processLabel))->all();
    }
}
