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

use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;

/**
 * Class MongoCommandSubscriber
 * Écoute les commandes envoyées au serveur MongoDB (API de monitoring du pilote) et les transmet
 * au MongoCollector pour la barre de debug. Le code de l'application n'a rien à changer :
 * le subscriber est ajouté au client par MongoService en mode développement.
 * @package Studoo\EduFramework\Core\Mongo
 */
class MongoCommandSubscriber implements CommandSubscriber
{
    /**
     * Commandes internes du pilote (connexion, authentification) : non affichées
     */
    private const IGNORED_COMMANDS = [
        'hello', 'ismaster', 'isMaster', 'saslStart', 'saslContinue', 'endSessions', 'buildInfo', 'getnonce',
    ];

    /**
     * Longueur maximale du filtre affiché
     */
    private const FILTER_MAX_LENGTH = 200;

    /**
     * Commandes en cours : identifiant de la requête => nom, collection et filtre
     * @var array<string, array{command: string, collection: string, filter: string}>
     */
    private array $started = [];

    /**
     * Début d'une commande : nom, collection et filtre sont lus dans la commande envoyée
     * @param CommandStartedEvent $event Événement du pilote
     * @return void
     */
    public function commandStarted(CommandStartedEvent $event): void
    {
        $name = $event->getCommandName();
        if (in_array($name, self::IGNORED_COMMANDS, true) === true) {
            return;
        }

        $command = (array) $event->getCommand();
        $collection = '';
        if (isset($command[$name]) === true && is_string($command[$name]) === true) {
            $collection = $command[$name];
        }

        $this->started[$event->getRequestId()] = [
            'command' => $name,
            'collection' => $collection,
            'filter' => self::summary($command),
        ];
    }

    /**
     * Fin d'une commande réussie : durée et nombre de documents.
     * Une écriture refusée (doublon sur un index unique...) est une commande réussie
     * dont la réponse contient writeErrors : elle est collectée comme une erreur
     * @param CommandSucceededEvent $event Événement du pilote
     * @return void
     */
    public function commandSucceeded(CommandSucceededEvent $event): void
    {
        $started = $this->pull($event->getRequestId());
        if ($started === null) {
            return;
        }

        $reply = (array) $event->getReply();
        MongoCollector::collect(
            $started['command'],
            $started['collection'],
            $started['filter'],
            ($event->getDurationMicros() / 1000),
            self::countDocuments($reply),
            self::writeError($reply)
        );
    }

    /**
     * Fin d'une commande en erreur
     * @param CommandFailedEvent $event Événement du pilote
     * @return void
     */
    public function commandFailed(CommandFailedEvent $event): void
    {
        $started = $this->pull($event->getRequestId());
        if ($started === null) {
            return;
        }

        MongoCollector::collect(
            $started['command'],
            $started['collection'],
            $started['filter'],
            ($event->getDurationMicros() / 1000),
            0,
            $event->getError()->getMessage()
        );
    }

    /**
     * Retire une commande de la liste des commandes en cours
     * @param string $requestId Identifiant de la requête
     * @return array{command: string, collection: string, filter: string}|null
     */
    private function pull(string $requestId): ?array
    {
        $started = ($this->started[$requestId] ?? null);
        unset($this->started[$requestId]);

        return $started;
    }

    /**
     * Résumé lisible de la commande : filtre d'une lecture, pipeline d'une agrégation,
     * nombre de documents d'une écriture
     * @param array<string, mixed> $command Commande envoyée au serveur
     * @return string
     */
    private static function summary(array $command): string
    {
        $part = match (true) {
            isset($command['filter']) => $command['filter'],
            isset($command['pipeline']) => $command['pipeline'],
            isset($command['query']) => $command['query'],
            isset($command['documents']) => count((array) $command['documents']) . ' document(s)',
            isset($command['updates']) => array_map(static fn ($update) => (((array) $update)['q'] ?? null), (array) $command['updates']),
            isset($command['deletes']) => array_map(static fn ($delete) => (((array) $delete)['q'] ?? null), (array) $command['deletes']),
            default => '',
        };

        if (is_string($part) === true) {
            return $part;
        }

        $json = json_encode($part, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
        if ($json === false) {
            return '';
        }

        return mb_strimwidth($json, 0, self::FILTER_MAX_LENGTH, '…');
    }

    /**
     * Première erreur d'écriture de la réponse (writeErrors), null si aucune
     * @param array<string, mixed> $reply Réponse du serveur
     * @return string|null
     */
    private static function writeError(array $reply): ?string
    {
        $errors = (array) ($reply['writeErrors'] ?? []);
        if ($errors === []) {
            return null;
        }

        $first = (array) reset($errors);

        return (string) ($first['errmsg'] ?? 'Erreur d\'écriture');
    }

    /**
     * Nombre de documents de la réponse : documents lus (cursor) ou écrits (n)
     * @param array<string, mixed> $reply Réponse du serveur
     * @return int
     */
    private static function countDocuments(array $reply): int
    {
        $cursor = (array) ($reply['cursor'] ?? []);
        $batch = ($cursor['firstBatch'] ?? $cursor['nextBatch'] ?? null);
        if ($batch !== null) {
            return count((array) $batch);
        }

        return (int) ($reply['n'] ?? 0);
    }
}
