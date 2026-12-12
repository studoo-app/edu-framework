<?php

/**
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

/**
 * Connexion à une base PostgreSQL (DB_TYPE=pgsql)
 * Nécessite l'extension PHP pdo_pgsql
 */
class DatabasePgsql implements DatabaseReplicaInterface
{
    /**
     * La connexion est traçable (requêtes SQL mesurées) uniquement en mode dev
     *
     * @return PDO
     */
    public function getManager(): PDO
    {
        return PdoFactory::create(
            self::getDsn(),
            ConfigCore::getEnv("DB_USER"),
            ConfigCore::getEnv("DB_PASSWORD"),
            [PDO::ATTR_PERSISTENT => false]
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
            self::getDsn(true),
            DatabaseReplicaEnv::get('USER'),
            DatabaseReplicaEnv::get('PASSWORD'),
            $this->getReadOptions(),
            SqlQueryLogger::SERVER_SLAVE
        );
    }

    /**
     * Options PDO de la connexion au slave
     *
     * @return array<int, mixed>
     */
    private function getReadOptions(): array
    {
        $options = [];
        $options[PDO::ATTR_PERSISTENT] = false;
        $options[PDO::ATTR_TIMEOUT] = DatabaseReplicaEnv::CONNECT_TIMEOUT;

        return $options;
    }

    /**
     * DSN PostgreSQL : le port est omis si DB_SOCKET est vide (port par défaut 5432)
     * Exemple : pgsql:host=127.0.0.1;port=5432;dbname=app_db
     *
     * @param bool $slave true pour le DSN du serveur slave (variables DB_SLAVE_*)
     * @return string
     */
    public static function getDsn(bool $slave = false): string
    {
        $read = static function (string $name) use ($slave): string {
            if ($slave === true) {
                return DatabaseReplicaEnv::get($name);
            }

            return (string) ConfigCore::getEnv('DB_' . $name);
        };

        $dsn = 'pgsql:host=' . $read('HOST');

        $port = trim($read('SOCKET'));
        if ($port !== '') {
            $dsn .= ';port=' . $port;
        }

        return $dsn . ';dbname=' . $read('NAME');
    }
}
