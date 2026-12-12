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

use PDO;

/**
 * Pilote capable d'ouvrir une seconde connexion vers un serveur slave (réplica en lecture)
 */
interface DatabaseReplicaInterface extends DatabaseInterface
{
    /**
     * Permets de récupérer la connexion au serveur slave (variables DB_SLAVE_*)
     * @return PDO
     * @throws \PDOException Si le serveur slave est injoignable
     */
    public function getReadManager(): PDO;
}
