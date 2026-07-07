<?php

namespace App\Service;

use App\Core\Database;
use PDO;

class LoggerService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Log a message to the database.
     *
     * @param string $level 'INFO', 'WARNING', 'ERROR'
     * @param string $category 'AUTH', 'API', 'ADMIN', 'SYSTEM'
     * @param string $message Descriptive message
     * @param array|null $context Additional data (will be JSON encoded)
     * @param int|null $userId User ID associated with the action (optional)
     */
    public function log(string $level, string $category, string $message, ?array $context = [], ?int $userId = null): void
    {
        try {
            // IP logging removed for privacy, except where explicitly added to message by caller
            
            // MVC NOTE: The session fallback below is a known MVC violation (service reading superglobals).
            // Callers SHOULD pass $userId explicitly. This fallback will be removed in Phase 3
            // once a SessionManager/Request adapter is introduced.
            if ($userId === null && isset($_SESSION['user_id'])) {
                $userId = (int)$_SESSION['user_id'];
            }

            $pdo = $this->db->getConnection();
            $stmt = $pdo->prepare("
                INSERT INTO system_logs (level, category, message, context, user_id, created_at)
                VALUES (:level, :category, :message, :context, :user_id, NOW())
            ");

            $jsonContext = $context ? json_encode($context) : null;

            $stmt->execute([
                ':level' => strtoupper($level),
                ':category' => strtoupper($category),
                ':message' => $message,
                ':context' => $jsonContext,
                ':user_id' => $userId
            ]);
        } catch (\Exception $e) {
            // Failsafe: If logging fails, we shouldn't crash the app, but maybe write to a file or stderr
            error_log("LoggerService Failed: " . $e->getMessage());
        }
    }

    public function info(string $category, string $message, ?array $context = [], ?int $userId = null): void
    {
        $this->log('INFO', $category, $message, $context, $userId);
    }

    public function warning(string $category, string $message, ?array $context = [], ?int $userId = null): void
    {
        $this->log('WARNING', $category, $message, $context, $userId);
    }

    public function error(string $category, string $message, ?array $context = [], ?int $userId = null): void
    {
        $this->log('ERROR', $category, $message, $context, $userId);
    }

    /**
     * Retrieve logs for admin view with pagination and filtering
     */
    public function getLogs(int $limit = 50, int $offset = 0, ?string $level = null, ?string $category = null): array
    {
        $sql = "SELECT l.*, u.username 
                FROM system_logs l 
                LEFT JOIN users u ON l.user_id = u.id 
                WHERE 1=1";
        $params = [];

        if ($level && $level !== 'ALL') {
            $sql .= " AND l.level = :level";
            $params[':level'] = $level;
        }

        if ($category && $category !== 'ALL') {
            $sql .= " AND l.category = :category";
            $params[':category'] = $category;
        }

        $sql .= " ORDER BY l.created_at DESC LIMIT :limit OFFSET :offset";
        
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare($sql);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getTotalLogs(?string $level = null, ?string $category = null): int
    {
        $sql = "SELECT COUNT(*) FROM system_logs WHERE 1=1";
        $params = [];

        if ($level && $level !== 'ALL') {
             $sql .= " AND level = :level";
             $params[':level'] = $level;
        }

        if ($category && $category !== 'ALL') {
             $sql .= " AND category = :category";
             $params[':category'] = $category;
        }

        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
}
