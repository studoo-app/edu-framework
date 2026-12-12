<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Service;

use PDO;

/**
 * Connexion à une base PostgreSQL (DB_TYPE=pgsql)
 * Nécessite l'extension PHP pdo_pgsql
 */
class DatabasePgsql implements DatabaseReplicaInterface
{
    /**
     * Options PDO communes au master et au slave
     */
    private const OPTIONS = [PDO::ATTR_PERSISTENT => false];

    /**
     * Connexion au serveur principal (master). La connexion est traçable
     * (requêtes SQL mesurées) uniquement en mode dev
     *
     * @return PDO
     */
    public function getManager(): PDO
    {
        return self::connect(DatabaseServer::master());
    }

    /**
     * Connexion au serveur slave (variables DB_SLAVE_*)
     *
     * @return PDO
     */
    public function getReadManager(): PDO
    {
        return self::connect(DatabaseServer::slave());
    }

    /**
     * Ouvre la connexion au serveur donné
     *
     * @param DatabaseServer $server Serveur master ou slave
     * @return PDO
     */
    private static function connect(DatabaseServer $server): PDO
    {
        return $server->connect($server->pgsqlDsn(), self::OPTIONS);
    }

    /**
     * DSN PostgreSQL du serveur principal : le port est omis si DB_SOCKET est vide (port par défaut 5432)
     * Exemple : pgsql:host=127.0.0.1;port=5432;dbname=app_db
     *
     * @return string
     */
    public static function getDsn(): string
    {
        return DatabaseServer::master()->pgsqlDsn();
    }
}
