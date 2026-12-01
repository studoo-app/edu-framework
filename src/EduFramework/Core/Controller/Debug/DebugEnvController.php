<?php

/**
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Controller\Debug;

use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Controller\ControllerInterface;
use Studoo\EduFramework\Core\Controller\Request;
use Studoo\EduFramework\Core\Environment\EnvironmentInspector;
use Studoo\EduFramework\Core\View\studooView;
use Studoo\EduFramework\Core\View\TwigCore;

/**
 * Class DebugEnvController
 * Page Environnement de la barre de debug (/_debug/env) : schéma des stacks techniques
 * (serveur web, PHP, base de données, cache, MongoDB, mail, logs) et de leurs relations,
 * versions de chaque stack, extensions PHP, paquets Composer et variables d'environnement.
 * Cette route est enregistrée uniquement en mode dev (APP_ENV=dev),
 * elle n'est donc pas accessible en production.
 *
 * @package Studoo\EduFramework\Core\Controller\Debug
 */
class DebugEnvController implements ControllerInterface
{
    use studooView;

    /**
     * Affiche la page Environnement.
     * Les variables du serveur ($_SERVER : hôte, HTTPS, racine du site, mode worker de FrankenPHP)
     * décrivent le serveur web ; la page n'a pas besoin des paramètres de la requête.
     *
     * @SuppressWarnings(PHPMD.Superglobals)
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @param Request $request Requête HTTP
     * @return string|null
     */
    public function execute(Request $request): string|null
    {
        $inspector = new EnvironmentInspector((string) ConfigCore::getConfig('base_path'), $_SERVER);

        ConfigCore::setConfig('twig_path', __DIR__ . '/../Template');
        TwigCore::setEnvironment();

        $context = [
            'version' => ConfigCore::getConfig('version'),
            'phpVersion' => PHP_VERSION,
            'appEnv' => ConfigCore::getEnv('APP_ENV'),
            'logoEF' => $this->logo(),
            'runtime' => $inspector->runtime(),
            'stacks' => $inspector->stacks(),
            'extensions' => $inspector->extensions(),
            'packages' => $inspector->packages(),
            'groups' => $inspector->variables(),
        ];

        return TwigCore::getEnvironment()->render('env.html.twig', $context);
    }
}
