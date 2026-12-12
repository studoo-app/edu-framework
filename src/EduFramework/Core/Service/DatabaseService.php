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

use Exception;
use PDO;
use PDOException;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Exception\ErrorDatabaseNotExistException;

class DatabaseService
{
    /**
     * Objet PDO pour la connexion à la base de données
     * @var PDO
     */
    private static PDO $dbConnect;

    /**
     * Connexion de lecture (slave, ou master après un repli), ouverte au premier getReadConnect()
     * @var PDO|null
     */
    private static ?PDO $dbReadConnect = null;

    /**
     * Pilote du serveur slave, null si aucun slave n'est configuré
     * @var DatabaseReplicaInterface|null
     */
    private static ?DatabaseReplicaInterface $dbReplica = null;

    /**
     * Types de base de données pris en charge (DB_TYPE)
     */
    private const DB_TYPES = ['mysql', 'mariadb', 'pgsql', 'sqlite'];

    /**
     * Ouvre la connexion au serveur principal. La connexion au slave (DB_SLAVE_HOST)
     * n'est ouverte qu'à la première lecture (getReadConnect())
     *
     * @throws ErrorDatabaseNotExistException
     */
    public function __construct()
    {
        // L'application peut rester en mémoire entre deux requêtes (mode worker de FrankenPHP) :
        // la connexion de lecture précédente est abandonnée
        self::$dbReadConnect = null;
        self::$dbReplica = null;

        $driver = self::createDriver();
        self::$dbConnect = $driver->getManager();

        // SQLite n'a pas de slave
        if ($driver instanceof DatabaseReplicaInterface && DatabaseServer::hasSlave() === true) {
            self::$dbReplica = $driver;
        }
    }

    /**
     * Permets de récupérer la connexion à la base de données (master si un slave est configuré) :
     * à utiliser pour les écritures, et pour relire une donnée qui vient d'être écrite
     *
     * @return PDO
     */
    public static function getConnect(): PDO
    {
        return self::$dbConnect;
    }

    /**
     * Permets de récupérer la connexion de lecture (SELECT)
     * Retourne la connexion au slave s'il est configuré (DB_SLAVE_HOST). Retourne la connexion
     * principale (master) dans les autres cas :
     *     - aucun slave configuré
     *     - une transaction est ouverte sur le master (ses écritures ne sont pas encore répliquées)
     *     - le slave est injoignable (l'erreur est écrite dans les logs PHP)
     *
     * @return PDO
     */
    public static function getReadConnect(): PDO
    {
        if (self::$dbReplica === null || self::$dbConnect->inTransaction() === true) {
            return self::$dbConnect;
        }

        self::$dbReadConnect ??= self::connectSlave(self::$dbReplica);

        return self::$dbReadConnect;
    }

    /**
     * Pilote de la base de données configurée (DB_TYPE)
     * Exemple : DB_TYPE=pgsql => DatabasePgsql
     *
     * @return DatabaseInterface
     * @throws ErrorDatabaseNotExistException Si DB_TYPE est absent ou non pris en charge
     */
    private static function createDriver(): DatabaseInterface
    {
        $type = ConfigCore::getEnv('DB_TYPE');
        if (in_array($type, self::DB_TYPES, true) === false) {
            throw new ErrorDatabaseNotExistException();
        }

        $className = __NAMESPACE__ . '\\Database' . ucfirst($type);
        if (is_a($className, DatabaseInterface::class, true) === false) {
            throw new ErrorDatabaseNotExistException();
        }

        return new $className();
    }

    /**
     * Ouvre la connexion au slave. S'il est injoignable, l'erreur est écrite dans les logs PHP
     * et la connexion au master est retournée : elle est gardée jusqu'à la fin de la requête,
     * pour ne tenter la connexion au slave qu'une seule fois
     *
     * @param DatabaseReplicaInterface $replica Pilote du slave
     * @return PDO
     */
    private static function connectSlave(DatabaseReplicaInterface $replica): PDO
    {
        try {
            return $replica->getReadManager();
        } catch (PDOException $exception) {
            error_log('[EduFramework Database] Slave injoignable, lectures sur le master : ' . $exception->getMessage());

            return self::$dbConnect;
        }
    }
}
