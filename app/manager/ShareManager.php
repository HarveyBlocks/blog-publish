<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\pojo\enums\Role;
use app\util\Exceptions;
use app\util\Logger;
use app\util\ManagerUtil;
use app\util\UUID;
use Exception;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../util/UUID.php";
require_once __DIR__ . "/../util/ManagerUtil.php";
require_once __DIR__ . "/RoleManager.php";
require_once __DIR__ . "/CategoryManager.php";
require_once __DIR__ . "/TagManager.php";
require_once __DIR__ . "/NoteManager.php";
require_once __DIR__ . "/DispatchManager.php";
require_once __DIR__ . "/../pojo/enums/Role.php";

class ShareManager {
    private PDO $pdo;
    private Logger $logger;
    private RoleManager $roleManager;
    private CategoryManager $categoryManager;
    private TagManager $tagManager;
    private NoteManager $noteManager;
    private DispatchManager $dispatchManager;
    private ShareHistoryManager $shareHistoryManager;
    private UserManager $userManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("ShareManager");
        $this->roleManager = $context->getRoleManager();
        $this->categoryManager = $context->getCategoryManager();
        $this->tagManager = $context->getTagManager();
        $this->noteManager = $context->getNoteManager();
        $this->dispatchManager = $context->getDispatchManager();
        $this->shareHistoryManager = $context->getShareHistoryManager();
        $this->userManager = $context->getUserManager();
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_share (
                id TEXT PRIMARY KEY,
                note_id TEXT NOT NULL,
                role INTEGER NOT NULL,
                expire INTEGER NULL
            );
        ");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_share_note ON tb_share(note_id)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_share_expire ON tb_share(expire)");
    }

    /**
     * 单个 Fork
     *
     * @param string $userId 目标用户ID
     * @param string $token 分享令牌
     * @return array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?string,contentPieces:array<string>}
     * @throws ServerException 400 参数错误；404 分享无效；404 作者不存在；403 权限不足
     * @throws Exception
     */
    public function fork(string $userId, string $token): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($token, "需要提供分享令牌", HttpResponseCode::BAD_REQUEST);
        $share = $this->findShare($token);
        Exceptions::requireExist($share, "分享无效或已过期");
        $noteId = $share["noteId"];
        $authorId = $this->roleManager->findAuthor($noteId);
        Exceptions::requireExist($authorId, "作者不存在或资源无效");

        if ($authorId === $userId) {
            $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
            Exceptions::requireExist($entity, "权限不存在");
            $categoryId = (string)$entity["categoryId"];
            return $this->dispatchManager->findOverviewById($userId, $categoryId, $noteId);
        }

        $authorRole = $this->roleManager->queryRoleEntity($authorId, $noteId);
        Exceptions::requireExist($authorRole, "作者权限不存在");
        $authorCategoryId = (string)$authorRole["categoryId"];
        $categoryId = $this->categoryManager->copyCategoryTo($userId, $authorCategoryId);
        $this->tagManager->copyTags($userId, $authorId, $noteId);
        $this->roleManager->upsert($noteId, $categoryId, Role::from((int)$share["role"]));
        $this->shareHistoryManager->record($userId, $token);
        return $this->dispatchManager->findOverviewById($userId, $categoryId, $noteId);
    }

    /**
     * 查找未过期的分享
     *
     * @param string $token 分享令牌
     * @return array{token:string,noteId:string,role:int}|null
     */
    public function findShare(string $token): ?array {
        Exceptions::requireNotBlank($token, "需要分享的token");
        $now = time();
        $sql = "
            SELECT id AS token, note_id, role
            FROM tb_share
            WHERE id = :token
              AND (expire IS NULL OR expire > :now)
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["token" => $token, "now" => $now]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        Exceptions::requireTrue($row, "未找到有效分享或已过期, 令牌: $token", HttpResponseCode::NOT_FOUND);
        return [
            "token" => (string)$row["token"],
            "noteId" => (string)$row["note_id"],
            "role" => (int)$row["role"],
        ];
    }

    /**
     * 批量 Fork
     *
     * @param string $userId 目标用户ID
     * @param array<string> $tokens 分享令牌集合
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?string,contentPieces:array<string}}>
     */
    public function forkAll(string $userId, array $tokens): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        if (count($tokens) === 0) return [];
        $shares = $this->findShares($tokens);
        if (count($shares) === 0) return [];
        $noteIds = array_values(array_map(fn($s) => $s["noteId"], $shares));
        $authorMap = $this->roleManager->findAuthors($noteIds);
        $filtered = array_filter($shares, fn($s) => ($authorMap[$s["noteId"]] ?? null) !== $userId);
        if (count($filtered) === 0) return [];

        $placeholders = ManagerUtil::placeholders(count($noteIds));
        $sql = "
            SELECT r.note_id, r.category_id, c.user_id
            FROM tb_role r
            JOIN tb_category c ON c.id = r.category_id
            WHERE r.note_id IN ($placeholders)
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($noteIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $authorCategoryByNote = [];
        foreach ($rows as $r) {
            $nid = (string)$r["note_id"];
            $uid = (string)$r["user_id"];
            if (($authorMap[$nid] ?? null) === $uid) {
                $authorCategoryByNote[$nid] = (string)$r["category_id"];
            }
        }

        $sharesByAuthorCat = [];
        foreach ($filtered as $s) {
            $nid = $s["noteId"];
            $aid = $authorMap[$nid] ?? null;
            if ($aid === null) continue;
            $authorCategoryId = $authorCategoryByNote[$nid] ?? null;
            if ($authorCategoryId === null) continue;
            $sharesByAuthorCat[$authorCategoryId][] = $s;
        }

        if (empty($sharesByAuthorCat)) return [];

        $roleDtos = [];
        $tokensToRecord = [];
        $resultCategoryMap = [];
        $noteIdMapForTags = [];

        foreach ($sharesByAuthorCat as $authCatId => $groupShares) {
            $categoryId = $this->categoryManager->copyCategoryTo($userId, $authCatId);
            $catInfo = $this->categoryManager->findById($userId, $categoryId);

            foreach ($groupShares as $s) {
                $nid = $s["noteId"];
                $roleDtos[] = [
                    'noteId' => $nid,
                    'categoryId' => $categoryId,
                    'role' => (int)$s["role"]
                ];
                $tokensToRecord[] = $s["token"];
                $noteIdMapForTags[$nid] = $nid;

                $resultCategoryMap[$nid] = [
                    'id' => $categoryId,
                    'path' => $catInfo['path'],
                    'userId' => $userId
                ];
            }
        }

        $this->roleManager->batchUpsert($roleDtos);
        $this->shareHistoryManager->batchRecord($userId, $tokensToRecord);

        $tagsByAuthor = [];
        foreach ($noteIdMapForTags as $nid => $_) {
            $aid = $authorMap[$nid];
            $tagsByAuthor[$aid][$nid] = $nid;
        }
        foreach ($tagsByAuthor as $aid => $nids) {
            $this->tagManager->batchCopyTags($userId, $aid, $nids);
        }

        return $this->dispatchManager->wrapWithCategoryMap($userId, $resultCategoryMap);
    }

    /**
     * 批量查找未过期的分享
     *
     * @param array<string> $tokens 分享令牌集合
     * @return array<int,array{token:string,noteId:string,role:int}>
     */
    public function findShares(array $tokens): array {
        if (count($tokens) === 0) return [];
        $now = time();
        $placeholders = ManagerUtil::placeholders(count($tokens));
        $sql = "
            SELECT id AS token, note_id, role
            FROM tb_share
            WHERE id IN ($placeholders)
              AND (expire IS NULL OR expire > :now)
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([...$tokens, "now" => $now]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn($r) => [
            "token" => (string)$r["token"],
            "noteId" => (string)$r["note_id"],
            "role" => (int)$r["role"],
        ], $rows);
    }

    public function share(string $userId, array $dto): string {
        $privateVisitable = false;
        $privatePassword = $dto['privatePassword'] ?? null;
        if ($privatePassword !== null) {
            $privateVisitable = $this->userManager->verifyPrivatePassword($userId, $privatePassword);
        }

        $sql = "
            SELECT r.note_id
            FROM tb_role r
            JOIN tb_category c ON c.id = r.category_id
            WHERE r.note_id = :noteId
              AND c.user_id = :userId
              AND r.role = :authorRole
              AND (:privateVisitable = 1 OR c.path NOT LIKE :privatePath)
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'noteId' => $dto['noteId'],
            'userId' => $userId,
            'authorRole' => Role::AUTHOR->value,
            'privateVisitable' => $privateVisitable ? 1 : 0,
            'privatePath' => '/私密%'
        ]);

        $noteId = $stmt->fetchColumn();
        // Strict following: the pseudo code assigns the result to noteIds but doesn't explicitly check it.
        // However, functionally, if the select fails, we shouldn't insert.
        // I will add a check because it's a security requirement implied by the query.
        Exceptions::requireTrue($noteId !== false, "无法分享: 无权限或笔记不存在");

        $id = UUID::generate();
        $expire = null;
        if (!empty($dto['time'])) {
            $expire = time() + (int)$dto['time'];
        }

        $sqlInsert = "INSERT INTO tb_share(id, note_id, role, expire) VALUES (:id, :noteId, :role, :expire)";
        $stmtInsert = $this->pdo->prepare($sqlInsert);
        $stmtInsert->execute([
            'id' => $id,
            'noteId' => $dto['noteId'],
            'role' => (int)$dto['role'],
            'expire' => $expire
        ]);

        return $id;
    }

    public function batchInsertTokens(array $noteIds, int $roleVal, ?int $expire): array {
        $tokens = array_map(fn() => UUID::generate(), $noteIds);
        $values = ManagerUtil::repeatTuples(count($noteIds), 4);
        $sql = "INSERT INTO tb_share(id, note_id, role, expire) VALUES $values";
        $params = [];
        for ($i = 0; $i < count($noteIds); $i++) {
            $params[] = $tokens[$i];
            $params[] = $noteIds[$i];
            $params[] = $roleVal;
            $params[] = $expire;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        for ($i = 0; $i < count($noteIds); $i++) {
            $rows[] = ["token" => $tokens[$i], "noteId" => $noteIds[$i], "role" => $roleVal, "expire" => $expire];
        }
        return $rows;
    }

}
