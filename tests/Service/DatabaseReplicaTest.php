<?php

namespace Service;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Service\DatabasePgsql;
use Studoo\EduFramework\Core\Service\DatabaseServer;
use Studoo\EduFramework\Core\Service\DatabaseReplicaInterface;
use Studoo\EduFramework\Core\Service\DatabaseService;

/**
 * Connexion de lecture (slave) de DatabaseService
 */
class DatabaseReplicaTest extends TestCase
{
    private const KEYS = [
        'DB_TYPE', 'DB_HOST', 'DB_SOCKET', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'APP_ENV',
        'DB_SLAVE_HOST', 'DB_SLAVE_SOCKET', 'DB_SLAVE_USER', 'DB_SLAVE_PASSWORD', 'DB_SLAVE_NAME',
    ];

    /** @var array<string, mixed> */
    private array $env = [];

    private string $errorLog = '';

    /**
     * Sauvegarde l'environnement et réinitialise l'état statique de DatabaseService
     */
    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            $this->env[$key] = $_ENV[$key] ?? null;
            unset($_ENV[$key]);
        }
        (new ConfigCore([]));
        $this->errorLog = (string) ini_set('error_log', sys_get_temp_dir() . '/edu_replica_test.log');
        $this->setStatic('dbReadConnect', null);
        $this->setStatic('dbReplica', null);
    }

    /**
     * Restaure l'environnement et l'état statique de DatabaseService
     */
    protected function tearDown(): void
    {
        foreach ($this->env as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        ini_set('error_log', $this->errorLog);
        $this->setStatic('dbReadConnect', null);
        $this->setStatic('dbReplica', null);
    }

    /**
     * Une variable DB_SLAVE_* absente ou vide reprend la valeur du master
     */
    public function testSlaveInheritsMasterValues(): void
    {
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_NAME'] = 'app_db';
        $_ENV['DB_SLAVE_USER'] = 'reader';
        $_ENV['DB_SLAVE_NAME'] = '';

        $slave = DatabaseServer::slave();
        $this->assertSame('reader', $slave->user);
        $this->assertSame('app_db', $slave->name);
        $this->assertSame('root', DatabaseServer::master()->user);
        $this->assertFalse(DatabaseServer::hasSlave());

        $_ENV['DB_SLAVE_HOST'] = 'db-slave';
        $this->assertTrue(DatabaseServer::hasSlave());
    }

    /**
     * Les DSN du slave reprennent les valeurs du master quand DB_SLAVE_* est vide
     */
    public function testSlaveDsn(): void
    {
        $_ENV['DB_HOST'] = 'master';
        $_ENV['DB_SOCKET'] = '5432';
        $_ENV['DB_NAME'] = 'app_db';
        $_ENV['DB_SLAVE_HOST'] = 'slave';

        $this->assertSame('pgsql:host=master;port=5432;dbname=app_db', DatabasePgsql::getDsn());
        $this->assertSame('pgsql:host=slave;port=5432;dbname=app_db', DatabaseServer::slave()->pgsqlDsn());
        $this->assertSame('mysql:host=slave;port=5432;dbname=app_db', DatabaseServer::slave()->mysqlDsn());
    }

    /**
     * Sans slave, la lecture utilise la connexion existante (rétrocompatibilité)
     */
    public function testReadConnectWithoutSlaveIsMaster(): void
    {
        $master = new PDO('sqlite::memory:');
        $this->setStatic('dbConnect', $master);

        $this->assertSame($master, DatabaseService::getReadConnect());
    }

    /**
     * Le slave est ouvert une seule fois, et le master est utilisé pendant une transaction
     */
    public function testReadConnectUsesSlaveOnceExceptInTransaction(): void
    {
        $master = new PDO('sqlite::memory:');
        $slave = new PDO('sqlite::memory:');
        $replica = $this->createMock(DatabaseReplicaInterface::class);
        $replica->expects($this->once())->method('getReadManager')->willReturn($slave);
        $this->setStatic('dbConnect', $master);
        $this->setStatic('dbReplica', $replica);

        $this->assertSame($master, DatabaseService::getConnect());
        $this->assertSame($slave, DatabaseService::getReadConnect());
        $this->assertSame($slave, DatabaseService::getReadConnect());

        $master->beginTransaction();
        $this->assertSame($master, DatabaseService::getReadConnect());
        $master->rollBack();
        $this->assertSame($slave, DatabaseService::getReadConnect());
    }

    /**
     * Slave injoignable : repli sur le master, avec une seule tentative de connexion
     */
    public function testUnreachableSlaveFallsBackToMaster(): void
    {
        $master = new PDO('sqlite::memory:');
        $replica = $this->createMock(DatabaseReplicaInterface::class);
        $replica->expects($this->once())->method('getReadManager')->willThrowException(new PDOException('down'));
        $this->setStatic('dbConnect', $master);
        $this->setStatic('dbReplica', $replica);

        $this->assertSame($master, DatabaseService::getReadConnect());
        $this->assertSame($master, DatabaseService::getReadConnect());
    }

    /**
     * SQLite n'a pas de réplication : DB_SLAVE_HOST est ignorée
     */
    public function testSqliteIgnoresSlave(): void
    {
        $path = sys_get_temp_dir() . '/edu_replica_' . uniqid() . '/';
        (new ConfigCore(['sqlite_path' => $path]));
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_NAME'] = 'app';
        $_ENV['DB_SLAVE_HOST'] = 'db-slave';

        new DatabaseService();
        $this->assertSame(DatabaseService::getConnect(), DatabaseService::getReadConnect());

        unlink($path . 'app.sqlite');
        rmdir($path);
    }

    /**
     * Modifie une propriété statique privée de DatabaseService
     */
    private function setStatic(string $name, mixed $value): void
    {
        (new ReflectionProperty(DatabaseService::class, $name))->setValue(null, $value);
    }
}
