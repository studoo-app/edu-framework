<?php

namespace Core\Environment;

use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Environment\EnvFileParser;
use Studoo\EduFramework\Core\Environment\EnvironmentVariables;
use Studoo\EduFramework\Core\Environment\SecretMasker;

/**
 * Variables d'environnement de la page /_debug/env : lecture des fichiers .env
 * (groupes, descriptions), source de chaque variable et masquage des secrets
 */
class EnvironmentVariablesTest extends EnvironmentTestCase
{
    /**
     * Groupes "## << Config ...", descriptions "## ..." et variables commentées (optionnelles)
     */
    public function testParseReadsGroupsDescriptionsAndCommentedKeys(): void
    {
        $parsed = EnvFileParser::parse(<<<'ENV'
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

    /**
     * Un fichier .env mal formé ne bloque pas la page : seules les métadonnées sont lues
     */
    public function testParseIgnoresValuesOfInvalidFile(): void
    {
        $parsed = EnvFileParser::parse("BROKEN=\"non fermé\nOK=1\n");

        self::assertSame([], $parsed['values']);
        self::assertArrayHasKey('BROKEN', $parsed['meta']);
    }

    /**
     * Mots de passe, clés, jetons et mot de passe d'une URL ne sont jamais affichés
     */
    public function testSecretsAreNeverDisplayed(): void
    {
        self::assertTrue(SecretMasker::isSecret('DB_PASSWORD'));
        self::assertTrue(SecretMasker::isSecret('APP_SECRET'));
        self::assertTrue(SecretMasker::isSecret('STRIPE_API_KEY'));
        self::assertTrue(SecretMasker::isSecret('GITHUB_TOKEN'));
        self::assertFalse(SecretMasker::isSecret('EDU_PROFILER_KEEP'));
        self::assertFalse(SecretMasker::isSecret('MONGODB_URI'));
        self::assertFalse(SecretMasker::isSecret('BYPASS_CACHE'));

        self::assertSame(SecretMasker::MASK, SecretMasker::mask('DB_PASSWORD', 'studoo'));
        // Un secret vide reste vide : on voit qu'il n'est pas renseigné
        self::assertSame('', SecretMasker::mask('REDIS_PASSWORD', ''));
        // Mot de passe d'une URL masqué, utilisateur et hôte conservés
        self::assertSame(
            'mysql://root:' . SecretMasker::MASK . '@db:3306/app',
            SecretMasker::mask('DATABASE_URL', 'mysql://root:s3cr#t@db:3306/app')
        );
        self::assertSame('smtp://localhost:1025', SecretMasker::mask('MAILER_DSN', 'smtp://localhost:1025'));
    }

    /**
     * Source de chaque variable (processus > .env.local > .env) et valeurs remplacées
     */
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
        file_put_contents($this->basePath . '.env.local', "EDU_TEST_ENV_LOCAL=from-local\nEDU_TEST_ENV_EXTRA=1\n");
        // Variable passée par Docker (compose.yaml) : prioritaire sur les fichiers
        putenv('EDU_TEST_ENV_HOST=database');
        ConfigCore::loadEnv($this->basePath);

        $groups = (new EnvironmentVariables($this->basePath, 'Docker (compose.yaml)'))->all();
        $variables = array_column($groups[0]['variables'], null, 'key');

        self::assertSame('Test', $groups[0]['name']);

        self::assertSame('database', $variables['EDU_TEST_ENV_HOST']['value']);
        self::assertSame('process', $variables['EDU_TEST_ENV_HOST']['source']);
        self::assertSame('Docker (compose.yaml)', $variables['EDU_TEST_ENV_HOST']['sourceLabel']);
        self::assertSame(['.env' => '127.0.0.1'], $variables['EDU_TEST_ENV_HOST']['overridden']);
        self::assertSame('Hôte du serveur de test', $variables['EDU_TEST_ENV_HOST']['description']);

        self::assertSame('from-local', $variables['EDU_TEST_ENV_LOCAL']['value']);
        self::assertSame('env.local', $variables['EDU_TEST_ENV_LOCAL']['source']);
        self::assertSame(['.env' => 'from-env'], $variables['EDU_TEST_ENV_LOCAL']['overridden']);

        self::assertSame(SecretMasker::MASK, $variables['EDU_TEST_ENV_PASSWORD']['value']);
        self::assertTrue($variables['EDU_TEST_ENV_PASSWORD']['secret']);
        self::assertSame('env', $variables['EDU_TEST_ENV_PASSWORD']['source']);

        self::assertNull($variables['EDU_TEST_ENV_MISSING']['value']);
        self::assertSame('missing', $variables['EDU_TEST_ENV_MISSING']['source']);
        self::assertSame('Non définie', $variables['EDU_TEST_ENV_MISSING']['sourceLabel']);

        // Variable hors d'un bloc du .env.example : groupe "Autres"
        self::assertSame('Autres', $groups[1]['name']);
        self::assertSame('EDU_TEST_ENV_EXTRA', $groups[1]['variables'][0]['key']);
        unset($_ENV['EDU_TEST_ENV_EXTRA']);
    }

    /**
     * Variable déduite de DATABASE_URL ou de REDIS_URL, et variable connue passée uniquement par le processus
     */
    public function testDerivedAndProcessOnlyVariables(): void
    {
        file_put_contents($this->basePath . '.env', "DB_TYPE=mysql\nREDIS_PORT=6379\n");
        $this->setEnv(['DB_TYPE' => 'mysql', 'DB_HOST' => 'db.example', 'REDIS_PORT' => '6379', 'REDIS_HOST' => 'cache']);
        putenv('SERVER_NAME=localhost');
        file_put_contents($this->basePath . '.env.example', "DB_HOST=\nREDIS_HOST=\n");

        $variables = [];
        foreach ((new EnvironmentVariables($this->basePath, 'Environnement du processus'))->all() as $group) {
            $variables += array_column($group['variables'], null, 'key');
        }

        self::assertSame('Déduite de DATABASE_URL', $variables['DB_HOST']['sourceLabel']);
        self::assertSame('Déduite de REDIS_URL', $variables['REDIS_HOST']['sourceLabel']);
        self::assertSame('process', $variables['SERVER_NAME']['source']);
        self::assertSame('Environnement du processus', $variables['SERVER_NAME']['sourceLabel']);
    }
}
