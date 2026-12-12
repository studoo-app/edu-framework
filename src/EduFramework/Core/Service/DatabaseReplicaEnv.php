<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Service;

use Studoo\EduFramework\Core\ConfigCore;

/**
 * Class DatabaseReplicaEnv
 * Configuration du serveur slave : chaque variable DB_SLAVE_* vide ou absente
 * reprend la valeur de la variable DB_* du master
 *
 * @package Studoo\EduFramework\Core\Service
 */
class DatabaseReplicaEnv
{
    /**
     * Durée maximale en secondes pour se connecter au slave, avant le repli sur le master
     */
    public const CONNECT_TIMEOUT = 2;

    /**
     * Indique si un serveur slave est configuré (DB_SLAVE_HOST renseignée)
     *
     * @return bool
     */
    public static function isConfigured(): bool
    {
        return trim((string) ConfigCore::getEnv('DB_SLAVE_HOST')) !== '';
    }

    /**
     * Retourne la valeur d'un paramètre de connexion du slave
     * Exemple : get('USER') lit DB_SLAVE_USER, sinon DB_USER
     *
     * @param string $name Nom sans préfixe : HOST, SOCKET, USER, PASSWORD ou NAME
     * @return string
     */
    public static function get(string $name): string
    {
        $value = (string) ConfigCore::getEnv('DB_SLAVE_' . $name);

        if ($value !== '') {
            return $value;
        }

        return (string) ConfigCore::getEnv('DB_' . $name);
    }
}
