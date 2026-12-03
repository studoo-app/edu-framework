<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\View;

use Studoo\EduFramework\Core\ConfigCore;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Extension\DebugExtension;
use Twig\Loader\FilesystemLoader;
use Twig\TemplateWrapper;

/**
 * Class TwigCore
 * Elle permet de gérer le moteur de template Twig
 * @package Studoo\EduFramework\Core\View
 */
class TwigCore
{
    /**
     * @var Environment
     * Objet de l'environnement Twig
     */
    private static Environment $twig;

    private static TwigCore $instance;

    /**
     * @param string $path Chemin vers le dossier templates
     */
    public function __construct(string $path)
    {
        // Gestion du moteur de template
        $loader = new FilesystemLoader($path);
        // création de l'objet $twig
        // Le cache des templates compilés est stocké dans le dossier var/cache/twig (cache TWIG)
        // auto_reload permet de recompiler automatiquement les templates modifiés
        self::$twig = new Environment(
            $loader,
            [
                'cache' => ConfigCore::getConfig('cache_path') . 'twig',
                'auto_reload' => true,
                'debug' => true,
            ]
        );
        // Ajoutez l'extension Debug
        self::$twig->addExtension(new DebugExtension());
        self::$twig->addExtension(new StudooDebugExtension());
        self::$twig->addExtension(new StudooGetPathRouteExtension());
        self::$twig->addExtension(new StudooCsrfExtension());
    }

    /**
     * Retourne l'objet de l'environnement Twig pour construire les pages HTML ou JSON ...
     * @return TwigCore
     */
    public static function getEnvironment(): TwigCore
    {
        return self::$instance;
    }

    public static function setEnvironment(): void
    {
        self::$instance = new self(ConfigCore::getConfig('twig_path'));
    }

    /**
     * Permet de générer une page HTML, le corps d'un e-mail ou tout autre contenu à partir d'un template.
     * Le résultat est celui de Twig, sans ajout : la barre de debug est ajoutée par le noyau
     * (LoadCouchCore) à la page envoyée au navigateur, jamais à un rendu (voir studooBarreDebug::inject())
     * @param string|TemplateWrapper $name Nom du template
     * @param array<string, mixed> $context Contexte
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     */
    public function render(string|TemplateWrapper $name, array $context = []): string
    {
        return self::$twig->render($name, $context);
    }
}
