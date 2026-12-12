<?php

namespace Core\Environment;

use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Environment\ServiceProbe;

/**
 * Base des tests de la page Environnement (/_debug/env) : sauvegarde et restauration
 * des variables d'environnement modifiées, dossier temporaire pour les fichiers .env
 * et sondes de services factices (aucun serveur n'est nécessaire)
 */
abstract class EnvironmentTestCase extends TestCase
{
    /** Variables modifiées par les tests (restaurées après chaque test) */
    private const KEYS = [
        'EDU_TEST_ENV_HOST', 'EDU_TEST_ENV_PASSWORD', 'EDU_TEST_ENV_LOCAL', 'EDU_TEST_ENV_MISSING',
        'APP_ENV', 'DB_HOST_STATUS', 'DB_TYPE', 'DB_HOST', 'DB_SOCKET', 'DB_NAME', 'DB_USER',
        'DB_SLAVE_HOST', 'DB_SLAVE_SOCKET', 'DB_SLAVE_USER', 'DB_SLAVE_PASSWORD', 'DB_SLAVE_NAME',
        'CACHE_DRIVER', 'CACHE_PREFIX', 'CACHE_TTL', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_DB',
        'MONGODB_URI', 'MONGODB_DB', 'MAILER_DSN', 'MAILER_UI_PORT', 'SERVER_NAME',
    ];

    /**
     * Valeurs de $_ENV avant le test
     * @var array<string, mixed>
     */
    private array $backupEnv = [];

    /** Dossier temporaire contenant les fichiers .env du test */
    protected string $basePath;

    /**
     * Crée le dossier temporaire et retire les variables testées de l'environnement
     */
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

    /**
     * Restaure les variables d'environnement et supprime le dossier temporaire
     */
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

    /**
     * Définit des variables d'environnement pour le test
     *
     * @param array<string, string> $values Nom => valeur
     */
    protected function setEnv(array $values): void
    {
        foreach ($values as $key => $value) {
            $_ENV[$key] = $value;
        }
    }

    /**
     * Sondes factices : chaque sonde retourne la valeur donnée, ou lève une exception
     * si la valeur est une instance de \Throwable (serveur injoignable)
     *
     * @param array<string, mixed> $values Nom de la sonde => valeur retournée
     * @return ServiceProbe
     */
    protected function fakeProbe(array $values = []): ServiceProbe
    {
        return new class ($values) extends ServiceProbe {
            /**
             * @param array<string, mixed> $values Nom de la sonde => valeur retournée
             */
            public function __construct(private readonly array $values)
            {
            }

            /**
             * Valeur d'une sonde
             *
             * @param string $name Nom de la sonde
             * @param mixed $default Valeur si la sonde n'est pas configurée
             * @return mixed
             */
            private function value(string $name, mixed $default): mixed
            {
                $value = $this->values[$name] ?? $default;
                if ($value instanceof \Throwable) {
                    throw $value;
                }
                return $value;
            }

            /** @return bool */
            public function isDocker(): bool
            {
                return $this->value('isDocker', false);
            }

            /** @return string */
            public function frankenphpVersion(): string
            {
                return $this->value('frankenphpVersion', '');
            }

            /** @return array{server: string, client: string, driver: string} */
            public function databaseVersion(): array
            {
                return $this->value('databaseVersion', new \RuntimeException('Connexion fermée'));
            }

            /** @return array{server: string, client: string, driver: string} */
            public function databaseSlaveVersion(): array
            {
                return $this->value('databaseSlaveVersion', new \RuntimeException('Connexion fermée'));
            }

            /** @return string */
            public function redisVersion(): string
            {
                return $this->value('redisVersion', new \RuntimeException('Connection refused'));
            }

            /** @return string|null */
            public function mongoRequirementError(): ?string
            {
                return $this->value('mongoRequirementError', null);
            }

            /** @return string */
            public function mongoVersion(): string
            {
                return $this->value('mongoVersion', new \RuntimeException('No suitable servers found'));
            }

            /** @return string */
            public function sqliteVersion(): string
            {
                return $this->value('sqliteVersion', '3.45.0');
            }

            /**
             * @param string $host Hôte
             * @param int $port Port
             * @return string|null
             */
            public function smtpBanner(string $host, int $port): ?string
            {
                return $this->value('smtpBanner', null);
            }

            /**
             * @param string $host Hôte
             * @param string $port Port
             * @return string
             */
            public function mailpitVersion(string $host, string $port): string
            {
                return $this->value('mailpitVersion', '') . '@' . $host . ':' . $port;
            }
        };
    }
}
