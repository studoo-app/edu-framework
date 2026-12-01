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
use Studoo\EduFramework\Core\ConfigCore;

/**
 * Connexion à une base PostgreSQL (DB_TYPE=pgsql)
 * Nécessite l'extension PHP pdo_pgsql
 */
class DatabasePgsql implements DatabaseInterface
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
     * DSN PostgreSQL : le port est omis si DB_SOCKET est vide (port par défaut 5432)
     * Exemple : pgsql:host=127.0.0.1;port=5432;dbname=app_db
     *
     * @return string
     */
    public static function getDsn(): string
    {
        $dsn = 'pgsql:host=' . ConfigCore::getEnv("DB_HOST");

        $port = trim((string) ConfigCore::getEnv("DB_SOCKET"));
        if ($port !== '') {
            $dsn .= ';port=' . $port;
        }

        return $dsn . ';dbname=' . ConfigCore::getEnv("DB_NAME");
    }
}
