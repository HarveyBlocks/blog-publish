<?php
declare(strict_types=1);

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\util\Exceptions;
use app\util\Logger;
use app\util\ManagerUtil;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../util/ManagerUtil.php";

class TagManager {
    private PDO $pdo;
    private Logger $logger;

    /**
     * 初始化管理器
     */
    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("TagManager");
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_tag (
                user_id TEXT NOT NULL,
                note_id TEXT NOT NULL,
                tag TEXT NOT NULL,
                PRIMARY KEY(user_id, note_id, tag)
            );
        ");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_user ON tb_tag(user_id)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_note ON tb_tag(note_id)");
    }

    /**
     * 查询当前用户所有在使用的标签
     *
     * @param string $userId 用户ID
     * @return array<string> 标签字符串列表
     */
    public function queryByNote(string $userId): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        $stmt = $this->pdo->prepare("SELECT DISTINCT tag FROM tb_tag WHERE user_id = :user_id");
        $stmt->execute(["user_id" => $userId]);
        return array_map(fn($r) => (string)$r["tag"], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * 查询用户多个笔记的标签映射
     *
     * @param string $userId 用户ID
     * @param array<string> $noteIds 多个笔记ID
     * @return array<string, array<string>> noteId => tags[]
     */
    public function queryByNotes(string $userId, array $noteIds): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        if (count($noteIds) === 0) {
            return [];
        }
        $placeholders = ManagerUtil::placeholders(count($noteIds));
        $sql = "SELECT note_id, tag FROM tb_tag WHERE user_id = ? AND note_id IN ($placeholders)";
        $params = [$userId, ...$noteIds];
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $nid = (string)$r["note_id"];
            $map[$nid] ??= [];
            $map[$nid][] = (string)$r["tag"];
        }
        return $map;
    }

    /**
     * 设置笔记的标签（覆盖原有的）
     *
     * @param string $userId 用户ID
     * @param array{noteId:string,tags:array<string>} $dto 写入DTO
     */
    public function setTags(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? "";
        $tags = $dto["tags"] ?? [];
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireTrue(is_array($tags), "需要提供标签列表", HttpResponseCode::BAD_REQUEST);

        $newTags = ManagerUtil::trimNonEmptyStrings($tags);

        // 1. 获取现有标签
        $oldTags = $this->queryByNoteId($userId, $noteId);

        // 2. 找出需要删除的
        $toDelete = array_diff($oldTags, $newTags);
        if (!empty($toDelete)) {
            $this->deleteTags($userId, ["noteId" => $noteId, "tags" => array_values($toDelete)]);
        }

        // 3. 找出需要新增的
        $toAdd = array_diff($newTags, $oldTags);
        if (!empty($toAdd)) {
            $this->addTags($userId, ["noteId" => $noteId, "tags" => array_values($toAdd)]);
        }

        $this->logger->info("同步标签成功, 用户: $userId, 笔记: $noteId, 总数: " . count($newTags));
    }

    /**
     * 查询用户某个笔记的所有标签
     *
     * @param string $userId 用户ID
     * @param string $noteId 笔记ID
     * @return array<string> 标签字符串列表
     */
    public function queryByNoteId(string $userId, string $noteId): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $stmt = $this->pdo->prepare("SELECT tag FROM tb_tag WHERE user_id = :user_id AND note_id = :note_id");
        $stmt->execute(["user_id" => $userId, "note_id" => $noteId]);
        return array_map(fn($r) => (string)$r["tag"], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * 为笔记删除标签
     *
     * @param string $userId 用户ID
     * @param array{noteId:string,tags:array<string>} $dto 写入DTO
     */
    public function deleteTags(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? "";
        $tags = $dto["tags"] ?? null;
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireTrue(is_array($tags), "需要提供标签列表", HttpResponseCode::BAD_REQUEST);
        if (count($tags) === 0) return;
        $placeholders = ManagerUtil::placeholders(count($tags));
        $sql = "DELETE FROM tb_tag WHERE user_id = ? AND note_id = ? AND tag IN ($placeholders)";
        $params = [$userId, $noteId, ...ManagerUtil::trimNonEmptyStrings($tags)];
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $this->logger->info("删除标签成功, 用户: $userId, 笔记: $noteId, 删除: " . $stmt->rowCount());
    }

    /**
     * 为笔记增加标签（忽略重复）
     *
     * @param string $userId 用户ID
     * @param array{noteId:string,tags:array<string>} $dto 写入DTO
     */
    public function addTags(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? "";
        $tags = $dto["tags"] ?? null;
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireTrue(is_array($tags), "需要提供标签列表", HttpResponseCode::BAD_REQUEST);
        $tags = ManagerUtil::trimStrings($tags);
        foreach ($tags as $tag) {
            Exceptions::requireTrue($tag !== '', "标签不能为空");
        }
        if (count($tags) === 0) return;
        $placeholders = ManagerUtil::repeatTuples(count($tags), 3);
        $sql = "INSERT OR IGNORE INTO tb_tag(user_id, note_id, tag) VALUES $placeholders";
        $params = [];
        foreach ($tags as $tag) {
            $params[] = $userId;
            $params[] = $noteId;
            $params[] = $tag;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $this->logger->info("增加标签成功, 用户: $userId, 笔记: $noteId, 提供: " . count($tags) . ", 新增: " . $stmt->rowCount());
    }

    /**
     * 从来源用户拷贝指定笔记的标签到目标用户（忽略重复）
     *
     * @param string $targetUserId 目标用户ID
     * @param string $sourceUserId 来源用户ID
     * @param string $noteId 笔记ID
     */
    public function copyTags(string $targetUserId, string $sourceUserId, string $noteId): void {
        Exceptions::requireNotBlank($targetUserId, "需要提供目标用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($sourceUserId, "需要提供来源用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($noteId, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
        $sql = "
            INSERT OR IGNORE INTO tb_tag(user_id, note_id, tag)
            SELECT ?, ?, tag
            FROM tb_tag
            WHERE user_id = ? AND note_id = ?
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$targetUserId, $noteId, $sourceUserId, $noteId]);
        $this->logger->info("拷贝标签成功, 目标用户: $targetUserId, 来源用户: $sourceUserId, 笔记: $noteId, 新增: " . $stmt->rowCount());
    }

    /**
     * 批量从来源用户拷贝指定笔记的标签到目标用户（忽略重复）
     *
     * @param string $targetUserId 目标用户ID
     * @param string $sourceUserId 来源用户ID
     * @param array<string, string> $noteIdMap 来源NoteId => 目标NoteId 映射
     */
    public function batchCopyTags(string $targetUserId, string $sourceUserId, array $noteIdMap): void {
        if (empty($noteIdMap)) return;
        $sourceNoteIds = array_keys($noteIdMap);

        $chunkSize = 500;
        $chunks = array_chunk($sourceNoteIds, $chunkSize);

        foreach ($chunks as $chunk) {
            $placeholders = ManagerUtil::placeholders(count($chunk));
            $sql = "SELECT note_id, tag FROM tb_tag WHERE user_id = ? AND note_id IN ($placeholders)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$sourceUserId, ...$chunk]);

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) continue;

            $insertValues = [];
            $insertParams = [];

            foreach ($rows as $row) {
                $srcNid = (string)$row['note_id'];
                $tagName = (string)$row['tag'];
                $targetNid = $noteIdMap[$srcNid] ?? null;

                if ($targetNid) {
                    $insertValues[] = "(?, ?, ?)";
                    $insertParams[] = $targetUserId;
                    $insertParams[] = $targetNid;
                    $insertParams[] = $tagName;
                }
            }

            if (!empty($insertValues)) {
                $insertChunks = array_chunk($insertValues, 500);
                $insertParamsChunks = array_chunk($insertParams, 500 * 3);

                for ($i = 0; $i < count($insertChunks); $i++) {
                    $v = implode(", ", $insertChunks[$i]);
                    $sql = "INSERT OR IGNORE INTO tb_tag(user_id, note_id, tag) VALUES $v";
                    $stmt = $this->pdo->prepare($sql);
                    $stmt->execute($insertParamsChunks[$i]);
                }
            }
        }
        $this->logger->info("Batch copy tags completed.");
    }

    /**
     * 查询满足所有标签的笔记ID集合
     *
     * @param string $userId 用户ID
     * @param array<string> $tags 标签列表
     * @return array<string> 满足所有标签的 noteId 列表
     */
    public function searchNoteSatisfyAllTags(string $userId, array $tags): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireTrue(is_array($tags), "需要提供标签列表", HttpResponseCode::BAD_REQUEST);
        $tags = ManagerUtil::trimNonEmptyStrings($tags);
        $uniqueTags = array_values(array_unique($tags));
        if (count($uniqueTags) === 0) return [];

        $placeholders = ManagerUtil::placeholders(count($uniqueTags));
        $sql = "
            SELECT note_id 
            FROM tb_tag 
            WHERE user_id = ? AND tag IN ($placeholders)
            GROUP BY note_id
            HAVING COUNT(DISTINCT tag) = CAST(? AS INTEGER)
        ";
        $params = array_merge([$userId], $uniqueTags, [count($uniqueTags)]);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $result = array_map(fn($r) => (string)$r["note_id"], $stmt->fetchAll(PDO::FETCH_ASSOC));
        $this->logger->info("查询满足所有标签成功, 用户: $userId, 标签数: " . count($uniqueTags) . ", 匹配数: " . count($result));
        return $result;
    }
}
