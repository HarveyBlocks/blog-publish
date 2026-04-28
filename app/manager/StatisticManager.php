<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\pojo\enums\Role;
use app\util\Exceptions;
use app\util\Logger;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../pojo/enums/Role.php";

class StatisticManager {
    private PDO $pdo;
    private Logger $logger;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("StatisticManager");
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_statistic (
                note_id TEXT NOT NULL,
                date TEXT NOT NULL,
                visit_count INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY(note_id, date)
            );
        ");
    }

    /**
     * 记录一次笔记访问（按天去重累计）
     *
     * @param string $noteId 笔记ID
     * @return void
     */
    public function visit(string $noteId): void {
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $today = date("Y-m-d");

        $stmt = $this->pdo->prepare("
                INSERT INTO tb_statistic(note_id, date, visit_count)
                VALUES(:note_id, :date, 1)
                ON CONFLICT(note_id, date) DO UPDATE SET visit_count = visit_count + 1
            ");
        $stmt->execute(["note_id" => $noteId, "date" => $today]);
    }

    /**
     * 查看热门笔记Top10
     *
     * @param string $userId 用户ID
     * @return array<int, array{note_id: string, visitCountSum: int}>
     */
    public function top(string $userId): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);

        // role == 'author' -> Role::AUTHOR->value (0)
        // deleted = 0
        $sql = "
            SELECT 
                s.note_id as note_id,
                SUM(s.visit_count) AS visit_count_sum
            FROM tb_statistic s
            JOIN tb_note n ON s.note_id = n.id
            JOIN tb_role r ON n.id = r.note_id
            JOIN tb_category c ON r.category_id = c.id
            WHERE c.user_id = :userId 
              AND n.deleted = 0 
              AND r.role = :role
            GROUP BY s.note_id
            ORDER BY visit_count_sum DESC
            LIMIT 10
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "userId" => $userId,
            "role" => Role::AUTHOR->value
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 格式化输出，确保类型正确
        return array_map(function ($row) {
            return [
                "note_id" => (string)$row["note_id"],
                "visitCountSum" => (int)$row["visit_count_sum"]
            ];
        }, $rows);

    }

    /**
     * 查看近N天的总访问量的统计信息
     *
     * @param string $userId 用户ID
     * @param int $latestDay 最近N天
     * @return array<int, array{note_id: string, dateRecode: array<int, array{date: string, visitCount: int}>}>
     */
    public function latestDay(string $userId, int $latestDay): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        if ($latestDay <= 0) {
            return [];
        }

        // 计算日期界限
        // today() - latestDay. e.g. today is 2024-01-10, latestDay=3 -> > 2024-01-07
        $dateLimit = date("Y-m-d", strtotime("-$latestDay days"));

        $sql = "
            SELECT 
                s.note_id, 
                s.date, 
                s.visit_count
            FROM tb_statistic s
            JOIN tb_note n ON s.note_id = n.id
            JOIN tb_role r ON n.id = r.note_id
            JOIN tb_category c ON r.category_id = c.id
            WHERE c.user_id = :userId 
              AND n.deleted = 0 
              AND r.role = :role
              AND s.date > :dateLimit
            ORDER BY s.note_id, s.date ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "userId" => $userId,
            "role" => Role::AUTHOR->value,
            "dateLimit" => $dateLimit
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 分组处理
        $grouped = [];
        foreach ($rows as $row) {
            $noteId = (string)$row["note_id"];
            if (!isset($grouped[$noteId])) {
                $grouped[$noteId] = [
                    "note_id" => $noteId,
                    "dateRecode" => []
                ];
            }
            $grouped[$noteId]["dateRecode"][] = [
                "date" => (string)$row["date"],
                "visitCount" => (int)$row["visit_count"]
            ];
        }

        // 返回 list
        return array_values($grouped);
    }
}
