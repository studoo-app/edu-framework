<?php

namespace Core\View;

use PHPUnit\Framework\TestCase;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\View\TwigCore;

/**
 * Tests du moteur de template : le rendu est celui de Twig, sans la barre de debug,
 * qui est ajoutée par le noyau à la page envoyée au navigateur (voir studooBarreDebug::inject())
 */
class TwigCoreTest extends TestCase
{
    /**
     * Valeur de APP_ENV avant le test (null : variable absente de $_ENV)
     */
    private ?string $appEnvBackup = null;

    /**
     * Charge les templates de test et sauvegarde APP_ENV avant chaque test
     */
    protected function setUp(): void
    {
        new ConfigCore([
            'twig_path' => __DIR__ . '/../../Fixtures/Templates',
            'cache_path' => sys_get_temp_dir() . '/edu-framework-tests/',
        ]);
        TwigCore::setEnvironment();
        $this->appEnvBackup = $_ENV['APP_ENV'] ?? null;
    }

    /**
     * Restaure APP_ENV après chaque test
     */
    protected function tearDown(): void
    {
        if ($this->appEnvBackup === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->appEnvBackup;
        }
    }

    /**
     * En mode dev, un rendu utilisé hors de la page (le corps d'un e-mail) ne contient pas la barre de debug.
     */
    public function testRenderDoesNotAddTheDebugBarInDevMode(): void
    {
        $_ENV['APP_ENV'] = 'dev';
        ConfigCore::setRequest(new Request('/contact', 'POST'));

        $html = TwigCore::getEnvironment()->render('email/contact.html.twig', ['nom' => 'Camille']);

        $this->assertStringContainsString('<p>Bonjour Camille,</p>', $html);
        $this->assertStringNotContainsString('edu-tb', $html);
        $this->assertStringEndsWith("</body>\n</html>\n", $html);
    }
}
