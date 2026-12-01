<?php

namespace Core\Environment;

use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\Debug\DebugEnvController;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Environment\EnvironmentInspector;

/**
 * Page Environnement de la barre de debug (/_debug/env) : lecture des fichiers .env
 * (groupes, descriptions), source de chaque variable, masquage des secrets et état des stacks
 */
class EnvironmentInspectorTest extends TestCase
{
    /** Variables modifiées par les tests (restaurées après chaque test) */
    private const KEYS = [
        'EDU_TEST_ENV_HOST', 'EDU_TEST_ENV_PASSWORD', 'EDU_TEST_ENV_LOCAL', 'EDU_TEST_ENV_MISSING',
        'DB_HOST_STATUS', 'CACHE_DRIVER', 'MONGODB_URI', 'MAILER_DSN', 'APP_ENV',
    ];

    /** @var array<string, mixed> */
    private array $backupEnv = [];

    private string $basePath;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir() . '/edu-framework-test-env-page-' . uniqid() . '/';
        mkdir($this->basePath, 0700);
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $_ENV) === true) {
                $this->backupEnv[$key] = $_ENV[$key];
            }
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        new ConfigCore(['base_path' => $this->basePath]);
    }

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        foreach ($this->backupEnv as $key => $value) {
            $_ENV[$key] = $value;
        }
        foreach (['.env', '.env.local', '.env.example'] as $file) {
            if (is_file($this->basePath . $file)) {
                unlink($this->basePath . $file);
            }
        }
        rmdir($this->basePath);
    }

    public function testParseEnvFileReadsGroupsDescriptionsAndCommentedKeys(): void
    {
        $parsed = EnvironmentInspector::parseEnvFile(<<<'ENV'
            #   ____  _
            ## << Config Database
            ## Type de base de données
            ## (mysql, pgsql)
            DB_TYPE=mysql

            DB_NAME="app db"
            ## >> Config Database

            ## << Config Cache
            ## Alternative au format URL
            # REDIS_URL=redis://127.0.0.1:6379/0
            ## >> Config Cache
            OTHER=1
            ENV);

        self::assertSame(['DB_TYPE' => 'mysql', 'DB_NAME' => 'app db', 'OTHER' => '1'], $parsed['values']);
        self::assertSame('Database', $parsed['meta']['DB_TYPE']['group']);
        self::assertSame("Type de base de données\n(mysql, pgsql)", $parsed['meta']['DB_TYPE']['description']);
        // Une ligne vide sépare la description de la variable suivante
        self::assertSame('', $parsed['meta']['DB_NAME']['description']);
        // Variable optionnelle documentée en commentaire : décrite, sans valeur
        self::assertSame('Cache', $parsed['meta']['REDIS_URL']['group']);
        self::assertSame('Alternative au format URL', $parsed['meta']['REDIS_URL']['description']);
        self::assertArrayNotHasKey('REDIS_URL', $parsed['values']);
        // Hors d'un bloc "## << Config ..." : pas de groupe
        self::assertSame('', $parsed['meta']['OTHER']['group']);
    }

    public function testSecretsAreNeverDisplayed(): void
    {
        self::assertTrue(EnvironmentInspector::isSecret('DB_PASSWORD'));
        self::assertTrue(EnvironmentInspector::isSecret('APP_SECRET'));
        self::assertTrue(EnvironmentInspector::isSecret('STRIPE_API_KEY'));
        self::assertTrue(EnvironmentInspector::isSecret('GITHUB_TOKEN'));
        self::assertFalse(EnvironmentInspector::isSecret('EDU_PROFILER_KEEP'));
        self::assertFalse(EnvironmentInspector::isSecret('MONGODB_URI'));
        self::assertFalse(EnvironmentInspector::isSecret('BYPASS_CACHE'));

        self::assertSame(EnvironmentInspector::MASK, EnvironmentInspector::maskValue('DB_PASSWORD', 'studoo'));
        // Un secret vide reste vide : on voit qu'il n'est pas renseigné
        self::assertSame('', EnvironmentInspector::maskValue('REDIS_PASSWORD', ''));
        // Mot de passe d'une URL masqué, utilisateur et hôte conservés
        self::assertSame(
            'mysql://root:' . EnvironmentInspector::MASK . '@db:3306/app',
            EnvironmentInspector::maskValue('DATABASE_URL', 'mysql://root:s3cr#t@db:3306/app')
        );
        self::assertSame('smtp://localhost:1025', EnvironmentInspector::maskValue('MAILER_DSN', 'smtp://localhost:1025'));
    }

    public function testShortVersion(): void
    {
        self::assertSame('11.4.2', EnvironmentInspector::shortVersion('5.5.5-11.4.2-MariaDB-ubu2404'));
        self::assertSame('8.4.26', EnvironmentInspector::shortVersion('mysqlnd 8.4.26'));
        self::assertSame('3.54.1', EnvironmentInspector::shortVersion('3.54.1'));
    }

    public function testVariablesGiveSourceAndOverriddenValues(): void
    {
        file_put_contents($this->basePath . '.env.example', implode("\n", [
            '## << Config Test',
            '## Hôte du serveur de test',
            'EDU_TEST_ENV_HOST=127.0.0.1',
            'EDU_TEST_ENV_PASSWORD=',
            'EDU_TEST_ENV_LOCAL=',
            'EDU_TEST_ENV_MISSING=',
            '## >> Config Test',
        ]));
        file_put_contents($this->basePath . '.env', "EDU_TEST_ENV_HOST=127.0.0.1\nEDU_TEST_ENV_PASSWORD=studoo\nEDU_TEST_ENV_LOCAL=from-env\n");
        file_put_contents($this->basePath . '.env.local', "EDU_TEST_ENV_LOCAL=from-local\n");
        // Variable passée par Docker (compose.yaml) : prioritaire sur les fichiers
        putenv('EDU_TEST_ENV_HOST=database');
        ConfigCore::loadEnv($this->basePath);

        $groups = (new EnvironmentInspector($this->basePath))->variables();
        $variables = array_column($groups[0]['variables'], null, 'key');

        self::assertSame('Test', $groups[0]['name']);

        self::assertSame('database', $variables['EDU_TEST_ENV_HOST']['value']);
        self::assertSame('process', $variables['EDU_TEST_ENV_HOST']['source']);
        self::assertSame(['.env' => '127.0.0.1'], $variables['EDU_TEST_ENV_HOST']['overridden']);
        self::assertSame('Hôte du serveur de test', $variables['EDU_TEST_ENV_HOST']['description']);

        self::assertSame('from-local', $variables['EDU_TEST_ENV_LOCAL']['value']);
        self::assertSame('env.local', $variables['EDU_TEST_ENV_LOCAL']['source']);
        self::assertSame(['.env' => 'from-env'], $variables['EDU_TEST_ENV_LOCAL']['overridden']);

        self::assertSame(EnvironmentInspector::MASK, $variables['EDU_TEST_ENV_PASSWORD']['value']);
        self::assertSame('env', $variables['EDU_TEST_ENV_PASSWORD']['source']);

        self::assertNull($variables['EDU_TEST_ENV_MISSING']['value']);
        self::assertSame('missing', $variables['EDU_TEST_ENV_MISSING']['source']);
    }

    public function testStacksNotUsedAreOff(): void
    {
        $_ENV['DB_HOST_STATUS'] = 'false';
        $_ENV['CACHE_DRIVER'] = 'none';

        $stacks = (new EnvironmentInspector($this->basePath))->stacks();

        self::assertSame(['web', 'php', 'database', 'cache', 'mongo', 'mail', 'logs'], array_keys($stacks));
        self::assertSame(EnvironmentInspector::STATUS_OFF, $stacks['database']['status']);
        self::assertSame(EnvironmentInspector::STATUS_OFF, $stacks['cache']['status']);
        self::assertSame(EnvironmentInspector::STATUS_OFF, $stacks['mongo']['status']);
        self::assertSame(EnvironmentInspector::STATUS_OFF, $stacks['mail']['status']);
        self::assertSame(EnvironmentInspector::STATUS_OK, $stacks['php']['status']);
        self::assertSame(PHP_VERSION, $stacks['php']['version']);
    }

    public function testFileCacheIsActive(): void
    {
        $_ENV['CACHE_DRIVER'] = 'file';

        $cache = (new EnvironmentInspector($this->basePath))->stacks()['cache'];

        self::assertSame(EnvironmentInspector::STATUS_OK, $cache['status']);
        self::assertSame('Fichiers', $cache['product']);
        self::assertSame('edu:', $cache['details']['Préfixe des clés']);
    }

    public function testControllerRendersThePageWithoutSecrets(): void
    {
        file_put_contents($this->basePath . '.env', "EDU_TEST_ENV_PASSWORD=studoo-secret\n");
        ConfigCore::loadEnv($this->basePath);
        $_ENV['DB_HOST_STATUS'] = 'false';
        $_ENV['APP_ENV'] = 'dev';
        ConfigCore::setRequest(new Request('/_debug/env', 'GET'));

        $html = (string) (new DebugEnvController())->execute(new Request('/_debug/env', 'GET'));

        self::assertStringContainsString('Schéma des stacks', $html);
        self::assertStringContainsString('id="var-EDU_TEST_ENV_PASSWORD"', $html);
        self::assertStringNotContainsString('studoo-secret', $html);
        // Page de la barre de debug : la barre n'y est pas injectée
        self::assertStringNotContainsString('id="edu-tb"', $html);
    }
}
