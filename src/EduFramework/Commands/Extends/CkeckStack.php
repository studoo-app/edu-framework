<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Commands\Extends;

use Predis\PredisException;
use Studoo\EduFramework\Core\Cache\CacheService;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Exception\ErrorCacheException;
use Studoo\EduFramework\Core\Exception\ErrorConfigException;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Class CheckStack
 * Gestion des prerequis
 *
 * @author Benoit Foujols
 */
class CkeckStack
{
    /**
     * @var OutputInterface $output Interface de sortie
     */
    private OutputInterface $output;

    /**
     * @var SymfonyStyle $symfonyStyle Style de sortie
     */
    private SymfonyStyle $symfonyStyle;

    /**
     * Constructeur
     *
     * @param OutputInterface $output Interface de sortie
     * @param SymfonyStyle $symfonyStyle Style de sortie
     */
    public function __construct(OutputInterface $output, SymfonyStyle $symfonyStyle)
    {
        $this->output = $output;
        $this->symfonyStyle = $symfonyStyle;
    }

    /**
     * Rendu des prérequis dans le terminal
     *
     * @return void
     */
    public function render(): void
    {
        $this->symfonyStyle->writeln([
            '<info>Environment PHP : </info>',
        ]);

        $table = new Table($this->output);
        $table
            ->setHeaders(['CHECK', 'SERVICE', 'VERSION'])
            ->setRows($this->run());
        $table->render();
        $this->symfonyStyle->writeln([
            '',
        ]);

        $this->symfonyStyle->writeln([
            '<info>Extension check : </info>',
        ]);

        $this->checkExtension('pdo_sqlite');
        $this->checkExtension('pdo_mysql');
        $this->checkExtension('mbstring');
        $this->checkExtension('openssl');
        $this->checkExtension('json');
        // Extension optionnelle : profiler de code de la barre de debug
        $this->checkExtension('excimer');

        $this->symfonyStyle->writeln([
            '',
            '<info>Cache check : </info>',
        ]);
        $this->checkCache();

        $this->symfonyStyle->writeln([
            '',
            '<info>MongoDB check : </info>',
        ]);
        $this->checkMongo();
    }

    /**
     * Vérification de la base de documents MongoDB (MongoService) : extension PHP mongodb,
     * bibliothèque mongodb/mongodb et, si elles sont présentes, connexion au serveur
     *
     * @return void
     */
    private function checkMongo(): void
    {
        $requirementError = MongoService::requirementError();
        if ($requirementError !== null && extension_loaded('mongodb') === false) {
            $this->symfonyStyle->writeln([
                '  [X] Extension mongodb absente : MongoDB est utilisable uniquement dans Docker',
                '      (le serveur local php bin/edu start ne permet pas de l\'utiliser)',
            ]);
            return;
        }
        if ($requirementError !== null) {
            $this->symfonyStyle->writeln([
                '  [*] Extension mongodb installée',
                '  [X] Bibliothèque mongodb/mongodb absente : docker compose exec frankenphp composer require mongodb/mongodb',
            ]);
            return;
        }

        // Le mot de passe éventuel de MONGODB_URI n'est jamais affiché
        $server = MongoService::getMaskedUri();
        $this->symfonyStyle->writeln([
            '  [*] Extension mongodb et bibliothèque mongodb/mongodb installées',
            '  [*] Base de documents : ' . MongoService::getDatabaseName() . ' (variable MONGODB_DB)',
        ]);
        try {
            // La bibliothèque mongodb/mongodb est optionnelle (suggest) : l'analyse statique ne connaît pas ses classes
            // skipcq: PHP-E1002
            $buildInfo = (array) MongoService::getDatabase('admin')->command(['buildInfo' => 1])->toArray()[0];
            $this->symfonyStyle->writeln([
                '  [*] Serveur MongoDB ' . $server . ' joignable (version ' . ($buildInfo['version'] ?? '?') . ')',
            ]);
        } catch (\Throwable $exception) {
            $this->symfonyStyle->writeln([
                '  [X] Serveur MongoDB ' . $server . ' injoignable : ' . $exception->getMessage(),
                '      Démarrez-le (docker compose up -d mongo) ou vérifiez MONGODB_URI dans le .env',
            ]);
        }
    }

