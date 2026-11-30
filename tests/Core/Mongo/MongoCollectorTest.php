<?php

namespace Core\Mongo;

use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\Mongo\MongoCollector;

/**
 * Collecteur des commandes MongoDB de la barre de debug
 */
class MongoCollectorTest extends TestCase
{
    /**
     * Vide le collecteur avant chaque test
     * @return void
     */
    protected function setUp(): void
    {
        MongoCollector::reset();
    }

    /**
     * Vide le collecteur après chaque test
     * @return void
     */
    protected function tearDown(): void
    {
        MongoCollector::reset();
    }

    /**
     * Les commandes sont gardées dans l'ordre, avec leur détail
     * @return void
     */
    public function testCollecte(): void
    {
        MongoCollector::collect('find', 'villes', '{"nom":"Paris"}', 1.25, 1);
        MongoCollector::collect('insert', 'villes', '2 document(s)', 0.5, 2);

        $commands = MongoCollector::all();
        $this->assertCount(2, $commands);
        $this->assertSame('find', $commands[0]['command']);
        $this->assertSame('villes', $commands[0]['collection']);
        $this->assertSame('{"nom":"Paris"}', $commands[0]['filter']);
        $this->assertNull($commands[0]['error']);
    }

    /**
     * Synthèse : nombre de commandes, de documents et d'erreurs, temps cumulé
     * @return void
     */
    public function testStatistiques(): void
    {
        MongoCollector::collect('find', 'villes', '{}', 1.111, 3);
        MongoCollector::collect('insert', 'villes', '1 document(s)', 2.222, 1);
        MongoCollector::collect('update', 'villes', '[{"nom":"Lyon"}]', 0.5, 0, 'E11000 duplicate key error');

        $this->assertSame(
            ['commands' => 3, 'documents' => 4, 'errors' => 1, 'duration_ms' => 3.83],
            MongoCollector::stats()
        );
    }

    /**
     * reset() vide le collecteur (une requête en mode worker ne voit pas les commandes de la précédente)
     * @return void
     */
    public function testReset(): void
    {
        MongoCollector::collect('find', 'villes', '{}', 1.0, 1);
        MongoCollector::reset();

        $this->assertSame([], MongoCollector::all());
        $this->assertSame(0, MongoCollector::stats()['commands']);
    }
}
