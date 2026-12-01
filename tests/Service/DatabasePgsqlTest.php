<?php

namespace Service;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Service\DatabasePgsql;
use Studoo\EduFramework\Core\Service\DatabaseService;

/**
 * Driver PostgreSQL de DatabaseService (DB_TYPE=pgsql)
 * Les tests de connexion nécessitent l'extension pdo_pgsql et un serveur PostgreSQL :
 * ils sont ignorés s'il est injoignable.
 * Serveur utilisé : EDU_TEST_PGSQL_HOST / EDU_TEST_PGSQL_PORT / EDU_TEST_PGSQL_USER /
 * EDU_TEST_PGSQL_PASSWORD / EDU_TEST_PGSQL_DB (127.0.0.1:5432, postgres, postgres, postgres par défaut)
 * Exemple : docker run -d --rm -p 5432:5432 -e POSTGRES_PASSWORD=postgres postgres:17
 */
class DatabasePgsqlTest extends TestCase
{
    /**
     * Variables d'environnement modifiées par les tests
     */
    private const KEYS = ['DB_TYPE', 'DB_HOST', 'DB_SOCKET', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'APP_ENV'];

    /**
     * Sauvegarde des variables d'environnement modifiées par les tests
     * @var array<string, mixed>
     */
    private array $backupEnv = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $_ENV) === true) {
                $this->backupEnv[$key] = $_ENV[$key];
            }
        }
        (new ConfigCore([]));
        // Connexion PDO native (pas de TraceablePDO du mode dev)
        $_ENV['APP_ENV'] = 'prod';
    }

    /**
     * Restaure les variables d'environnement
     * @return void
     */
    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($_ENV[$key]);
            if (array_key_exists($key, $this->backupEnv) === true) {
                $_ENV[$key] = $this->backupEnv[$key];
            }
        }
    }

    /**
     * @return void
     */
    public function testDsnAvecPort(): void
    {
        $_ENV['DB_HOST'] = 'db.local';
        $_ENV['DB_SOCKET'] = '5433';
        $_ENV['DB_NAME'] = 'app_db';

        $this->assertSame('pgsql:host=db.local;port=5433;dbname=app_db', DatabasePgsql::getDsn());
    }

    /**
     * Sans DB_SOCKET, le port par défaut de PostgreSQL (5432) est utilisé
     * @return void
     */
    public function testDsnSansPort(): void
    {
        $_ENV['DB_HOST'] = 'db.local';
        $_ENV['DB_SOCKET'] = '';
        $_ENV['DB_NAME'] = 'app_db';

        $this->assertSame('pgsql:host=db.local;dbname=app_db', DatabasePgsql::getDsn());
    }

    /**
     * DB_TYPE=pgsql est pris en charge : DatabaseService tente la connexion
     * (erreur PDO sur un port fermé) au lieu de lever ErrorDatabaseNotExistException
     * @return void
     */
    public function testLeTypePgsqlEstPrisEnCharge(): void
    {
        $_ENV['DB_TYPE'] = 'pgsql';
        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_SOCKET'] = '1';
        $_ENV['DB_USER'] = 'test';
        $_ENV['DB_PASSWORD'] = 'test';
        $_ENV['DB_NAME'] = 'test';

        $this->expectException(PDOException::class);
        new DatabaseService();
    }

    /**
     * Connexion à un vrai serveur PostgreSQL et aller-retour d'une requête préparée
     * @return void
     */
    public function testConnexionAUnServeurPostgresql(): void
    {
        if (in_array('pgsql', PDO::getAvailableDrivers(), true) === false) {
            $this->markTestSkipped('Extension pdo_pgsql absente');
        }

        $_ENV['DB_TYPE'] = 'pgsql';
        $_ENV['DB_HOST'] = getenv('EDU_TEST_PGSQL_HOST') ?: '127.0.0.1';
        $_ENV['DB_SOCKET'] = getenv('EDU_TEST_PGSQL_PORT') ?: '5432';
        $_ENV['DB_USER'] = getenv('EDU_TEST_PGSQL_USER') ?: 'postgres';
        $_ENV['DB_PASSWORD'] = getenv('EDU_TEST_PGSQL_PASSWORD') ?: 'postgres';
        $_ENV['DB_NAME'] = getenv('EDU_TEST_PGSQL_DB') ?: 'postgres';

        try {
            new DatabaseService();
        } catch (PDOException $exception) {
            $this->markTestSkipped('Serveur PostgreSQL de test injoignable : ' . $exception->getMessage());
        }

        $pdo = DatabaseService::getConnect();
        $this->assertSame('pgsql', $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $statement = $pdo->prepare('SELECT CAST(:valeur AS INTEGER) + 1 AS resultat');
        $statement->execute(['valeur' => 41]);
        $this->assertSame(42, $statement->fetch(PDO::FETCH_ASSOC)['resultat']);
    }
}
