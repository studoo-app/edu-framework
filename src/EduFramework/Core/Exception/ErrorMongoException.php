<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Exception;

/**
 * Class ErrorMongoException
 * Erreur d'utilisation de MongoDB (MongoService) : extension PHP mongodb absente
 * (serveur local php bin/edu start), bibliothèque mongodb/mongodb non installée...
 * @package Studoo\EduFramework\Core\Exception
 */
class ErrorMongoException extends \Exception
{
    /**
     * Message de l'exception
     * @var string
     */
    protected $message = "Erreur d'utilisation de MongoDB";

    /**
     * Code de l'exception
     * @var integer
     */
    protected $code = 500;
}