    /**
     * Vérification du cache applicatif (CacheService) :
     * driver utilisé et, pour le driver redis, connexion au serveur
     *
     * @return void
     */
    private function checkCache(): void
    {
        try {
            $driver = CacheService::getCache()->getDriverName();
        } catch (ErrorConfigException $exception) {
            $this->symfonyStyle->writeln(['  [X] ' . $exception->getMessage()]);
            return;
        }

        $this->symfonyStyle->writeln(['  [*] Driver du cache : ' . $driver . ' (variable CACHE_DRIVER)']);
        if ($driver !== 'redis') {
            return;
        }

        $host = ConfigCore::getEnv('REDIS_HOST');
        $port = ConfigCore::getEnv('REDIS_PORT');
        $server = ($host === '' ? '127.0.0.1' : $host) . ':' . ($port === '' ? '6379' : $port);
        try {
            $redis = CacheService::getRedis();
            $redis->ping();
            $info = $redis->info('server');
            $version = $info['Server']['redis_version'] ?? $info['redis_version'] ?? '?';
            $this->symfonyStyle->writeln([
                '  [*] Serveur Redis ' . $server . ' joignable (version ' . $version . ')',
            ]);
        } catch (PredisException | ErrorCacheException $exception) {
            $this->symfonyStyle->writeln([
                '  [X] Serveur Redis ' . $server . ' injoignable : ' . $exception->getMessage(),
                '      Démarrez-le (docker compose up -d redis) ou utilisez CACHE_DRIVER=file dans le .env',
            ]);
        }
    }

    /**
     * Execution des tests de prerequis
     *
     * @return array
     */
    private function run(): array
    {
        $listCheck = [];

        $listCheck[] = (version_compare(PHP_VERSION, ConfigCore::getConfig('php_version'), '>=') === true) ? ["OK", 'PHP', PHP_VERSION] : ["KO", 'PHP', PHP_VERSION];
        $listCheck[] = ["INFO", 'PHP', PHP_BINARY];

        return $listCheck;
    }

    /**
     * Verification des extensions
     *
     * @param string $extension Nom de l'extension
     * @return void
     */
    private function checkExtension($extension): void
    {
        if (\extension_loaded($extension) === true) {
            $this->symfonyStyle->writeln(['  [*] ' . strtoupper($extension) . ' PHP extension est installée.']);
            return;
        }
        $this->symfonyStyle->writeln(['  [X] ' . strtoupper($extension) . ' PHP extension est recommandée.']);
        $extFilename = DIRECTORY_SEPARATOR === '\\' ? 'php_' . $extension . '.dll' : $extension . '.so';
        $extDirs = [
            PHP_EXTENSION_DIR,
            dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'ext',
        ];
        foreach ($extDirs as $dir) {
            $extPath = $dir . DIRECTORY_SEPARATOR . $extFilename;
            if (\file_exists($extPath) === false) {
                continue;
            }
            $this->symfonyStyle->writeln(["L'extension existe dans : $extPath"]);
            if (!empty(PHP_CONFIG_FILE_SCAN_DIR) && \is_dir(PHP_CONFIG_FILE_SCAN_DIR)) {
                $this->symfonyStyle->writeln([
                    "\nActiver l'extension dans le fichier de configuration : "
                    . PHP_CONFIG_FILE_SCAN_DIR
                    . DIRECTORY_SEPARATOR
                    . "$extension.ini"
                    . "\ndécocher la ligne suivante :"
                    . "\nextension=$extPath"
                ]);
            } else {
                $this->symfonyStyle->writeln([
                    "\nPour l'activer, éditez votre fichier de configuration php.ini et ajoutez la ligne :"
                    . "\nextension=$extPath"
                ]);
            }
            break;
        }
    }
}
