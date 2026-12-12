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
use Studoo\EduFramework\Core\Logs\SqlQueryLogger;
use Studoo\EduFramework\Core\ConfigCore;

class DatabaseMysql implements DatabaseReplicaInterface
{
    /**
     * La connexion est traçable (requêtes SQL mesurées) uniquement en mode dev
     *
     * @return PDO
     */
    public function getManager(): PDO
    {
        return PdoFactory::create(
            'mysql:host=' . ConfigCore::getEnv("DB_HOST") .
            ';port=' . ConfigCore::getEnv("DB_SOCKET") .
            ';dbname=' . ConfigCore::getEnv("DB_NAME"),
            ConfigCore::getEnv("DB_USER"),
            ConfigCore::getEnv("DB_PASSWORD"),
            self::getOptions()
        );
    }

    /**
     * Connexion au serveur slave (variables DB_SLAVE_*)
     *
     * @return PDO
     */
    public function getReadManager(): PDO
    {
        return PdoFactory::create(
            'mysql:host=' . DatabaseReplicaEnv::get('HOST') .
            ';port=' . DatabaseReplicaEnv::get('SOCKET') .
            ';dbname=' . DatabaseReplicaEnv::get('NAME'),
            DatabaseReplicaEnv::get('USER'),
            DatabaseReplicaEnv::get('PASSWORD'),
            (self::getOptions() + [PDO::ATTR_TIMEOUT => DatabaseReplicaEnv::CONNECT_TIMEOUT]),
            SqlQueryLogger::SERVER_SLAVE
        );
    }

    /**
     * Options PDO communes au master et au slave
     *
     * @return array<int, mixed>
     */
    private static function getOptions(): array
    {
        return [
            PDO::ATTR_PERSISTENT           => false,
            \PDO\MYSQL::ATTR_INIT_COMMAND => 'SET NAMES utf8',
        ];
    }
}
