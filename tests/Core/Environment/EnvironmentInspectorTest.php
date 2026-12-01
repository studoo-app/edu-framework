<?php

namespace Core\Environment;

use PDO;
use ReflectionProperty;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\Debug\DebugEnvController;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Environment\EnvironmentInspector;
use Studoo\EduFramework\Core\Environment\ServiceProbe;
use Studoo\EduFramework\Core\Environment\Stack;
use Studoo\EduFramework\Core\Service\DatabaseService;

/**
 * Page Environnement (/_debug/env) : façade EnvironmentInspector, sondes réelles
 * des services (sans serveur : services injoignables) et rendu du contrôleur
 */
class EnvironmentInspectorTest extends EnvironmentTestCase
{
    /**
     * Contexte d'exécution, stacks dans l'ordre du schéma, extensions et paquets
     */
    public function testInspectorDescribesTheEnvironment(): void
    {
        $this->setEnv(['DB_HOST_STATUS' => 'false', 'CACHE_DRIVER' => 'none']);
        $inspector = new EnvironmentInspector($this->basePath, [], 'cli', $this->fakeProbe(['isDocker' => true]));

        self::assertSame('Docker', $inspector->runtime()['context']);
        self::assertSame(['web', 'php', 'database', 'cache', 'mongo', 'mail', 'logs'], array_keys($inspector->stacks()));
        self::assertArrayHasKey('Core', $inspector->extensions());
        self::assertArrayHasKey('twig/twig', $inspector->packages());

        file_put_contents($this->basePath . '.env', "EDU_TEST_ENV_HOST=1\n");
        putenv('EDU_TEST_ENV_HOST=2');
        $variables = $inspector->variables()[0]['variables'][0];
        self::assertSame('Docker (compose.yaml)', $variables['sourceLabel']);
    }

    /**
     * Sondes réelles : serveur SMTP et API Mailpit injoignables, versions locales
     */
    public function testRealProbesWithoutServers(): void
    {
        $probe = new ServiceProbe();

        // Port 1 : aucun service n'y écoute, la connexion est refusée sans avertissement PHP
        self::assertNull($probe->smtpBanner('127.0.0.1', 1));
        self::assertSame('', $probe->mailpitVersion('127.0.0.1', '1'));
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $probe->sqliteVersion());
        self::assertIsString($probe->frankenphpVersion());
        self::assertIsBool($probe->isDocker());
        self::assertTrue($probe->mongoRequirementError() === null || is_string($probe->mongoRequirementError()));
    }

    /**
     * Version de la base de données lue sur la connexion PDO de DatabaseService
     */
    public function testRealDatabaseProbe(): void
    {
        $property = new ReflectionProperty(DatabaseService::class, 'dbConnect');
        $previous = $property->isInitialized() ? $property->getValue() : null;
        $property->setValue(null, new PDO('sqlite::memory:'));

        try {
            $version = (new ServiceProbe())->databaseVersion();
            self::assertSame('sqlite', $version['driver']);
            self::assertMatchesRegularExpression('/^\d+\.\d+/', $version['server']);
        } finally {
            if ($previous !== null) {
                $property->setValue(null, $previous);
            }
        }
    }

    /**
     * Sans serveur Redis, la sonde lève une exception : la stack du cache est "injoignable"
     */
    public function testRealRedisProbeWithoutServer(): void
    {
        $this->setEnv(['CACHE_DRIVER' => 'file']);
        \Studoo\EduFramework\Core\Cache\CacheService::setCache(null);

        try {
            (new ServiceProbe())->redisVersion();
            self::fail('Une exception est attendue : le cache n\'utilise pas Redis');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('CACHE_DRIVER=redis', $exception->getMessage());
        } finally {
            \Studoo\EduFramework\Core\Cache\CacheService::setCache(null);
        }
    }

    /**
     * Le contrôleur affiche la page sans les secrets et sans la barre de debug
     */
    public function testControllerRendersThePageWithoutSecrets(): void
    {
        file_put_contents($this->basePath . '.env', "EDU_TEST_ENV_PASSWORD=studoo-secret\n");
        ConfigCore::loadEnv($this->basePath);
        $this->setEnv(['DB_HOST_STATUS' => 'false', 'APP_ENV' => 'dev']);
        ConfigCore::setRequest(new Request('/_debug/env', 'GET'));

        $html = (string) (new DebugEnvController())->execute(new Request('/_debug/env', 'GET'));

        self::assertStringContainsString('Schéma des stacks', $html);
        self::assertStringContainsString('id="var-EDU_TEST_ENV_PASSWORD"', $html);
        self::assertStringNotContainsString('studoo-secret', $html);
        self::assertStringContainsString('class="node ' . Stack::OK, $html);
        // Page de la barre de debug : la barre n'y est pas injectée
        self::assertStringNotContainsString('id="edu-tb"', $html);
    }
}
