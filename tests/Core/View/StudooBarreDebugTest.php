<?php

namespace Core\View;

use Core\Profiler\FakeProfilerDriver;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Studoo\EduFramework\Core\Cache\CacheCollector;
use Studoo\EduFramework\Core\Cache\CacheService;
use Studoo\EduFramework\Core\Cache\NullCache;
use Studoo\EduFramework\Core\Cache\TraceableCache;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Logs\HttpRequestLogger;
use Studoo\EduFramework\Core\Mongo\MongoCollector;
use Studoo\EduFramework\Core\Profiler\CodeProfiler;
use Studoo\EduFramework\Core\View\studooBarreDebug;

/**
 * Tests de la barre de debug : affichage de la méthode, de la route et du contrôleur,
 * échappement des valeurs, bloc DEV avec les services de développement
 */
class StudooBarreDebugTest extends TestCase
{
    /**
     * Sauvegarde des variables d'environnement modifiées par un test
     * (une valeur null signifie que la variable était absente de $_ENV)
     * @var array<string, string|null>
     */
    private array $envBackup = [];

    /**
     * Initialise la configuration du framework avant chaque test
     */
    protected function setUp(): void
    {
        new ConfigCore([]);
    }

    /**
     * Réinitialise l'identifiant de requête statique et restaure $_ENV après chaque test
     */
    protected function tearDown(): void
    {
        // Réinitialisation de l'identifiant de requête statique entre les tests
        (new ReflectionProperty(HttpRequestLogger::class, 'currentLogId'))->setValue(null, null);
        // Réinitialisation du profiler de code (driver factice, cookie du bouton Code)
        CodeProfiler::reset();
        CodeProfiler::setDriver(null);
        // Réinitialisation du cache applicatif et de ses opérations collectées
        CacheCollector::reset();
        CacheService::setCache(null);
        MongoCollector::reset();
        unset($_COOKIE[CodeProfiler::COOKIE]);
        // Restauration des variables d'environnement modifiées par les tests
        foreach ($this->envBackup as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        $this->envBackup = [];
    }

    /**
     * Modifie des variables d'environnement pour un test
     * (une valeur null retire la variable de $_ENV)
     * @param array<string, string|null> $values
     */
    private function setEnv(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->envBackup[$key] = $_ENV[$key] ?? null;
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    /**
     * Vérifie que la barre affiche la route, le contrôleur et la version de PHP
     */
    public function testToolbarDisplaysMethodRouteAndController(): void
    {
        ConfigCore::setRequest((new Request('/users/12', 'GET'))->setHander('App\\Controller\\UserController'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('id="edu-tb"', $html);
        $this->assertStringContainsString('/users/12', $html);
        $this->assertStringContainsString('App\\Controller\\UserController', $html);
        // Le panneau "Environnement" affiche la version de PHP (clé => valeur)
        $this->assertStringContainsString('<span>PHP</span><em>' . PHP_VERSION . '</em>', $html);
    }

    /**
     * Vérifie que la route est échappée (pas d'injection HTML)
     */
    public function testToolbarEscapesTheRoute(): void
    {
        ConfigCore::setRequest(new Request('/<script>alert(1)</script>', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    /**
     * Vérifie que la barre s'affiche sans contrôleur
     */
    public function testToolbarWithoutControllerDoesNotFail(): void
    {
        ConfigCore::setRequest(new Request('/', 'GET'));

        $this->assertStringContainsString('aucun', (new studooBarreDebug())->generateBarDebug());
    }

    /**
     * Vérifie que le bloc DEV affiche le token de la requête journalisée
     * avec un lien vers le profiler
     */
    public function testDevToolBlockShowsTheRequestTokenWhenAvailable(): void
    {
        ConfigCore::setRequest(new Request('/', 'GET'));
        // Simulation d'une requête journalisée : identifiant réservé par HttpRequestLogger
        (new ReflectionProperty(HttpRequestLogger::class, 'currentLogId'))->setValue(null, 131);

        $html = (new studooBarreDebug())->generateBarDebug();

        // Le bloc fait le lien vers le descriptif de la requête dans le profiler
        $this->assertStringContainsString('/_debug/profiler#request/131', $html);
        $this->assertStringContainsString('<span>Token</span><em>#131</em>', $html);
        // Même icône que l'entrée "Requête" du profiler
        $this->assertStringContainsString('<span class="edu-tb-ico">&#9881;</span>', $html);
    }

    /**
     * Vérifie que le bloc DEV renvoie à la liste des requêtes du profiler
     * quand aucun token n'est disponible
     */
    public function testDevToolBlockFallsBackToTheRequestListWithoutToken(): void
    {
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('/_debug/profiler#logs', $html);
        $this->assertStringNotContainsString('#request/', $html);
    }

    /**
     * Issue #76 : les styles globaux de la page hôte (ex: a { margin-top: 1.5rem; })
     * ne doivent pas casser l'affichage de la barre de debug, dont certains blocs sont des <a>.
     */
    public function testToolbarCssResetsHostPageAnchorStyles(): void
    {
        ConfigCore::setRequest(new Request('/', 'GET'));

        $css = (new studooBarreDebug())->generateCssGlobal();

        $this->assertStringContainsString('#edu-tb a, #edu-tb button {', $css);
        $this->assertStringContainsString('margin: 0;', $css);
        $this->assertStringContainsString('display: block;', $css);
        $this->assertStringContainsString('background: none;', $css);
    }

    /**
     * Le panneau du bloc DEV liste les services de développement avec les valeurs
     * par défaut du compose.yaml quand les variables d'environnement sont absentes.
     */
    public function testDevBlockListsTheDevelopmentServicesWithDefaultPorts(): void
    {
        $this->setEnv([
            // Les services de la base (MariaDB, DbGate, phpMyAdmin) ne s'affichent
            // que si la base est active : le test fixe lui-même ses prérequis
            'DB_HOST_STATUS' => 'true',
            'PMA_PORT' => null, 'DBGATE_PORT' => null,
            'MAILER_UI_PORT' => null, 'MAILER_SMTP_PORT' => null, 'DB_HOST' => null, 'DB_SOCKET' => null,
        ]);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        // Les interfaces web sont des liens cliquables ouverts dans un nouvel onglet
        // (le texte du lien n'affiche pas le protocole)
        $this->assertStringContainsString(
            '<span>Mailpit</span><em><a href="http://localhost:8025" target="_blank" rel="noopener">localhost:8025</a></em>',
            $html
        );
        $this->assertStringContainsString(
            '<span>DbGate</span><em><a href="http://localhost:8082" target="_blank" rel="noopener">localhost:8082</a></em>',
            $html
        );
        $this->assertStringContainsString(
            '<span>phpMyAdmin</span><em><a href="http://localhost:8081" target="_blank" rel="noopener">localhost:8081</a></em>',
            $html
        );
        // La base de données et le SMTP de Mailpit sont des services TCP : simple texte
        $this->assertStringContainsString('<span>DB_HOST</span><em>localhost:3306</em>', $html);
        $this->assertStringContainsString('<span>Mailpit SMTP</span><em>localhost:1025</em>', $html);
    }

    /**
     * Les URLs des services utilisent les ports personnalisés du .env
     * (mêmes variables que compose.yaml).
     */
    public function testDevBlockServicesUseThePortsFromTheEnvironment(): void
    {
        $this->setEnv([
            'DB_HOST_STATUS' => 'true',
            'PMA_PORT' => '9081', 'DBGATE_PORT' => '9082',
            'MAILER_UI_PORT' => '9025', 'MAILER_SMTP_PORT' => '9026', 'DB_HOST' => '127.0.0.1', 'DB_SOCKET' => '3307',
        ]);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<span>DB_HOST</span><em>127.0.0.1:3307</em>', $html);
        $this->assertStringContainsString('href="http://localhost:9025"', $html);
        $this->assertStringContainsString('<span>Mailpit SMTP</span><em>localhost:9026</em>', $html);
        $this->assertStringContainsString('href="http://localhost:9082"', $html);
        $this->assertStringContainsString('href="http://localhost:9081"', $html);
    }

    /**
     * Les URLs des services sont échappées comme le reste du panneau.
     */
    public function testDevBlockEscapesTheServiceUrls(): void
    {
        $this->setEnv(['DB_HOST_STATUS' => 'true', 'DBGATE_PORT' => '8082"&port=9090']);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringNotContainsString('"&port=9090"', $html);
        $this->assertStringContainsString('&quot;&amp;port=9090', $html);
    }

    /**
     * Le bloc Code est masqué quand le profiler est désactivé (EDU_PROFILER=off)
     */
    public function testCodeBlockIsHiddenWhenTheProfilerIsOff(): void
    {
        $this->setEnv(['EDU_PROFILER' => 'off']);
        CodeProfiler::setDriver(new FakeProfilerDriver(true));
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringNotContainsString('edu-tb-code', $html);
    }

    /**
     * Sans l'extension Excimer, le bloc Code est grisé et renvoie à la documentation
     */
    public function testCodeBlockShowsTheMissingExtension(): void
    {
        $this->setEnv(['EDU_PROFILER' => null]);
        CodeProfiler::setDriver(new FakeProfilerDriver(false));
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('edu-tb-code missing', $html);
        $this->assertStringContainsString('excimer non installée', $html);
        $this->assertStringNotContainsString('eduProfileToggle(true)', $html);
    }

    /**
     * En mode trigger sans cookie, le bloc Code est un bouton qui active le profilage
     */
    public function testCodeBlockIsAButtonWhenProfilingIsInactive(): void
    {
        $this->setEnv(['EDU_PROFILER' => 'trigger']);
        CodeProfiler::setDriver(new FakeProfilerDriver(true));
        ConfigCore::setRequest(new Request('/', 'GET'));
        (new ReflectionProperty(HttpRequestLogger::class, 'currentLogId'))->setValue(null, 42);

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('edu-tb-code off', $html);
        $this->assertStringContainsString('onclick="eduProfileToggle(true)"', $html);
        $this->assertStringNotContainsString('id="edu-tb-code"', $html);
        $this->assertStringNotContainsString('eduLoadCodeProfile();', $html);
    }

    /**
     * Requête profilée : le bloc Code renvoie à l'onglet Code du profiler et
     * charge le résumé du profil en JavaScript
     */
    public function testCodeBlockLinksToTheProfileWhenProfilingIsActive(): void
    {
        $this->setEnv(['EDU_PROFILER' => 'trigger']);
        $_COOKIE[CodeProfiler::COOKIE] = '1';
        CodeProfiler::setDriver(new FakeProfilerDriver(true));
        ConfigCore::setRequest(new Request('/', 'GET'));
        (new ReflectionProperty(HttpRequestLogger::class, 'currentLogId'))->setValue(null, 42);
        CodeProfiler::start();

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('id="edu-tb-code" data-token="42"', $html);
        $this->assertStringContainsString('href="/_debug/profiler#code/42"', $html);
        // En mode trigger, le panneau permet de désactiver le profilage
        $this->assertStringContainsString('<button type="button" class="edu-tb-action" onclick="eduProfileToggle(false)">', $html);
        $this->assertStringContainsString('eduLoadCodeProfile();', $html);
    }

    /**
     * Le bloc Cache est masqué quand la requête n'a pas utilisé le cache
     */
    public function testCacheBlockIsHiddenWithoutCacheOperations(): void
    {
        CacheCollector::reset();
        ConfigCore::setRequest(new Request('/', 'GET'));

        $this->assertStringNotContainsString('Cache applicatif', (new studooBarreDebug())->generateBarDebug());
    }

    /**
     * Le bloc Cache affiche les lectures trouvées (hit) et absentes (miss) et le détail des opérations
     */
    public function testCacheBlockShowsHitsAndMisses(): void
    {
        CacheService::setCache(new TraceableCache(new NullCache()));
        CacheCollector::collect('get', 'ville:list', false, 0.4);
        CacheCollector::collect('set', 'ville:list', null, 0.6);
        CacheCollector::collect('get', 'ville:<1>', true, 0.25);
        ConfigCore::setRequest(new Request('/ville', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<b>1</b><small>hit</small> <b>1</b><small>miss</small>', $html);
        $this->assertStringContainsString('edu-tb-cache miss', $html);
        $this->assertStringContainsString('<span>Driver</span><em>none</em>', $html);
        $this->assertStringContainsString('<span>1. get ville:list</span><em>miss — 0,40 ms</em>', $html);
        $this->assertStringContainsString('<span>2. set ville:list</span><em>ok — 0,60 ms</em>', $html);
        // Les clés sont échappées comme le reste du panneau
        $this->assertStringContainsString('<span>3. get ville:&lt;1&gt;</span><em>hit — 0,25 ms</em>', $html);
    }

    /**
     * Une page servie entièrement depuis le cache est signalée en vert (classe hit)
     */
    public function testCacheBlockIsGreenWhenEveryReadIsAHit(): void
    {
        CacheService::setCache(new TraceableCache(new NullCache()));
        CacheCollector::collect('get', 'ville:list', true, 0.3);
        ConfigCore::setRequest(new Request('/ville', 'GET'));

        $this->assertStringContainsString('edu-tb-cache hit', (new studooBarreDebug())->generateBarDebug());
    }

    /**
     * Le panneau Environnement affiche le driver du cache et, pour Redis, le serveur et Redis Insight
     */
    public function testEnvironmentPanelShowsTheRedisCacheAndRedisInsight(): void
    {
        $this->setEnv(['CACHE_DRIVER' => 'redis', 'REDIS_HOST' => 'redis', 'REDIS_PORT' => '6379', 'REDIS_UI_PORT' => '5541']);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<span>CACHE_DRIVER</span><em>redis</em>', $html);
        $this->assertStringContainsString('<span>REDIS_HOST</span><em>redis:6379</em>', $html);
        $this->assertStringContainsString(
            '<span>Redis Insight</span><em><a href="http://localhost:5541" target="_blank" rel="noopener">localhost:5541</a></em>',
            $html
        );
    }

    /**
     * Sans Redis, le panneau Environnement n'affiche que le driver du cache (fichier par défaut)
     */
    public function testEnvironmentPanelShowsTheFileCacheByDefault(): void
    {
        $this->setEnv(['CACHE_DRIVER' => null]);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<span>CACHE_DRIVER</span><em>file</em>', $html);
        $this->assertStringNotContainsString('Redis Insight', $html);
    }

    /**
     * Sans commande MongoDB pendant la requête, le bloc MongoDB est masqué
     */
    public function testMongoBlockIsHiddenWithoutCommands(): void
    {
        ConfigCore::setRequest(new Request('/', 'GET'));

        $this->assertStringNotContainsString('edu-tb-mongo', (new studooBarreDebug())->generateBarDebug());
    }

    /**
     * Le bloc MongoDB affiche le nombre de commandes et leur détail (collection, filtre, documents, durée)
     */
    public function testMongoBlockShowsTheCommands(): void
    {
        $this->setEnv(['MONGODB_DB' => 'ecole']);
        MongoCollector::collect('insert', 'villes', '2 document(s)', 0.6, 2);
        MongoCollector::collect('find', 'villes', '{"nom":"<Lyon>"}', 0.4, 1);
        ConfigCore::setRequest(new Request('/ville', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<b>2</b><small>mongo</small>', $html);
        $this->assertStringContainsString('class="edu-tb-block edu-tb-mongo"', $html);
        $this->assertStringContainsString('<span>Base</span><em>ecole</em>', $html);
        $this->assertStringContainsString('<span>1. insert villes</span><em>2 document(s) — 2 doc — 0,60 ms</em>', $html);
        // Les filtres sont échappés comme le reste du panneau
        $this->assertStringContainsString(
            '<span>2. find villes</span><em>{&quot;nom&quot;:&quot;&lt;Lyon&gt;&quot;} — 1 doc — 0,40 ms</em>',
            $html
        );
    }

    /**
     * Une commande en erreur colore le bloc MongoDB et affiche le message du serveur
     */
    public function testMongoBlockShowsErrors(): void
    {
        MongoCollector::collect('insert', 'villes', '1 document(s)', 0.5, 0, 'E11000 duplicate key error');
        ConfigCore::setRequest(new Request('/ville', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('edu-tb-mongo error', $html);
        $this->assertStringContainsString('1 document(s) — E11000 duplicate key error — 0,50 ms', $html);
    }

    /**
     * Avec MONGODB_URI, le panneau Environnement affiche la base, le serveur sans mot de passe et Mongo Express
     */
    public function testEnvironmentPanelShowsMongodbAndMongoExpress(): void
    {
        $this->setEnv(['MONGODB_URI' => 'mongodb://eleve:secret@mongo:27017/ecole', 'MONGODB_DB' => null, 'MONGO_UI_PORT' => '8084']);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $html = (new studooBarreDebug())->generateBarDebug();

        $this->assertStringContainsString('<span>MONGODB_DB</span><em>ecole</em>', $html);
        $this->assertStringContainsString('<span>MONGODB_URI</span><em>mongodb://***@mongo:27017/ecole</em>', $html);
        $this->assertStringNotContainsString('secret', $html);
        $this->assertStringContainsString(
            '<span>Mongo Express</span><em><a href="http://localhost:8084" target="_blank" rel="noopener">localhost:8084</a></em>',
            $html
        );
    }

    /**
     * Sans MONGODB_URI, le panneau Environnement n'affiche rien de MongoDB
     */
    public function testEnvironmentPanelWithoutMongodb(): void
    {
        $this->setEnv(['MONGODB_URI' => null]);
        ConfigCore::setRequest(new Request('/', 'GET'));

        $this->assertStringNotContainsString('Mongo Express', (new studooBarreDebug())->generateBarDebug());
    }

    /**
     * En mode dev, la barre est ajoutée à la page juste avant la balise </body>.
     */
    public function testInjectAddsTheToolbarBeforeTheClosingBodyTag(): void
    {
        $this->setEnv(['APP_ENV' => 'dev']);
        ConfigCore::setRequest(new Request('/contact', 'GET'));

        $html = studooBarreDebug::inject('<html><body><h1>Contact</h1></body></html>');

        $this->assertStringStartsWith('<html><body><h1>Contact</h1><style>', $html);
        $this->assertStringContainsString('id="edu-tb"', $html);
        $this->assertStringEndsWith('</body></html>', $html);
        $this->assertSame(1, substr_count($html, 'id="edu-tb"'));
    }

    /**
     * Une réponse qui n'est pas une page HTML (JSON d'une API, texte) n'est pas modifiée.
     */
    public function testInjectLeavesAResponseWithoutBodyTagUnchanged(): void
    {
        $this->setEnv(['APP_ENV' => 'dev']);
        ConfigCore::setRequest(new Request('/api/villes', 'GET'));

        $this->assertSame('{"nom":"Paris"}', studooBarreDebug::inject('{"nom":"Paris"}'));
    }

    /**
     * Hors du mode dev, la page n'est pas modifiée.
     */
    public function testInjectDoesNothingOutsideDevMode(): void
    {
        $this->setEnv(['APP_ENV' => 'prod']);
        ConfigCore::setRequest(new Request('/contact', 'GET'));

        $page = '<html><body><h1>Contact</h1></body></html>';

        $this->assertSame($page, studooBarreDebug::inject($page));
    }

    /**
     * Les pages de la barre elle-même (/_debug/...) n'affichent pas la barre.
     */
    public function testInjectDoesNothingOnTheDebugPages(): void
    {
        $this->setEnv(['APP_ENV' => 'dev']);
        ConfigCore::setRequest(new Request('/_debug/env', 'GET'));

        $page = '<html><body><h1>Environnement</h1></body></html>';

        $this->assertSame($page, studooBarreDebug::inject($page));
    }
}
