<?php

/*
 * Edu Framework by studoo labs
 *
 * @author Benoit Foujols
 *
 * Pour les informations complètes sur les droits d'auteur et la licence,
 * veuillez consulter le fichier LICENSE qui a été distribué avec ce code source.
 */

namespace Studoo\EduFramework\Core\Logs;

use PDO;
use Studoo\EduFramework\Core\ConfigCore;
use Studoo\EduFramework\Core\Service\DatabaseSqlite;

/**
 * Class LogsService
 * Accès à la base SQLite des logs (var/logs/core_logs.sqlite) : écriture et lecture
 * des requêtes HTTP, des requêtes SQL et des profils de code du profiler
 *
 * @package Studoo\EduFramework\Core\Logs
 */
class LogsService
{
    private string $dbNameLogs = 'core_logs';

    /**
     * Objet PDO pour la connexion à la base de données des logs
     * @var PDO|null
     */
    private static ?PDO $dbConnectLogs = null;

    /**
     * Initialise la connexion à la base de données des logs (définie par la config sqlite_logs_path)
     * et crée la structure de la table des logs si nécessaire
     *
     * @throws Exception Si le type de base de données n'est pas valide
     */
    public function __construct()
    {
        self::$dbConnectLogs = (new DatabaseSqlite)->getManager(
            $this->dbNameLogs,
            ConfigCore::getConfig('sqlite_logs_path')
        );
        // Plusieurs SAPI peuvent écrire en même temps dans la même base
        // (serveur PHP intégré sur le poste, FrankenPHP dans le conteneur Docker) :
        // en cas de verrou SQLite, on attend jusqu'à 5 secondes plutôt que d'échouer
        self::$dbConnectLogs->exec('PRAGMA busy_timeout = 5000;');
        (new LogsInitialiser())->exeStructure();
    }

    /**
     * Permets de récupérer la connexion à la base de données.
     * Si la connexion n'est pas encore initialisée, elle est créée automatiquement.
     *
     * @return PDO
     * @throws Exception Si le type de base de données n'est pas valide
     */
    public static function getConnect(): PDO
    {
        if (self::$dbConnectLogs === null) {
            new self();
        }
        return self::$dbConnectLogs;
    }

    /**
     * Permets d'enregistrer un log dans la base de données
     *
     * @param string $eventDesc Description de l'événement à enregistrer
     * @return int Identifiant du log enregistré
     */
    public static function addLog(string $eventDesc): int
    {
        $pdo = self::getConnect();
        $stmt = $pdo->prepare("INSERT INTO serv_logs (event_desc) VALUES (:event_desc)");
        $stmt->bindParam(':event_desc', $eventDesc, PDO::PARAM_STR);
        $stmt->execute();

        return (int) $pdo->lastInsertId();
    }

