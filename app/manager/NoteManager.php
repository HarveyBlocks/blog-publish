<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use app\util\Exceptions;
use app\util\Logger;
use app\util\ManagerUtil;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/CategoryManager.php";
require_once __DIR__ . "/RoleManager.php";
require_once __DIR__ . "/../pojo/enums/Role.php";
require_once __DIR__ . "/../pojo/enums/NoteType.php";
require_once __DIR__ . "/../util/ManagerUtil.php";

class NoteManager {
    private PDO $pdo;
    private Logger $logger;
    private CategoryManager $categoryManager;
    private RoleManager $roleManager;

    /**
     * 初始化管理器，建立依赖与表结构
     *
     * @param ApplicationContext $context 应用上下文
     * @return void
     */
    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("NoteManager");
        $this->categoryManager = $context->getCategoryManager();
        $this->roleManager = $context->getRoleManager();
        $this->initTable();
    }

    /**
     * 创建笔记表与索引
     *
     * 字段：
     * - id TEXT 主键
     * - create_time INTEGER
     * - reminder_time INTEGER 可空，Unix 时间戳（秒）
     * - type INTEGER 非空，使用枚举 NoteType 的数值
     * - deleted INTEGER 非空，0/1 逻辑删除
     *
     * 索引：
     * - idx_note_created (create_time)
     * - idx_note_reminder (reminder_time)
     *
     * @return void
     */
    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_note (
                id TEXT PRIMARY KEY,
                create_time INTEGER NOT NULL,
                reminder_time INTEGER NULL,
                type INTEGER NOT NULL,
                deleted INTEGER NOT NULL DEFAULT 0
            );
        ");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_note_created ON tb_note(create_time)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_note_reminder ON tb_note(reminder_time)");
    }

    /**
     * 依据ID查询粗略信息（未删除）
     *
     * @param string $noteId 笔记ID，非空字符串
     * @return array{id:string,create_time:int,reminder_time:?string,type:int,deleted:int}
     * @throws ServerException 400 参数错误；404 未找到
     */
    public function findById(string $noteId): array {
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $stmt = $this->pdo->prepare("
            SELECT id, create_time, reminder_time, type, deleted
            FROM tb_note
            WHERE id = :id AND deleted = 0
            LIMIT 1
        ");
        $stmt->execute(["id" => $noteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的笔记");
        }
        return [
            "id" => (string)$row["id"],
            "create_time" => (int)$row["create_time"],
            "reminder_time" => $row["reminder_time"] !== null ? (int)$row["reminder_time"] : null,
            "type" => (int)$row["type"],
            "deleted" => (int)$row["deleted"],
        ];
    }

    /**
     * 依据IDs批量查询粗略信息（未删除）
     *
     * @param array<string> $noteIds ID 列表；空列表返回空结果
     * @return array<int,array{id:string,create_time:int,reminder_time:?string,type:int,deleted:int}>
     * @throws ServerException 400 参数错误
     */
    public function findByIds(array $noteIds): array {
        if (!is_array($noteIds)) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "需要提供ID列表");
        }
        if (count($noteIds) === 0) return [];
        $placeholders = ManagerUtil::placeholders(count($noteIds));
        $sql = "
            SELECT id, create_time, reminder_time, type, deleted
            FROM tb_note
            WHERE deleted = 0 AND id IN ($placeholders)
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($noteIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(function ($r) {
            return [
                "id" => (string)$r["id"],
                "create_time" => (int)$r["create_time"],
                "reminder_time" => $r["reminder_time"] !== null ? (int)$r["reminder_time"] : null,
                "type" => (int)$r["type"],
                "deleted" => (int)$r["deleted"],
            ];
        }, $rows);
    }

    /**
     * 简单插入存储
     *
     * @param array{id:string,createTime:string|int,type:int,reminderTime:?int,deleted?:int} $entity
     * @return void
     * @throws ServerException 400 参数错误；409 重复ID
     */
    public function save(array $entity): void {
        $id = $entity["id"] ?? "";
        $createTime = $entity["createTime"] ?? "";
        $type = $entity["type"] ?? null;
        $reminderTime = $entity["reminderTime"] ?? null;
        $deleted = (int)($entity["deleted"] ?? 0);
        Exceptions::requireNotBlank($id, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank((string)$createTime, "需要提供创建日期", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireExist($type, "需要提供笔记类型", HttpResponseCode::BAD_REQUEST);
        $createTs = is_int($createTime) ? $createTime : (int)strtotime($createTime . " 00:00:00");
        $typeEnum = is_int($type) ? NoteType::tryFrom($type) : ($type instanceof NoteType ? $type : null);
        if ($typeEnum === null) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "非法的笔记类型");
        }
        $stmt = $this->pdo->prepare("
            INSERT OR IGNORE INTO tb_note(id, create_time, reminder_time, type, deleted)
            VALUES(:id, :create_time, :reminder_time, :type, :deleted)
        ");
        $stmt->execute([
            "id" => $id,
            "create_time" => $createTs,
            "reminder_time" => $reminderTime,
            "type" => $typeEnum->value,
            "deleted" => $deleted,
        ]);
        if ($stmt->rowCount() === 0) {
            $this->logger->error("保存笔记失败(重复ID), 笔记: $id");
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "笔记ID重复");
        }
    }

    /**
     * 设置提醒时间
     *
     * 规则来源于 DAO 与 Model：
     * - 仅作者可设置提醒时间（Role::AUTHOR）
     * - 私密分类不允许设置提醒（使用 CategoryManager::isChildOrSelf）
     * - reminderTime 为 null 表示取消提醒
     * - 如果 reminderTime 早于当前时间，忽略更新（无异常）
     * - 更新仅作用于未删除的笔记
     *
     * @param string $userId 用户ID，非空
     * @param array{noteId:string,reminderTime:?int} $dto
     * @return void
     * @throws ServerException 400 参数错误；403 权限不足；404 分类/角色不存在
     */
    public function setReminderTime(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? null;
        $reminderTime = $dto["reminderTime"] ?? null;
        // 权限与分类校验
        $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "需要访问该笔记的权限", HttpResponseCode::FORBIDDEN);
        /** @var Role $role */
        $role = $entity["role"];
        Exceptions::requireTrue($role === Role::AUTHOR, "需要作者权限才能更改提醒时间", HttpResponseCode::FORBIDDEN);
        $categoryId = (string)$entity["categoryId"];
        $isPriv = $this->categoryManager->isPrivateOrDescendant($userId, $categoryId);
        Exceptions::requireTrue(!$isPriv, "私密和通知不允许同时", HttpResponseCode::FORBIDDEN);

        // 取消提醒
        if ($reminderTime === null) {
            $stmt = $this->pdo->prepare("
                UPDATE tb_note
                SET reminder_time = NULL
                WHERE id = :id AND deleted = 0
            ");
            $stmt->execute(["id" => $noteId]);
            return;
        }
        $now = time();
        $rt = (int)$reminderTime;
        if ($rt <= $now) {
            return;
        }
        $stmt = $this->pdo->prepare("
            UPDATE tb_note
            SET reminder_time = :rt
            WHERE id = :id AND deleted = 0
        ");
        $stmt->execute(["rt" => $rt, "id" => $noteId]);
    }
}
