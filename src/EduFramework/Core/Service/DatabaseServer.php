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
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Logs\SqlQueryLogger;

/**
 * Class DatabaseServer
 * Paramètres de connexion d'un serveur de base de données, lus dans le .env :
 *     - le master : variables DB_*
 *     - le slave : variables DB_SLAVE_*, une variable vide ou absente reprend la valeur du master
 *
 * @package Studoo\EduFramework\Core\Service
 */
final class DatabaseServer
{
    /**
     * Durée maximale en secondes pour se connecter au slave, avant le repli sur le master
     */
    public const SLAVE_CONNECT_TIMEOUT = 2;

    /**
     * @param string $role Rôle du serveur (SqlQueryLogger::SERVER_MASTER ou SERVER_SLAVE)
     * @param string $host Hôte (DB_HOST)
     * @param string $port Port (DB_SOCKET)
     * @param string $name Nom de la base (DB_NAME)
     * @param string $user Utilisateur (DB_USER)
     * @param string $password Mot de passe (DB_PASSWORD)
     */
    private function __construct(
        public readonly string $role,
        public readonly string $host,
        public readonly string $port,
        public readonly string $name,
        public readonly string $user,
        public readonly string $password
    ) {
    }

    /**
     * Serveur principal (variables DB_*)
     *
     * @return self
     */
    public static function master(): self
    {
        return new self(
            SqlQueryLogger::SERVER_MASTER,
            ConfigCore::getEnv('DB_HOST'),
            ConfigCore::getEnv('DB_SOCKET'),
            ConfigCore::getEnv('DB_NAME'),
            ConfigCore::getEnv('DB_USER'),
            ConfigCore::getEnv('DB_PASSWORD')
        );
    }

    /**
     * Serveur slave (variables DB_SLAVE_*, sinon celles du master)
     *
     * @return self
     */
    public static function slave(): self
    {
        $master = self::master();

        return new self(
            SqlQueryLogger::SERVER_SLAVE,
            self::slaveEnv('HOST', $master->host),
            self::slaveEnv('SOCKET', $master->port),
            self::slaveEnv('NAME', $master->name),
            self::slaveEnv('USER', $master->user),
            self::slaveEnv('PASSWORD', $master->password)
        );
    }

    /**
     * Indique si un serveur slave est configuré (DB_SLAVE_HOST renseignée)
     *
     * @return bool
     */
    public static function hasSlave(): bool
    {
        return trim(ConfigCore::getEnv('DB_SLAVE_HOST')) !== '';
    }

    /**
     * DSN MySQL / MariaDB
     * Exemple : mysql:host=127.0.0.1;port=3306;dbname=app_db
     *
     * @return string
     */
    public function mysqlDsn(): string
    {
        return 'mysql:host=' . $this->host . ';port=' . $this->port . ';dbname=' . $this->name;
    }

    /**
     * DSN PostgreSQL : le port est omis s'il est vide (port par défaut 5432)
     * Exemple : pgsql:host=127.0.0.1;port=5432;dbname=app_db
     *
     * @return string
     */
    public function pgsqlDsn(): string
    {
        $dsn = 'pgsql:host=' . $this->host;

        $port = trim($this->port);
        if ($port !== '') {
            $dsn .= ';port=' . $port;
        }

        return $dsn . ';dbname=' . $this->name;
    }

    /**
     * Ouvre la connexion à ce serveur. La connexion au slave a un délai court
     * (SLAVE_CONNECT_TIMEOUT) : un slave arrêté ne bloque pas la requête
     *
     * @param string $dsn DSN de connexion (mysqlDsn() ou pgsqlDsn())
     * @param array<int, mixed> $options Options du pilote PDO
     * @return PDO
     * @throws \PDOException Si le serveur est injoignable
     */
    public function connect(string $dsn, array $options): PDO
    {
        if ($this->role === SqlQueryLogger::SERVER_SLAVE) {
            $options[PDO::ATTR_TIMEOUT] = self::SLAVE_CONNECT_TIMEOUT;
        }

        return PdoFactory::create($dsn, $this->user, $this->password, $options, $this->role);
    }

    /**
     * Valeur d'une variable DB_SLAVE_*, ou celle du master si elle est vide ou absente
     *
     * @param string $name Nom sans préfixe (Exemple : USER pour DB_SLAVE_USER)
     * @param string $masterValue Valeur du master
     * @return string
     */
    private static function slaveEnv(string $name, string $masterValue): string
    {
        $value = ConfigCore::getEnv('DB_SLAVE_' . $name);
        if ($value === '') {
            return $masterValue;
        }

        return $value;
    }
}
