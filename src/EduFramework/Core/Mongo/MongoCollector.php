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

/**
 * Class MongoCollector
 * Collecteur des commandes MongoDB pendant une requête (mode dev uniquement) :
 * chaque commande envoyée au serveur (find, insert, update, aggregate...) est gardée
 * en mémoire pour la barre de debug, avec sa collection, son filtre, sa durée
 * et le nombre de documents lus ou modifiés.
 * @package Studoo\EduFramework\Core\Mongo
 */
class MongoCollector
{
    /**
     * Commandes collectées pendant la requête en cours
     * @var list<array{command: string, collection: string, filter: string, duration_ms: float, documents: int, error: string|null}>
     */
    private static array $commands = [];

    /**
     * Enregistre une commande MongoDB
     * @param string $command Nom de la commande (find, insert, update, delete, aggregate...)
     * @param string $collection Nom de la collection ('' si la commande ne porte pas sur une collection)
     * @param string $filter Filtre ou contenu de la commande, en JSON (tronqué)
     * @param float $durationMs Durée de la commande en millisecondes
     * @param int $documents Nombre de documents lus, insérés, modifiés ou supprimés
     * @param string|null $error Message d'erreur si la commande a échoué
     * @return void
     */
    public static function collect(
        string $command,
        string $collection,
        string $filter,
        float $durationMs,
        int $documents,
        ?string $error = null
    ): void {
        self::$commands[] = [
            'command' => $command,
            'collection' => $collection,
            'filter' => $filter,
            'duration_ms' => $durationMs,
            'documents' => $documents,
            'error' => $error,
        ];
    }

    /**
     * Retourne les commandes collectées
     * @return list<array{command: string, collection: string, filter: string, duration_ms: float, documents: int, error: string|null}>
     */
    public static function all(): array
    {
        return self::$commands;
    }

    /**
     * Retourne la synthèse des commandes collectées
     * @return array{commands: int, documents: int, errors: int, duration_ms: float}
     */
    public static function stats(): array
    {
        $stats = [
            'commands' => 0,
            'documents' => 0,
            'errors' => 0,
            'duration_ms' => 0.0,
        ];
        foreach (self::$commands as $command) {
            $stats['commands']++;
            $stats['documents'] += $command['documents'];
            $stats['duration_ms'] += $command['duration_ms'];
            if ($command['error'] !== null) {
                $stats['errors']++;
            }
        }

        $stats['duration_ms'] = round($stats['duration_ms'], 2);

        return $stats;
    }

    /**
     * Vide le collecteur
     * @return void
     */
    public static function reset(): void
    {
        self::$commands = [];
    }
}
