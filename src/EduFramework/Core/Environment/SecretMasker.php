<?php

/**
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Environment;

/**
 * Class SecretMasker
 * Masque les secrets avant leur affichage dans la page Environnement (/_debug/env) :
 * valeur des variables dont le nom désigne un secret et mot de passe contenu dans une URL
 *
 * @package Studoo\EduFramework\Core\Environment
 */
class SecretMasker
{
    /** Valeur affichée à la place d'un secret */
    public const MASK = '••••••••';

    /** Mots du nom d'une variable qui désignent un secret (Exemple : DB_PASSWORD, APP_SECRET, API_KEY) */
    private const SECRET_PATTERN = '/(^|_)(PASS|PASSWORD|PASSWD|PWD|SECRET|TOKEN|PRIVATE|CREDENTIALS?|KEY|APIKEY)(_|$)/i';

    /**
     * Indique si une variable contient un secret d'après son nom
     * (Exemple : DB_PASSWORD, REDIS_PASSWORD, APP_SECRET, API_KEY, GITHUB_TOKEN)
     *
     * @param string $key Nom de la variable
     * @return bool
     */
    public static function isSecret(string $key): bool
    {
        return preg_match(self::SECRET_PATTERN, $key) === 1;
    }

    /**
     * Masque une valeur pour l'affichage : un secret est remplacé par MASK (une valeur vide reste vide)
     * et le mot de passe d'une URL est masqué (Exemple : mysql://root:studoo@db/app => mysql://root:••••••••@db/app)
     *
     * @param string $key Nom de la variable
     * @param string $value Valeur à afficher
     * @return string
     */
    public static function mask(string $key, string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (self::isSecret($key) === true) {
            return self::MASK;
        }

        return (string) preg_replace('#(://[^:/@\s]*):[^@/\s]*@#', '$1:' . self::MASK . '@', $value);
    }
}
