<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Commands;

use Studoo\EduFramework\Commands\Extends\CkeckStack;
use Studoo\EduFramework\Commands\Extends\CommandBanner;
use Studoo\EduFramework\Commands\Extends\CommandManage;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Mongo\MongoService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Class StartCommand
 * Classe démarrer le serveur de développement
 * @package Studoo\EduFramework\Commands
 * Example command line:
 * ```
 * $ php bin/edu start
 * ```
 */
#[AsCommand(
    name: 'start',
    description: 'Démarrer le serveur de développement',
)]
class StartCommand extends CommandManage
{
    private static string $lineBuffer = '';

    /**
     * Configure la commande en ajoutant les options nécessaires.
     *
     * Cette méthode est appelée pour configurer la commande avant son exécution.
     * Elle permet d'ajouter des options à la commande, comme le port d'écoute
     * du serveur de développement. L'option 'port' peut être spécifiée en
     * utilisant `-p` ou `--port` dans la ligne de commande. Si aucune valeur
     * n'est fournie, la valeur par défaut de 8042 sera utilisée.
     * L'option 'no-check' permet de ne pas démarrer le service.
     *
     * @return void
     */
    protected function configure(): void
    {
        parent::configure();

        $this->addOption(
            'port',
            'p',
            InputOption::VALUE_OPTIONAL,
            "Port d\'écoute du serveur de développement",
            8042
        );

        $this->addOption(
            'no-start',
            null,
            InputOption::VALUE_NONE,
            'Ne pas démarrer le service'
        );
    }

    /**
     * @throws \Exception
     */
    protected function execute(InputInterface $input, ConsoleOutputInterface|OutputInterface $output): int
    {
        // Récupération du port en option
        $port = $input->getOption('port');
        $noCheck = $input->getOption('no-start');

        if ($noCheck === false) {
            // Calcule le nombre de lignes de la bannière (ajuste si nécessaire)
            $bannerLines = count(explode("\n", CommandBanner::getBanner(0)));
            for ($slash = 0; $slash <= 5; $slash++) {
                if ($slash > 0) {
                    // Efface uniquement les lignes de la bannière précédente
                    for ($i = 0; $i < $bannerLines; $i++) {
                        $output->write("\033[1A\033[2K"); // Remonte d'une ligne et efface
                    }
                }
                $output->writeln([
                    CommandBanner::getBanner($slash)
                ]);
                usleep(500000); // (0.5 seconde)
            }
        }

        self::$stdOutput->writeln([
            'Check des prérequis d\'' . ConfigCore::getConfig('name'),
            ''
        ]);

        $check = new CkeckStack(self::$outPut, self::$stdOutput);
        $check->render();

        // Projet qui utilise MongoDB (MONGODB_URI définie) sans l'extension PHP mongodb :
        // le serveur local ne permet pas d'utiliser MongoDB, seul Docker la fournit
        if (MongoService::isConfigured() === true && extension_loaded('mongodb') === false) {
            self::$stdOutput->warning([
                "MongoDB n'est pas utilisable depuis le serveur local : l'extension PHP mongodb n'est pas installée.",
                "Les pages qui utilisent MongoDB afficheront une erreur. Lancez l'application dans Docker : docker compose up -d",
            ]);
        }

        self::$stdOutput->writeln([
            '',
            CommandBanner::getDoc(),
            'Démarage du serveur de développement...',
            "L'application est disponible à l'adresse suivante : http://localhost:$port",
            ''
        ]);

        self::$stdOutput->note(
            'Pour arrêter le serveur de développement, appuyer sur CTRL+X CTRL+C'
        );

        if ($noCheck === true) {
            self::$stdOutput->writeln([
                '',
                'Le service ne sera pas démarré',
                ''
            ]);
            return Command::SUCCESS;
        }

        // La journalisation des requêtes dans la base des logs (profiler) est assurée
        // par le framework lui-même (HttpRequestLogger, appelé en fin de requête) :
        // c'est le seul endroit où le temps d'exécution et la mémoire utilisée
        // peuvent être mesurés, quel que soit le serveur (intégré, FrankenPHP, ...).
        // La sortie du serveur est ici uniquement affichée dans la console.
        $process = new Process(['php', '-S', 'localhost:' . $port, '-t', 'public']);
        $process->setTimeout(null);
        $process->run(function ($type, $buffer): void {
            self::$lineBuffer .= $buffer;
            $lines = explode("\n", self::$lineBuffer);
            // Keep the last incomplete line in the buffer
            self::$lineBuffer = $lines[count($lines) - 1];

            // Display all complete lines
            for ($i = 0; $i < count($lines) - 1; $i++) {
                $line = $lines[$i];
                if (!str_contains($line, 'Accepted') && !str_contains($line, 'Closing')) {
                    self::$stdOutput->write($line . "\n");
                }
            }
        });

        return Command::SUCCESS;
    }
}