    /**
     * Permets de mettre à jour la description d'un log enregistré
     * (utilisée par HttpRequestLogger pour compléter une requête
     * en fin d'exécution : statut final, temps et mémoire)
     *
     * @param int $id Identifiant du log à mettre à jour
     * @param string $eventDesc Nouvelle description de l'événement
     * @return void
     */
    public static function updateLog(int $id, string $eventDesc): void
    {
        $stmt = self::getConnect()->prepare("UPDATE serv_logs SET event_desc = :event_desc WHERE id = :id");
        $stmt->bindParam(':event_desc', $eventDesc, PDO::PARAM_STR);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * Permets de récupérer les logs enregistrés, du plus récent au plus ancien.
     * L'événement (event_desc) est décodé : s'il s'agit d'un JSON, le tableau
     * décodé est retourné, sinon le texte brut est disponible dans la clé 'raw'.
     *
     * Filtres disponibles :
     * - method : méthode HTTP (GET, POST, ...)
     * - status : code statut complet (500) ou famille de code statut (2, 3, 4 ou 5 pour 2xx, 3xx, 4xx, 5xx)
     * - search : recherche textuelle dans l'événement
     * - ip : adresse IP du client
     * - sapi : SAPI ayant servi la requête (cli-server, frankenphp, ...)
     * - url : fragment du chemin de la requête
     * - token : identifiant du log
     * - from / until : bornes de date (YYYY-MM-DD, heure locale)
     *
     * @param int $limit Nombre de logs à récupérer
     * @param int $offset Décalage pour la pagination
     * @param array<string, string|null> $filters Filtres optionnels
     * @return array<int, array<string, mixed>> Liste des logs (id, event_date, event, profiled :
     *         la requête a un profil de code)
     */
    public static function getLogs(int $limit = 20, int $offset = 0, array $filters = []): array
    {
        [$where, $params] = self::buildFilters($filters);

        $stmt = self::getConnect()->prepare(
            'SELECT id, event_date, event_desc, '
            . '(SELECT COUNT(*) FROM serv_code_profiles WHERE request_id = serv_logs.id) AS profiled '
            . 'FROM serv_logs' . $where
            . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $logs = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $event = json_decode((string) $row['event_desc'], true);
            $logs[] = [
                'id' => (int) $row['id'],
                'event_date' => $row['event_date'],
                'event' => (is_array($event) === true ? $event : ['raw' => (string) $row['event_desc']]),
                'profiled' => ((int) $row['profiled'] > 0),
            ];
        }

        return $logs;
    }

    /**
     * Permets de compter le nombre total de logs enregistrés,
     * en tenant compte des mêmes filtres que getLogs()
     *
     * @param array<string, string|null> $filters Filtres optionnels
     * @return int Nombre total de logs
     */
    public static function countLogs(array $filters = []): int
    {
        [$where, $params] = self::buildFilters($filters);

        $stmt = self::getConnect()->prepare('SELECT COUNT(*) FROM serv_logs' . $where);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Permets de compter les logs par famille de code statut (2xx à 5xx),
     * en tenant compte des filtres sauf celui sur le statut
     *
     * @param array<string, string|null> $filters Filtres optionnels
     * @return array<string, int> Nombre de logs par famille ('2', '3', '4', '5')
     */
    public static function countByStatusFamily(array $filters = []): array
    {
        $counts = [];
        foreach (['2', '3', '4', '5'] as $family) {
            $counts[$family] = self::countLogs(['status' => $family] + $filters);
        }

        return $counts;
    }

    /**
     * Construit la clause WHERE et les paramètres SQL correspondant aux filtres
     *
     * @param array<string, string|null> $filters Filtres optionnels
     * @return array{0: string, 1: array<string, string>} Clause WHERE (avec un préfixe espace) et paramètres
     */
    private static function buildFilters(array $filters): array
    {
        $where = [];
        $params = [];

        if (empty($filters['method']) === false) {
            $where[] = "event_desc LIKE :method ESCAPE '\\'";
            $params[':method'] = '%"method":"' . $filters['method'] . '"%';
        }

        if (empty($filters['status']) === false) {
            $where[] = "event_desc LIKE :status ESCAPE '\\'";
            $params[':status'] = '%"status_code":"' . $filters['status'] . '%';
        }

        if (empty($filters['search']) === false) {
            $where[] = "event_desc LIKE :search ESCAPE '\\'";
            $params[':search'] = '%' . self::escapeLike($filters['search']) . '%';
        }

        if (empty($filters['ip']) === false) {
            $where[] = "event_desc LIKE :ip ESCAPE '\\'";
            $params[':ip'] = '%"ip_port":"' . self::escapeLike($filters['ip']) . '%';
        }

        if (empty($filters['sapi']) === false) {
            $where[] = "event_desc LIKE :sapi ESCAPE '\\'";
            $params[':sapi'] = '%"sapi":"' . self::escapeLike($filters['sapi']) . '"%';
        }

        if (empty($filters['url']) === false) {
            // Le chemin est stocké encodé en JSON (ex. "/" devient "\/")
            $where[] = "event_desc LIKE :url ESCAPE '\\'";
            $params[':url'] = '%"path":"%' . self::escapeLike(substr((string) json_encode($filters['url']), 1, -1)) . '%';
        }

        if (empty($filters['token']) === false) {
            $where[] = 'id = :token';
            $params[':token'] = $filters['token'];
        }

        if (empty($filters['from']) === false) {
            $where[] = "date(event_date, 'localtime') >= :from";
            $params[':from'] = $filters['from'];
        }

        if (empty($filters['until']) === false) {
            $where[] = "date(event_date, 'localtime') <= :until";
            $params[':until'] = $filters['until'];
        }

        return [
            (count($where) === 0 ? '' : ' WHERE ' . implode(' AND ', $where)),
            $params,
        ];
    }

    /**
     * Échappe les caractères spéciaux d'un motif LIKE (ESCAPE '\')
     *
     * @param string $value Valeur à échapper
     * @return string
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Permets de récupérer les requêtes SQL exécutées pendant une requête HTTP
     * (rattachées par le token du log de la requête), de la plus ancienne à la
     * plus récente
     *
     * @param int $tokenId Identifiant du log de la requête HTTP
     * @return array<int, array<string, mixed>> Liste des requêtes
     *         (id, query, duration_ms, rows_count, has_params, server, event_date)
     */
    public static function getSqlQueries(int $tokenId): array
    {
        $stmt = self::getConnect()->prepare(
            'SELECT id, query, duration_ms, rows_count, params IS NOT NULL AS has_params, server, event_date '
            . 'FROM serv_sql_logs WHERE request_id = :request_id ORDER BY id ASC'
        );
        $stmt->bindValue(':request_id', $tokenId, PDO::PARAM_INT);
        $stmt->execute();

        $queries = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $queries[] = [
                'id' => (int) $row['id'],
                'query' => (string) $row['query'],
                'duration_ms' => (float) $row['duration_ms'],
                'rows_count' => ($row['rows_count'] === null ? null : (int) $row['rows_count']),
                'has_params' => ((int) $row['has_params'] === 1),
                'server' => (string) $row['server'],
                'event_date' => $row['event_date'],
            ];
        }

        return $queries;
    }

    /**
     * Permets de récupérer une requête SQL enregistrée (par son identifiant),
     * avec les valeurs de ses paramètres et son nombre d'exécutions pendant la
     * même requête HTTP (requêtes identiques), utilisée par l'analyse EXPLAIN du profiler
     *
     * @param int $sqlId Identifiant de la requête SQL (table serv_sql_logs)
     * @return array{id: int, request_id: int, query: string, duration_ms: float, rows_count: int|null,
     *         params: array<int, array{name: int|string, value: mixed, type: int}>, executions: int,
     *         server: string, event_date: string|null}|null Requête SQL, null si elle n'existe pas
     */
    public static function getSqlQuery(int $sqlId): ?array
    {
        $stmt = self::getConnect()->prepare(
            'SELECT s.id, s.request_id, s.query, s.duration_ms, s.rows_count, s.params, s.server, s.event_date, '
            . '(SELECT COUNT(*) FROM serv_sql_logs c WHERE c.request_id = s.request_id AND c.query = s.query) '
            . 'AS executions FROM serv_sql_logs s WHERE s.id = :id'
        );
        $stmt->bindValue(':id', $sqlId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        // Libère le curseur : voir getCodeProfile()
        $stmt->closeCursor();
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'request_id' => (int) $row['request_id'],
            'query' => (string) $row['query'],
            'duration_ms' => (float) $row['duration_ms'],
            'rows_count' => ($row['rows_count'] === null ? null : (int) $row['rows_count']),
            'params' => SqlQueryLogger::decodeParams($row['params']),
            'executions' => (int) $row['executions'],
            'server' => (string) $row['server'],
            'event_date' => ($row['event_date'] === null ? null : (string) $row['event_date']),
        ];
    }

    /**
     * Permets de compter les requêtes SQL exécutées pendant une requête HTTP
     *
     * @param int $tokenId Identifiant du log de la requête HTTP
     * @return int Nombre de requêtes SQL
     */
    public static function countSqlQueries(int $tokenId): int
    {
        $stmt = self::getConnect()->prepare(
            'SELECT COUNT(*) FROM serv_sql_logs WHERE request_id = :request_id'
        );
        $stmt->bindValue(':request_id', $tokenId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Permets de regrouper les requêtes SQL exécutées pendant une requête HTTP :
     * chaque requête identique est agrégée avec son nombre d'exécutions et son
     * temps cumulé (Exemple : 5 exécutions d'un même SELECT)
     *
     * @param int $tokenId Identifiant du log de la requête HTTP
     * @return array<int, array{query: string, count: int, duration_ms: float}>
     *         Groupes triés du plus grand nombre d'exécutions au plus petit
     */
    public static function getSqlGroups(int $tokenId): array
    {
        $stmt = self::getConnect()->prepare(
            'SELECT query, COUNT(*) AS count, SUM(duration_ms) AS duration_ms '
            . 'FROM serv_sql_logs WHERE request_id = :request_id '
            . 'GROUP BY query ORDER BY count DESC, duration_ms DESC'
        );
        $stmt->bindValue(':request_id', $tokenId, PDO::PARAM_INT);
        $stmt->execute();

        $groups = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $groups[] = [
                'query' => (string) $row['query'],
                'count' => (int) $row['count'],
                'duration_ms' => round((float) $row['duration_ms'], 1),
            ];
        }

        return $groups;
    }

    /**
     * Permets de récupérer le profil de code d'une requête HTTP (rattaché par
     * le token du log de la requête), enregistré par CodeProfileLogger
     *
     * @param int $tokenId Identifiant du log de la requête HTTP
     * @param bool $withData true pour décompresser aussi les données complètes (clé data)
     * @return array<string, mixed>|null Profil (driver, period_ms, samples, wall_ms, peak_mb,
     *         functions_count, top, event_date, data), null si la requête n'a pas de profil
     */
    public static function getCodeProfile(int $tokenId, bool $withData = false): ?array
    {
        $stmt = self::getConnect()->prepare(
            'SELECT driver, period_ms, samples, wall_ms, peak_mb, functions_count, top_json, event_date'
            . ($withData === true ? ', data' : '')
            . ' FROM serv_code_profiles WHERE request_id = :request_id'
        );
        $stmt->bindValue(':request_id', $tokenId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        // Libère le curseur dès la ligne lue : tant qu'il reste ouvert, SQLite garde
        // un verrou de lecture sur la base et bloque toute écriture d'une autre
        // connexion. La libération à la destruction de $stmt ne suffit pas : une
        // exception levée plus loin (profil corrompu, voir uncompress()) peut
        // garder ce contexte en mémoire, par exemple avec Xdebug en mode develop
        $stmt->closeCursor();
        if ($row === false) {
            return null;
        }

        $profile = [
            'driver' => (string) $row['driver'],
            'period_ms' => (float) $row['period_ms'],
            'samples' => (int) $row['samples'],
            'wall_ms' => (float) $row['wall_ms'],
            'peak_mb' => ($row['peak_mb'] === null ? null : (float) $row['peak_mb']),
            'functions_count' => (int) $row['functions_count'],
            'top' => json_decode((string) $row['top_json'], true) ?: [],
            'event_date' => $row['event_date'],
        ];

        if ($withData === true) {
            $raw = self::uncompress((string) $row['data']);
            $data = ($raw === null ? null : json_decode($raw, true));
            $profile['data'] = (is_array($data) === true ? $data : []);
        }

        return $profile;
    }

    /**
     * Décompresse les données d'un profil de code (gzcompress)
     * Un profil corrompu ne doit pas faire échouer le profiler : l'erreur
     * de gzuncompress() est convertie en exception puis envoyée dans les logs PHP
     *
     * @param string $payload Données compressées
     * @return string|null Données décompressées, null si elles sont invalides
     */
    private static function uncompress(string $payload): ?string
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $raw = gzuncompress($payload);
        } catch (\ErrorException $exception) {
            error_log('[EduFramework Profiler] Profil illisible : ' . $exception->getMessage());
            $raw = false;
        } finally {
            restore_error_handler();
        }

        return ($raw === false ? null : $raw);
    }
}
