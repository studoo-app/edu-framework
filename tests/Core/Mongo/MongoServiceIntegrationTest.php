<?php

namespace Core\Mongo;

use MongoDB\Driver\Exception\BulkWriteException;
use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Mongo\MongoCollector;
use Studoo\EduFramework\Core\Mongo\MongoService;

/**
 * MongoService avec un vrai serveur MongoDB (extension mongodb et bibliothèque mongodb/mongodb requises).
 * Serveur utilisé : EDU_TEST_MONGODB_URI (mongodb://127.0.0.1:27017 par défaut).
 * Les tests sont ignorés si les prérequis sont absents ou si le serveur est injoignable.
 */
class MongoServiceIntegrationTest extends TestCase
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
     * Configure MongoService sur une base de test isolée, en mode dev (collecteur actif)
     * @return void
     */
    protected function setUp(): void
    {
        $requirementError = MongoService::requirementError();
        if ($requirementError !== null) {
            $this->markTestSkipped($requirementError);
        }

        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $_ENV) === true) {
                $this->backupEnv[$key] = $_ENV[$key];
            }
        }
        (new ConfigCore([]));
        $uri = getenv('EDU_TEST_MONGODB_URI');
        $_ENV['MONGODB_URI'] = is_string($uri) === true && $uri !== '' ? $uri : 'mongodb://127.0.0.1:27017';
        $_ENV['MONGODB_DB'] = 'edu_test_' . bin2hex(random_bytes(4));
        $_ENV['APP_ENV'] = 'dev';
        MongoService::setClient(null);
        MongoCollector::reset();

        try {
            MongoService::getDatabase()->command(['ping' => 1]);
        } catch (\Throwable $exception) {
            $this->tearDown();
            $this->markTestSkipped('Serveur MongoDB de test injoignable : ' . $exception->getMessage());
        }
        MongoCollector::reset();
    }

    /**
     * Supprime la base de test et restaure l'environnement
     * @return void
     */
    protected function tearDown(): void
    {
        if (str_starts_with((string) ($_ENV['MONGODB_DB'] ?? ''), 'edu_test_') === true) {
            try {
                MongoService::getDatabase()->drop();
            } catch (\Throwable) {
                // Serveur injoignable : rien à supprimer
            }
        }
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
     * Un document enregistré est relu avec ses données imbriquées
     * @return void
     */
    public function testEnregistrementEtLecture(): void
    {
        $villes = MongoService::getCollection('villes');
        $villes->insertOne([
            'nom' => 'Paris',
            'codePostal' => '75000',
            'departement' => ['code' => '75', 'nom' => 'Paris'],
        ]);

        $paris = $villes->findOne(['nom' => 'Paris']);

        $this->assertNotNull($paris);
        $this->assertSame('75000', $paris['codePostal']);
        $this->assertSame('75', $paris['departement']['code']);
    }

    /**
     * En mode dev, chaque commande est collectée pour la barre de debug
     * (commande, collection, filtre, nombre de documents)
     * @return void
     */
    public function testCommandesCollecteesEnModeDev(): void
    {
        $villes = MongoService::getCollection('villes');
        $villes->insertMany([['nom' => 'Paris'], ['nom' => 'Lyon']]);
        $villes->find(['nom' => 'Lyon'])->toArray();

        $commands = MongoCollector::all();
        $this->assertCount(2, $commands);
        $this->assertSame(['insert', 'villes', '2 document(s)', 2], [
            $commands[0]['command'], $commands[0]['collection'], $commands[0]['filter'], $commands[0]['documents'],
        ]);
        $this->assertSame(['find', 'villes', '{"nom":"Lyon"}', 1], [
            $commands[1]['command'], $commands[1]['collection'], $commands[1]['filter'], $commands[1]['documents'],
        ]);
        $this->assertGreaterThan(0, $commands[1]['duration_ms']);
    }

    /**
     * Une écriture refusée (doublon sur un index unique) est collectée avec son erreur
     * @return void
     */
    public function testErreurCollectee(): void
    {
        $villes = MongoService::getCollection('villes');
        $villes->createIndex(['nom' => 1], ['unique' => true]);
        $villes->insertOne(['nom' => 'Paris']);
        MongoCollector::reset();

        try {
            $villes->insertOne(['nom' => 'Paris']);
            $this->fail('Le doublon aurait dû être refusé');
        } catch (BulkWriteException) {
            // Erreur attendue
        }

        $stats = MongoCollector::stats();
        $this->assertSame(1, $stats['commands']);
        $this->assertSame(1, $stats['errors']);
        $this->assertSame(0, MongoCollector::all()[0]['documents']);
        $this->assertStringContainsString('E11000', (string) MongoCollector::all()[0]['error']);
    }

    /**
     * Hors mode dev, aucune commande n'est collectée
     * @return void
     */
    public function testAucuneCollecteEnProduction(): void
    {
        $_ENV['APP_ENV'] = 'prod';
        MongoService::setClient(null);

        MongoService::getCollection('villes')->insertOne(['nom' => 'Paris']);

        $this->assertSame([], MongoCollector::all());
    }
}
