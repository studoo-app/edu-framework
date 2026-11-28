<?php

namespace Core\Mongo;

use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Exception\ErrorMongoException;
use Studoo\EduFramework\Core\Mongo\MongoCollector;
use Studoo\EduFramework\Core\Mongo\MongoService;

/**
 * Configuration et prérequis de MongoService (sans serveur MongoDB)
 */
class MongoServiceTest extends TestCase
{
    /**
     * Variables d'environnement modifiées par les tests
     */
    private const KEYS = ['APP_ENV', 'MONGODB_URI', 'MONGODB_DB'];

    /**
     * Sauvegarde des variables d'environnement modifiées par les tests
     * @var array<string, mixed>
     */
    private array $backupEnv = [];

    /**
     * Retire les variables testées de l'environnement
     * @return void
     */
    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $_ENV) === true) {
                $this->backupEnv[$key] = $_ENV[$key];
            }
            unset($_ENV[$key]);
            putenv($key);
        }
        (new ConfigCore([]));
        MongoService::setClient(null);
        MongoCollector::reset();
    }

    /**
     * Restaure les variables d'environnement
     * @return void
     */
    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($_ENV[$key]);
        }
        foreach ($this->backupEnv as $key => $value) {
            $_ENV[$key] = $value;
        }
        MongoService::setClient(null);
        MongoCollector::reset();
    }

    /**
     * Sans MONGODB_URI : serveur local par défaut, base app_db, MongoDB non configuré
     * @return void
     */
    public function testConfigurationParDefaut(): void
    {
        $this->assertSame('mongodb://127.0.0.1:27017', MongoService::getUri());
        $this->assertSame('app_db', MongoService::getDatabaseName());
        $this->assertFalse(MongoService::isConfigured());
    }

    /**
     * Le nom de la base est lu dans le chemin de MONGODB_URI
     * @return void
     */
    public function testNomDeLaBaseDansMongodbUri(): void
    {
        $_ENV['MONGODB_URI'] = 'mongodb://user:secret@mongo:27017/ecole?authSource=admin';

        $this->assertSame('mongodb://user:secret@mongo:27017/ecole?authSource=admin', MongoService::getUri());
        $this->assertSame('ecole', MongoService::getDatabaseName());
        $this->assertTrue(MongoService::isConfigured());
        $this->assertSame('mongodb://***@mongo:27017/ecole?authSource=admin', MongoService::getMaskedUri());
    }

    /**
     * MONGODB_DB est prioritaire sur le nom de la base de MONGODB_URI
     * @return void
     */
    public function testMongodbDbPrioritaire(): void
    {
        $_ENV['MONGODB_URI'] = 'mongodb://mongo:27017/ecole';
        $_ENV['MONGODB_DB'] = 'villes_db';

        $this->assertSame('villes_db', MongoService::getDatabaseName());
    }

    /**
     * Extension mongodb absente (serveur local) : message qui oriente vers Docker
     * @return void
     */
    public function testMessageExtensionAbsente(): void
    {
        $message = MongoService::requirementError(false, true);

        $this->assertNotNull($message);
        $this->assertStringContainsString("l'extension PHP mongodb n'est pas installée", $message);
        $this->assertStringContainsString('php bin/edu start', $message);
        $this->assertStringContainsString('docker compose up -d', $message);
    }

    /**
     * Bibliothèque mongodb/mongodb absente : commande composer à lancer dans le conteneur
     * @return void
     */
    public function testMessageBibliothequeAbsente(): void
    {
        $message = MongoService::requirementError(true, false);

        $this->assertNotNull($message);
        $this->assertStringContainsString('docker compose exec frankenphp composer require mongodb/mongodb', $message);
    }

    /**
     * Extension et bibliothèque présentes : aucun message
     * @return void
     */
    public function testPrerequisPresents(): void
    {
        $this->assertNull(MongoService::requirementError(true, true));
    }

    /**
     * Sans l'extension mongodb, getClient() lève une ErrorMongoException explicite
     * (et non une erreur « Class not found »)
     * @return void
     */
    public function testClientSansExtension(): void
    {
        if (extension_loaded('mongodb') === true) {
            $this->markTestSkipped("L'extension mongodb est installée");
        }

        $this->expectException(ErrorMongoException::class);
        $this->expectExceptionMessage("l'extension PHP mongodb n'est pas installée");
        MongoService::getCollection('villes');
    }
}
