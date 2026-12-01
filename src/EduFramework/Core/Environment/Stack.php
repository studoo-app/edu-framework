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
 * Class Stack
 * Outils communs aux stacks de la page Environnement (/_debug/env) : structure d'une stack,
 * états, lien vers un outil d'administration et lecture des variables avec valeur par défaut
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class Stack
{
    /** Le service répond */
    public const OK = 'ok';

    /** Le service est configuré mais ne répond pas (ou un prérequis manque) */
    public const DOWN = 'down';

    /** Le service n'est pas utilisé par l'application */
    public const OFF = 'off';

    /**
     * Structure commune d'une stack (état "non utilisé" par défaut)
     *
     * @param string $key Clé de la stack (web, php, database...)
     * @param string $name Nom affiché
     * @param string $role Rôle de la stack dans l'application
     * @return array<string, mixed>
     */
    public static function create(string $key, string $name, string $role): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'role' => $role,
            'product' => '',
            'version' => '',
            'status' => self::OFF,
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
    public static function tool(string $name, string $portKey, string $default): array
    {
        return [
            'name' => $name,
            'url' => 'http://localhost:' . self::env($portKey, $default),
        ];
    }

    /**
     * Valeur d'une variable d'environnement, ou valeur par défaut si elle est absente ou vide
     *
     * @param string $key Nom de la variable
     * @param string $default Valeur par défaut
     * @return string
     */
    public static function env(string $key, string $default): string
    {
        $value = trim((string) ConfigCore::getEnv($key));
        if ($value === '') {
            return $default;
        }

        return $value;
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
        if (preg_match('/\d+(\.\d+)+/', $version, $match) === 1) {
            return $match[0];
        }

        return $version;
    }
}
