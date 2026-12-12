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
     * @throws ErrorDatabaseNotExistException
     */
    public function __construct()
    {
        // L'application peut rester en mémoire entre deux requêtes (mode worker de FrankenPHP) :
        // la connexion de lecture précédente est abandonnée
        self::$dbReadConnect = null;
        self::$dbReplica = null;

        $dbValideType = ['mysql', 'mariadb', 'pgsql', 'sqlite'];

        if (ConfigCore::getEnv("DB_TYPE") !== null &&
            in_array(ConfigCore::getEnv("DB_TYPE"), $dbValideType, true)) {

            $nameClass = "Studoo\\EduFramework\\Core\\Service\\Database" . ucfirst(ConfigCore::getEnv("DB_TYPE"));
            if (class_exists($nameClass) === false
                || in_array(DatabaseInterface::class, class_implements($nameClass), true) === false) {
                throw new ErrorDatabaseNotExistException();
            }

            $driver = new $nameClass();
            self::$dbConnect = $driver->getManager();

            // La connexion au slave n'est ouverte qu'à la première lecture (SQLite n'en a pas)
            if ($driver instanceof DatabaseReplicaInterface && DatabaseReplicaEnv::isConfigured() === true) {
                self::$dbReplica = $driver;
            }
        } else {
            throw new ErrorDatabaseNotExistException();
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
            return self::getConnect();
        }

        if (self::$dbReadConnect === null) {
            try {
                self::$dbReadConnect = self::$dbReplica->getReadManager();
            } catch (PDOException $exception) {
                error_log(
                    '[EduFramework Database] Slave injoignable, lectures sur le master : ' . $exception->getMessage()
                );
                // Repli conservé jusqu'à la fin de la requête : une seule tentative de connexion
                self::$dbReadConnect = self::$dbConnect;
            }
        }

        return self::$dbReadConnect;
    }
}
