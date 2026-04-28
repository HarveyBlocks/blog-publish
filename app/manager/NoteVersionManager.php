<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\pojo\enums\Role;
use app\pojo\vo\Range;
use app\util\Exceptions;
use app\util\Logger;
use app\util\UUID;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../util/UUID.php";
require_once __DIR__ . "/RoleManager.php";
require_once __DIR__ . "/TagManager.php";
require_once __DIR__ . "/../pojo/enums/Role.php";
require_once __DIR__ . "/../util/ManagerUtil.php";
require_once __DIR__ . "/../pojo/vo/Range.php";

class NoteVersionManager {
    private PDO $pdo;
    private Logger $logger;
    private RoleManager $roleManager;
    private TagManager $tagManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("NoteVersionManager");
        $this->roleManager = $context->getRoleManager();
        $this->tagManager = $context->getTagManager();
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_note_version (
                id TEXT PRIMARY KEY,
                version INTEGER NOT NULL,
                note_id TEXT NOT NULL,
                user_id TEXT NOT NULL,
                comment TEXT NULL,
                title TEXT NULL,
                content TEXT NULL,
                modified_time INTEGER NOT NULL
            );
        ");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_note_version_note ON tb_note_version(note_id)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_note_version_note_version ON tb_note_version(note_id, version)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_note_version_note_user ON tb_note_version(note_id, user_id)");
    }

    /**
     * 保存一个版本记录
     *
     * @param array{id:string,version:int,noteId:string,userId:string,comment:?string,title:?string,content:?string,modifiedTime:int|string} $entity
     * @return void
     * @throws ServerException 400 参数缺失
     */
    public function save(array $entity): void {
        $id = $entity["id"] ?? null;
        $version = $entity["version"] ?? null;
        $noteId = $entity["noteId"] ?? null;
        $userId = $entity["userId"] ?? null;
        $comment = $entity["comment"] ?? null;
        $title = $entity["title"] ?? null;
        $content = $entity["content"] ?? null;
        $modifiedTime = $entity["modifiedTime"] ?? null;
        Exceptions::requireNotBlank($id, "需要提供版本ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireExist($version, "需要提供版本号", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireExist($modifiedTime, "需要提供修改时间", HttpResponseCode::BAD_REQUEST);
        $mdTs = is_int($modifiedTime) ? $modifiedTime : (int)strtotime((string)$modifiedTime . " 00:00:00");
        $stmt = $this->pdo->prepare("
            INSERT INTO tb_note_version(id, version, note_id, user_id, comment, title, content, modified_time)
            VALUES(:id, :version, :note_id, :user_id, :comment, :title, :content, :modified_time)
        ");
        $stmt->execute([
            "id" => $id,
            "version" => (int)$version,
            "note_id" => $noteId,
            "user_id" => $userId,
            "comment" => $comment,
            "title" => $title,
            "content" => $content,
            "modified_time" => $mdTs,
        ]);
    }

    /**
     * 查询某个笔记的最新版本（或不超过指定版本的最新记录）
     *
     * @param string $noteId 笔记ID
     * @param int $version 指定上限版本；-1 表示不限制
     * @return array{title:?string,content:?string,modifiedTime:?int}
     * @throws ServerException 400 参数缺失；404 版本不存在
     */
    public function latestNoteById(string $noteId, int $version = -1): array {
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $cond = $version < 0 ? "" : "AND version <= :version";
        $sql = "
            SELECT title, content, modified_time
            FROM tb_note_version
            WHERE note_id = :note_id $cond
            ORDER BY version DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $params = ["note_id" => $noteId];
        if ($version >= 0)
            $params["version"] = $version;
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的版本");
        }
        $latestMd = (int)$rows[0]["modified_time"];
        $title = null;
        $content = null;
        foreach ($rows as $r) {
            if ($title === null && $r["title"] !== null) {
                $title = (string)$r["title"];
            }
            if ($content === null && $r["content"] !== null) {
                $content = (string)$r["content"];
            }
            if ($title !== null && $content !== null) break;
        }
        return [
            "title" => $title,
            "content" => $content,
            "modifiedTime" => $latestMd,
        ];
    }

    /**
     * 批量查询多个笔记的“最新合并版本”
     *
     * - 对同一 note_id 按 version 降序遍历，取最近的非空 title 与非空 content 作“合并结果”
     * - modifiedTimeRange 为时间范围，包含边界；如果为 null 则不限制
     * - Range 规则：lower/upper 任意为 null 表示无限小/无限大；时间采用 '1970-01-01' 与 '9999-12-31'
     *
     * @param array<string> $noteIds 多个笔记ID，空列表返回空映射
     * @param Range|array{lower:?string,upper:?string}|null $modifiedTimeRange 修改时间范围（yyyy-MM-dd）
     * @return array<string,array{title:?string,content:?string,modifiedTime:int}> 映射：noteId => 最新合并结果
     */
    public function latestNotesByIds(array $noteIds, Range|array|null $modifiedTimeRange): array {
        if (count($noteIds) === 0)
            return [];
        $placeholders = \app\util\ManagerUtil::placeholders(count($noteIds));
        $condParts = [];
        $params = [...$noteIds];
        if ($modifiedTimeRange !== null) {
            [$lowerVal, $upperVal] = \app\util\ManagerUtil::normalizeDayRangeSeconds($modifiedTimeRange);
            $condParts[] = "modified_time BETWEEN ? AND ?";
            $params[] = $lowerVal;
            $params[] = $upperVal;
        }
        $cond = count($condParts) > 0 ? (" AND " . implode(" AND ", $condParts)) : "";
        $sql = "
            SELECT note_id, title, content, modified_time, version
            FROM tb_note_version
            WHERE note_id IN ($placeholders) $cond
            ORDER BY note_id, version DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return \app\util\ManagerUtil::latestMergeRowsByNote($rows);
    }

    /**
     * 查询某个笔记的全部版本历史（按版本升序）
     *
     * @param string $noteId 笔记ID
     * @return array<int,array{id:string,version:int,noteId:string,userId:string,comment:?string,title:?string,content:?string,modifiedTime:int}>
     * @throws ServerException 400 参数缺失
     */
    public function findHistoryByNoteId(string $noteId): array {
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $stmt = $this->pdo->prepare("
            SELECT id, version, note_id, user_id, comment, title, content, modified_time
            FROM tb_note_version
            WHERE note_id = :note_id
            ORDER BY version ASC
        ");
        $stmt->execute(["note_id" => $noteId]);
        return array_map(function ($r) {
            return [
                "id" => (string)$r["id"],
                "version" => (int)$r["version"],
                "noteId" => (string)$r["note_id"],
                "userId" => (string)$r["user_id"],
                "comment" => $r["comment"] !== null ? (string)$r["comment"] : null,
                "title" => $r["title"] !== null ? (string)$r["title"] : null,
                "content" => $r["content"] !== null ? (string)$r["content"] : null,
                "modifiedTime" => (int)$r["modified_time"],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * 提交一个新的内容版本（基于权限与最近版本 + 1）
     *
     * @param string $userId 用户ID
     * @param array{noteId:string,comment:string,title:?string,content:?string,tags:?array<string>} $dto 变更DTO
     * @return void
     * @throws ServerException 400 参数缺失；403 权限不足；404 无上一个版本
     */
    public function commitNoteUpdate(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? null;
        $comment = $dto["comment"] ?? null;
        $title = array_key_exists("title", $dto) ? $dto["title"] : null;
        $content = array_key_exists("content", $dto) ? $dto["content"] : null;
        $tags = $dto["tags"] ?? null;
        $latestStmt = $this->pdo->prepare("SELECT MAX(version) AS v FROM tb_note_version WHERE note_id = :note_id");
        $latestStmt->execute(["note_id" => $noteId]);
        $latest = $latestStmt->fetch(PDO::FETCH_ASSOC);
        Exceptions::requireExist($latest["v"], "不存在笔记的上一个版本, 就不能做更新, 请先创建笔记");
        $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "权限不存在");
        $role = $entity["role"];
        Exceptions::requireTrue($role === Role::AUTHOR || $role === Role::WRITE, "权限不足, 只读, 不可写", HttpResponseCode::FORBIDDEN);
        $id = UUID::generate();
        $version = ((int)$latest["v"]) + 1;
        $modifiedTime = time();
        $stmt = $this->pdo->prepare("
            INSERT INTO tb_note_version(id, version, note_id, user_id, comment, title, content, modified_time)
            VALUES(:id, :version, :note_id, :user_id, :comment, :title, :content, :modified_time)
        ");
        $stmt->execute([
            "id" => $id,
            "version" => $version,
            "note_id" => $noteId,
            "user_id" => $userId,
            "comment" => $comment,
            "title" => $title,
            "content" => $content,
            "modified_time" => $modifiedTime,
        ]);
        if ($tags !== null) {
            $this->tagManager->setTags($userId, [
                "noteId" => $noteId,
                "tags" => $tags
            ]);
        }
    }

    /**
     * 删除指定笔记中高于某版本号的历史版本
     *
     * @param string $noteId 笔记ID
     * @param int $version 版本上限；<0 时忽略
     * @return void
     */
    public function removeVersionsOver(string $noteId, int $version): void {
        if ($version < 0)
            return;
        $stmt = $this->pdo->prepare("DELETE FROM tb_note_version WHERE note_id = :note_id AND version > :version");
        $stmt->execute(["note_id" => $noteId, "version" => $version]);
    }
}

