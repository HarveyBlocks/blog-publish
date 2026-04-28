<?php

namespace app\manager;

use app\ApplicationContext;
use PDO;

class ShareHistoryManager {
    private PDO $pdo;
    private string $colCreateTime = 'create_time';

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->initTable();
        $this->detectColumn();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_share_history (
                user_id TEXT NOT NULL,
                token TEXT NOT NULL,
                create_time TEXT NOT NULL,
                PRIMARY KEY(user_id, token, create_time)
            );
        ");
    }

    private function detectColumn(): void {
        $stmt = $this->pdo->query("PRAGMA table_info('tb_share_history')");
        $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $names = array_map(fn($r) => (string)$r['name'], $cols);
        if (in_array('create_time', $names, true)) {
            $this->colCreateTime = 'create_time';
            return;
        }
        if (in_array('create_date', $names, true)) {
            $this->colCreateTime = 'create_date';
            return;
        }
        // Fallback: ensure table has expected column
        $this->colCreateTime = 'create_time';
    }

    /**
     * 记录一次分享 fork 行为
     * @param string $userId 当前登录用户ID
     * @param string $token 分享令牌
     * @return void
     */
    public function record(string $userId, string $token): void {
        $sql = "INSERT INTO tb_share_history(user_id, token, {$this->colCreateTime}) VALUES(:user_id, :token, :time)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $userId, "token" => $token, "time" => time()]);
    }

    /**
     * 批量记录分享 fork 行为
     * @param string $userId 当前登录用户ID
     * @param array<int,string> $tokens 分享令牌数组
     * @return void
     */
    public function batchRecord(string $userId, array $tokens): void {
        if (empty($tokens)) return;
        $date = time();
        $values = [];
        $params = [];
        foreach ($tokens as $token) {
            $values[] = "(?, ?, ?)";
            $params[] = $userId;
            $params[] = $token;
            $params[] = $date;
        }
        $chunks = array_chunk($values, 500);
        $paramsChunks = array_chunk($params, 500 * 3);

        foreach ($chunks as $i => $chunk) {
            $v = implode(", ", $chunk);
            $sql = "INSERT OR IGNORE INTO tb_share_history(user_id, token, {$this->colCreateTime}) VALUES $v";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($paramsChunks[$i]);
        }
    }
}
