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

use Dotenv\Dotenv;

/**
 * Class EnvFileParser
 * Lit un fichier .env pour la page Environnement (/_debug/env) : valeurs des variables
 * (même analyse que phpdotenv) et, pour chaque variable, son groupe (bloc "## << Config Database"
 * => "Database") et sa description (lignes "## ..." qui la précèdent).
 * Une variable commentée ("# REDIS_URL=...") est documentée sans valeur : c'est une variable optionnelle
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class EnvFileParser
{
    /**
     * Analyse le contenu d'un fichier .env
     *
     * @param string $content Contenu du fichier
     * @return array{values: array<string, string>, meta: array<string, array{group: string, description: string}>}
     */
    public static function parse(string $content): array
    {
        $meta = [];
        $group = '';
        $description = [];
        $lines = preg_split('/\R/', $content);
        if ($lines === false) {
            $lines = [];
        }

        foreach ($lines as $line) {
            [$type, $value] = self::classify(trim($line));
            if ($type === 'other') {
                continue;
            }

            if ($type === 'comment') {
                $description[] = $value;
                continue;
            }

            if ($type === 'variable') {
                $meta[$value] ??= [
                    'group' => $group,
                    'description' => implode("\n", $description),
                ];
            }

            if ($type === 'group') {
                $group = $value;
            }

            // Début ou fin d'un groupe, variable ou ligne vide : la description en cours est terminée
            $description = [];
        }

        return [
            'values' => self::values($content),
            'meta' => $meta,
        ];
    }

    /**
     * Type d'une ligne du fichier et sa valeur utile
     *     - group : début d'un bloc "## << Config Database" (valeur : Database)
     *     - group avec une valeur vide : fin d'un bloc "## >> Config Database"
     *     - variable : "DB_TYPE=mysql" ou variable commentée "# REDIS_URL=..." (valeur : nom de la variable)
     *     - comment : ligne de description "## ..." (valeur : texte)
     *     - blank : ligne vide
     *     - other : autre commentaire (Exemple : le logo en ASCII art du .env)
     *
     * @param string $line Ligne sans les espaces de début et de fin
     * @return array{0: string, 1: string}
     */
    private static function classify(string $line): array
    {
        if (preg_match('/^##\s*<<\s*(?:Config\s+)?(.+)$/i', $line, $match) === 1) {
            return ['group', trim($match[1])];
        }

        if (preg_match('/^##\s*>>/', $line) === 1) {
            return ['group', ''];
        }

        if (str_starts_with($line, '##') === true) {
            return ['comment', trim(substr($line, 2))];
        }

        if (preg_match('/^#?\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=/', $line, $match) === 1) {
            return ['variable', $match[1]];
        }

        if ($line === '') {
            return ['blank', ''];
        }

        return ['other', ''];
    }

    /**
     * Valeurs des variables, lues par phpdotenv (guillemets, échappements, variables imbriquées)
     *
     * @param string $content Contenu du fichier
     * @return array<string, string>
     */
    private static function values(string $content): array
    {
        try {
            return array_map('strval', array_filter(Dotenv::parse($content), 'is_string'));
        } catch (\Throwable) {
            // Fichier mal formé : l'application ne le lit pas non plus, seules les métadonnées sont gardées
            return [];
        }
    }
}
