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

use Studoo\EduFramework\Core\ConfigCore;

/**
 * Class EnvironmentVariables
 * Variables d'environnement du projet pour la page Environnement (/_debug/env), regroupées
 * comme dans le .env (blocs "## << Config ..."). Pour chaque variable : valeur effective
 * (lue par l'application), source de cette valeur, valeurs des autres sources qu'elle remplace
 * et description (commentaire du .env.example). Les secrets ne sont jamais affichés.
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class EnvironmentVariables
{
    /**
     * Variables lues dans l'environnement du processus (Docker, serveur web) même si elles
     * ne figurent dans aucun fichier .env : elles sont passées par compose.yaml ou par l'hébergeur
     */
    private const PROCESS_KEYS = [
        'APP_NAME',
        'APP_ENV',
        'DATABASE_URL',
        'REDIS_URL',
        'MONGODB_URI',
        'MAILER_DSN',
        'SERVER_NAME',
        'CADDY_GLOBAL_OPTIONS',
        'FRANKENPHP_CONFIG',
        'TZ',
    ];

    /**
     * @param string $basePath Dossier contenant les fichiers .env, .env.local et .env.example
     * @param string $processLabel Libellé de l'environnement du processus (Exemple : Docker (compose.yaml))
     */
    public function __construct(
        private readonly string $basePath,
        private readonly string $processLabel
    ) {
    }

    /**
     * Variables groupées. La liste réunit les variables du .env.example, du .env, du .env.local
     * et les variables connues passées par l'environnement du processus (Docker)
     *
     * @return array<int, array{name: string, variables: array<int, array<string, mixed>>}>
     */
    public function all(): array
    {
        $example = EnvFileParser::parse($this->readFile('.env.example'));
        $env = EnvFileParser::parse($this->readFile('.env'));
        $local = EnvFileParser::parse($this->readFile('.env.local'));

        // Description et groupe : .env.example (documentation du framework), puis .env et .env.local
        $meta = ($example['meta'] + $env['meta'] + $local['meta']);

        $groups = [];
        foreach ($this->keys(array_keys($meta)) as $key) {
            $group = $meta[$key]['group'] ?? '';
            if ($group === '') {
                $group = 'Autres';
            }

            $groups[$group][] = $this->describe(
                $key,
                $meta[$key]['description'] ?? '',
                $env['values'][$key] ?? null,
                $local['values'][$key] ?? null
            );
        }

        $result = [];
        foreach ($groups as $name => $variables) {
            $result[] = [
                'name' => (string) $name,
                'variables' => $variables,
            ];
        }

        return $result;
    }

    /**
     * Liste des variables affichées : celles des fichiers .env, puis les variables connues
     * définies uniquement dans l'environnement du processus
     *
     * @param array<int, string> $fileKeys Variables des fichiers .env
     * @return array<int, string>
     */
    private function keys(array $fileKeys): array
    {
        foreach (self::PROCESS_KEYS as $key) {
            if (in_array($key, $fileKeys, true) === false && getenv($key) !== false) {
                $fileKeys[] = $key;
            }
        }

        return $fileKeys;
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
    private function describe(string $key, string $description, ?string $envValue, ?string $localValue): array
    {
        // Ordre de priorité de ConfigCore::loadEnv() : processus > .env.local > .env
        $layers = [
            'process' => self::processValue($key),
            'env.local' => $localValue,
            'env' => $envValue,
        ];
        $defined = ConfigCore::existEnv($key);
        $source = self::source($layers, $defined);

        $value = null;
        if ($defined === true) {
            $value = SecretMasker::mask($key, (string) ConfigCore::getEnv($key));
        }

        return [
            'key' => $key,
            'value' => $value,
            'secret' => SecretMasker::isSecret($key),
            'source' => $source,
            'sourceLabel' => $this->sourceLabel($source, $key),
            'overridden' => $this->overridden($layers, $source, $key),
            'description' => $description,
        ];
    }

    /**
     * Valeur d'une variable dans l'environnement du processus (Docker, serveur web)
     *
     * @param string $key Nom de la variable
     * @return string|null Valeur, null si la variable n'y est pas définie
     */
    private static function processValue(string $key): ?string
    {
        $value = getenv($key);
        if ($value === false) {
            return null;
        }

        return $value;
    }

    /**
     * Source de la valeur effective : la première source qui définit la variable
     *
     * @param array<string, string|null> $layers Valeur de la variable dans chaque source, par priorité
     * @param bool $defined La variable est lue par l'application
     * @return string process | env.local | env | derived | missing
     */
    private static function source(array $layers, bool $defined): string
    {
        foreach ($layers as $layer => $value) {
            if ($value !== null) {
                return $layer;
            }
        }

        // Variable déduite par ConfigCore de DATABASE_URL (DB_*) ou de REDIS_URL (REDIS_*)
        if ($defined === true) {
            return 'derived';
        }

        return 'missing';
    }

    /**
     * Valeurs des sources de priorité plus faible, remplacées par la valeur effective
     *
     * @param array<string, string|null> $layers Valeur de la variable dans chaque source, par priorité
     * @param string $source Source de la valeur effective
     * @param string $key Nom de la variable
     * @return array<string, string> Libellé de la source => valeur masquée
     */
    private function overridden(array $layers, string $source, string $key): array
    {
        $overridden = [];
        $lower = false;
        foreach ($layers as $layer => $value) {
            if ($lower === true && $value !== null) {
                $overridden[$this->sourceLabel($layer, $key)] = SecretMasker::mask($key, $value);
            }

            if ($layer === $source) {
                $lower = true;
            }
        }

        return $overridden;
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
        $derivedFrom = 'DATABASE_URL';
        if (str_starts_with($key, 'REDIS_') === true) {
            $derivedFrom = 'REDIS_URL';
        }

        return match ($source) {
            'process' => $this->processLabel,
            'env.local' => '.env.local',
            'env' => '.env',
            'derived' => 'Déduite de ' . $derivedFrom,
            default => 'Non définie',
        };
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
        if (is_file($path) === false || is_readable($path) === false) {
            return '';
        }

        return (string) file_get_contents($path);
    }
}
