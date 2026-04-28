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
use app\util\UUID;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../util/ManagerUtil.php";
require_once __DIR__ . "/CategoryManager.php";
require_once __DIR__ . "/RoleManager.php";
require_once __DIR__ . "/NoteManager.php";
require_once __DIR__ . "/NoteVersionManager.php";
require_once __DIR__ . "/TagManager.php";
require_once __DIR__ . "/UserManager.php";
require_once __DIR__ . "/StatisticManager.php";
require_once __DIR__ . "/../pojo/enums/Role.php";

class DispatchManager {
    private const OVERVIEW_CONTENT_LEN = 120;
    private PDO $pdo;
    private Logger $logger;
    private CategoryManager $categoryManager;
    private RoleManager $roleManager;
    private NoteManager $noteManager;
    private NoteVersionManager $noteVersionManager;
    private TagManager $tagManager;
    private UserManager $userManager;
    private StatisticManager $statisticManager;
    private ShareManager $shareManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("DispatchManager");
        $this->categoryManager = $context->getCategoryManager();
        $this->userManager = $context->getUserManager();
        $this->roleManager = $context->getRoleManager();
        $this->noteManager = $context->getNoteManager();
        $this->noteVersionManager = $context->getNoteVersionManager();
        $this->tagManager = $context->getTagManager();
        $this->statisticManager = $context->getStatisticManager();
        $this->shareManager = $context->getShareManager();
    }

    /**
     * 创建新笔记（保存Note、初始版本、绑定作者角色）
     * @param string $userId
     * @param array{title:string,categoryId:string,type:string|int,tags:array<string>,comment:?string,reminderTime:?int,content:string} $dto
     * @return string noteId
     */
    public function createNote(string $userId, array $dto): string {
        $title = $dto['title'] ?? null;
        $categoryId = $dto['categoryId'] ?? null;
        $type = $dto['type'] ?? null;
        $tags = $dto['tags'] ?? [];
        $comment = array_key_exists('comment', $dto) ? ($dto['comment'] ?? null) : null;
        $reminderTime = array_key_exists('reminderTime', $dto) ? ($dto['reminderTime'] ?? null) : null;
        $content = $dto['content'] ?? null;
        $this->categoryManager->findById($userId, $categoryId);
        $noteId = UUID::generate();
        $createTime = time();
        $typeEnum = is_int($type) ? NoteType::tryFrom($type) : (is_string($type) ? (strtolower($type) === 'markdown' ? NoteType::MARKDOWN : NoteType::RICH_TEXT) : null);
        $this->noteManager->save([
            'id' => $noteId,
            'createTime' => $createTime,
            'type' => $typeEnum,
            'reminderTime' => $reminderTime,
            'deleted' => 0,
        ]);
        $versionId = UUID::generate();
        $this->noteVersionManager->save([
            'id' => $versionId,
            'version' => 0,
            'noteId' => $noteId,
            'userId' => $userId,
            'comment' => $comment,
            'title' => $title,
            'content' => $content,
            'modifiedTime' => time(),
        ]);
        $this->roleManager->upsert($noteId, $categoryId, Role::AUTHOR);
        if (!empty($tags)) {
            $this->tagManager->addTags($userId, [
                'noteId' => $noteId,
                'tags' => $tags
            ]);
        }
        return $noteId;
    }

    /**
     * 查询笔记的所有贡献者
     *
     * @param string $userId 当前用户ID (用于权限检查)
     * @param string $noteId 笔记ID
     * @return array<array{user:array, role:string}> 贡献者列表
     */
    public function findContributors(string $userId, string $noteId): array {
        // 1. 权限检查：当前用户必须有权访问该笔记
        $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "权限不足", HttpResponseCode::FORBIDDEN);

        // 2. 获取该笔记的所有角色记录
        $roles = $this->roleManager->queryRolesByNoteId($noteId);
        if (empty($roles)) return [];

        // 3. 获取这些角色对应的用户ID
        $categoryIds = array_map(fn($r) => $r['categoryId'], $roles);
        $catToUserMap = $this->categoryManager->findUsersByCategories($categoryIds);

        // 4. 获取用户信息
        $userIds = array_values($catToUserMap);
        $userMap = $this->userManager->findByIds($userIds);

        // 5. 组装结果
        $result = [];
        foreach ($roles as $r) {
            $catId = $r['categoryId'];
            $roleValue = (int)$r['role'];

            if (!isset($catToUserMap[$catId])) continue;
            $uId = $catToUserMap[$catId];

            if (!isset($userMap[$uId])) continue;
            $userDto = $userMap[$uId];

            $roleName = match ($roleValue) {
                Role::AUTHOR->value => 'author',
                Role::WRITE->value => 'write',
                Role::READ->value => 'read',
                default => 'unknown'
            };

            $result[] = [
                'user' => $userDto,
                'role' => $roleName
            ];
        }

        return $result;
    }

    /**
     * 查询单笔记的概览信息
     *
     * @param string $userId 用户ID
     * @param string $categoryId 分类ID
     * @param string $noteId 笔记ID
     * @return array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?string,contentPieces:array<string>}
     * @throws ServerException 400 参数错误；403 权限不足；404 未找到
     */
    public function findOverviewById(string $userId, string $categoryId, string $noteId): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        $role = $this->roleManager->queryRoleByCategory($categoryId, $noteId);
        if (!$this->canRead($role)) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "权限不足");
        }
        $category = $this->categoryManager->findById($userId, $categoryId);
        $note = $this->noteManager->findById($noteId);
        $latest = $this->noteVersionManager->latestNoteById($noteId, -1);
        $tags = $this->tagManager->queryByNoteId((string)$category["user_id"], $noteId);
        $content = $latest["content"] ?? "";
        $piece = $content !== null ? mb_substr((string)$content, 0, self::OVERVIEW_CONTENT_LEN) : "";
        return [
            "id" => $noteId,
            "title" => $latest["title"],
            "categoryId" => $categoryId,
            "categoryPath" => (string)$category["path"],
            "tags" => $tags,
            "createTime" => (int)$note["create_time"],
            "modifiedTime" => $latest["modifiedTime"],
            "reminderTime" => $note["reminder_time"],
            "contentPieces" => [$piece],
        ];
    }

    private function canRead(?Role $role): bool {
        if ($role === null) return false;
        return $role === Role::AUTHOR || $role === Role::READ || $role === Role::WRITE;
    }

    /**
     * 查询私密分类下的笔记概览（需校验隐私密码）
     *
     * @param string $userId 用户ID
     * @param array{categoryId:string,privatePassword:?string} $dto DTO
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?string,contentPieces:array<string}>
     * @throws ServerException 403 隐私密码错误；406 非私密分类
     */
    public function searchPrivateNotes(string $userId, array $dto): array {
        $categoryId = $dto["categoryId"] ?? null;
        $privatePassword = $dto["privatePassword"] ?? null;
        if ($categoryId === null) {
            throw new ServerException(HttpResponseCode::NOT_ACCEPTABLE, "普通分类, 应当以普通的APi查询!");
        }
        $category = $this->categoryManager->findById($userId, $categoryId);
        $path = (string)$category["path"];
        if (!CategoryManager::isChildOrSelf($path, "/私密")) {
            throw new ServerException(HttpResponseCode::NOT_ACCEPTABLE, "普通分类, 应当以普通的APi查询!");
        }
        if (!$this->userManager->verifyPrivatePassword($userId, (string)$privatePassword)) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "隐私密码错误!");
        }
        return $this->searchNotesByCategory($userId, $categoryId);
    }

    /**
     * 查询分类下所有笔记的概览信息
     *
     * @param string $userId 用户ID
     * @param string $categoryId 分类ID
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?string,contentPieces:array<string>}>
     * @throws ServerException 400 参数错误；404 分类不存在
     */
    public function searchNotesByCategory(string $userId, string $categoryId): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($categoryId, "需要提供分类ID", HttpResponseCode::BAD_REQUEST);
        $category = $this->categoryManager->findById($userId, $categoryId);
        $noteIds = $this->roleManager->queryNoteIds($categoryId);
        if (count($noteIds) === 0) return [];
        $notes = $this->noteManager->findByIds($noteIds);
        $versionMap = $this->noteVersionManager->latestNotesByIds($noteIds, null);
        $tagMap = $this->tagManager->queryByNotes((string)$category["user_id"], $noteIds);
        $results = [];
        foreach ($notes as $n) {
            $nid = (string)$n["id"];
            $latest = $versionMap[$nid] ?? ["title" => null, "content" => null, "modifiedTime" => null];
            $content = $latest["content"] ?? "";
            $piece = $content !== null ? mb_substr((string)$content, 0, self::OVERVIEW_CONTENT_LEN) : "";
            $results[] = [
                "id" => $nid,
                "title" => $latest["title"],
                "categoryId" => $categoryId,
                "categoryPath" => (string)$category["path"],
                "tags" => $tagMap[$nid] ?? [],
                "createTime" => (int)$n["create_time"],
                "modifiedTime" => $latest["modifiedTime"],
                "reminderTime" => $n["reminder_time"],
                "contentPieces" => [$piece],
            ];
        }
        return $results;
    }

    /**
     * 查询笔记详情（含权限与作者信息）
     *
     * @param string $userId 用户ID
     * @param string $noteId 笔记ID
     * @param int $version 指定版本；-1 表示最新
     * @return array{id:string,categoryId:string,categoryPath:string,tags:array<string>,type:int,authorId:?string,role:int,createTime:int,modifiedTime:?int,reminderTime:?string,title:?string,content:?string}
     * @throws ServerException 400 参数错误；403 权限不足；404 分类/角色不存在
     */
    public function findDetailById(string $userId, string $noteId, int $version = -1): array {
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);
        $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "权限不足", HttpResponseCode::FORBIDDEN);
        $role = $entity["role"];
        if (!$this->canRead($role)) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "权限不足");
        }
        $categoryId = (string)$entity["categoryId"];
        $category = $this->categoryManager->findById($userId, $categoryId);
        $note = $this->noteManager->findById($noteId);
        $latest = $this->noteVersionManager->latestNoteById($noteId, $version);
        $authorId = $this->roleManager->findAuthor($noteId);
        $tags = $this->tagManager->queryByNoteId((string)$category["user_id"], $noteId);
        $this->statisticManager->visit($noteId);
        return [
            "id" => $noteId,
            "categoryId" => $categoryId,
            "categoryPath" => (string)$category["path"],
            "tags" => $tags,
            "type" => (int)$note["type"],
            "authorId" => $authorId,
            "role" => $role->value,
            "createTime" => (int)$note["create_time"],
            "modifiedTime" => $latest["modifiedTime"],
            "reminderTime" => $note["reminder_time"],
            "title" => $latest["title"],
            "content" => $latest["content"],
        ];
    }

    public function createTokensByNoteIds(string $userId, array $dto): array {
        $role = (int)($dto["role"] ?? \app\pojo\enums\Role::READ->value);
        $expire = $dto["expire"] ?? null;
        $privatePassword = $dto["privatePassword"] ?? null;
        $pv = $privatePassword !== null && $this->userManager->verifyPrivatePassword($userId, (string)$privatePassword) ? 1 : 0;
        $sql = "
            SELECT r.note_id
            FROM tb_role r
            JOIN tb_category c ON c.id = r.category_id
            WHERE c.user_id = :user_id
              AND r.role = :author
              AND (:pv = 1 OR c.path NOT LIKE '/私密%')
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $userId, "author" => \app\pojo\enums\Role::AUTHOR->value, "pv" => $pv]);
        $noteIds = array_map(fn($r) => (string)$r["note_id"], $stmt->fetchAll(PDO::FETCH_ASSOC));
        if (count($noteIds) === 0) return [];
        return $this->shareManager->batchInsertTokens($noteIds, $role, $expire);
    }

    /**
     * @param string $userId
     * @param array<string> $noteIds
     * @param ?string $privatePassword
     * @return array<string, array{id:string, path:string, userId:string}>
     */
    public function findCategories(string $userId, array $noteIds, ?string $privatePassword): array {
        if (empty($noteIds)) return [];

        $privateVisitable = false;
        if ($privatePassword !== null) {
            $privateVisitable = $this->userManager->verifyPrivatePassword($userId, $privatePassword);
        }

        $placeholders = ManagerUtil::placeholders(count($noteIds));
        $sql = "
            SELECT r.note_id, c.id as category_id, c.path as category_path, c.user_id
            FROM tb_category c
            JOIN tb_role r ON r.category_id = c.id
            WHERE c.user_id = ?
              AND r.note_id IN ($placeholders)
        ";

        if (!$privateVisitable) {
            $sql .= " AND c.path NOT LIKE '/私密%'";
        }

        $params = array_merge([$userId], $noteIds);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $result[(string)$row['note_id']] = [
                'id' => (string)$row['category_id'],
                'path' => (string)$row['category_path'],
                'userId' => (string)$row['user_id']
            ];
        }
        return $result;
    }

    /**
     * @param string $userId
     * @param array<string, array{id:string, path:string, userId:string}> $categoryMap
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     */
    public function wrapWithCategoryMap(string $userId, array $categoryMap): array {
        $noteIds = array_keys($categoryMap);
        if (empty($noteIds)) return [];

        $infos = [];
        foreach ($noteIds as $nid) {
            if (!isset($categoryMap[$nid])) continue;
            $cat = $categoryMap[$nid];
            $infos[] = [
                "id" => $nid,
                "categoryId" => $cat['id'],
                "categoryPath" => $cat['path']
            ];
        }

        return $this->enrichNotes($userId, $infos);
    }

    /**
     * 批量填充笔记的详情信息（版本、标签、内容片段）
     *
     * @param string $userId
     * @param array<int,array{id:string,categoryId:string,categoryPath:string,createTime?:int,reminderTime?:int}> $noteInfos
     * @param ?string $searchWord
     * @param ?array{lower:?string,upper:?string} $modifiedTimeRange
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     */
    public function enrichNotes(string $userId, array $noteInfos, ?string $searchWord = null, ?array $modifiedTimeRange = null): array {
        if (empty($noteInfos)) return [];
        $noteIds = array_map(fn($e) => (string)$e["id"], $noteInfos);

        $needsFetch = !array_key_exists('createTime', $noteInfos[0]);
        $notesMap = [];
        if ($needsFetch) {
            $notesMap = $this->noteManager->findByIds($noteIds);
        }

        $versionMap = $this->noteVersionManager->latestNotesByIds($noteIds, $modifiedTimeRange);
        $tagMap = $this->tagManager->queryByNotes($userId, $noteIds);

        $word = $searchWord !== null ? trim((string)$searchWord) : null;
        $wordLower = $word !== null ? mb_strtolower($word) : null;

        $results = [];
        foreach ($noteInfos as $info) {
            $nid = (string)$info["id"];

            $createTime = $info['createTime'] ?? ($notesMap[$nid]['create_time'] ?? 0);
            $reminderTime = $info['reminderTime'] ?? ($notesMap[$nid]['reminder_time'] ?? null);

            $latest = $versionMap[$nid] ?? ["title" => null, "content" => null, "modifiedTime" => null];
            $tags = $tagMap[$nid] ?? [];
            $content = $latest["content"] ?? "";

            $pieces = [];
            if ($wordLower !== null && $wordLower !== "") {
                $pieces = ManagerUtil::extractPieces((string)$content, $wordLower);
            }
            if (count($pieces) === 0) {
                $pieces = [$content !== null ? mb_substr((string)$content, 0, self::OVERVIEW_CONTENT_LEN) : ""];
            }

            $results[] = [
                "id" => $nid,
                "title" => $latest["title"],
                "categoryId" => (string)$info["categoryId"],
                "categoryPath" => (string)$info["categoryPath"],
                "tags" => $tags,
                "createTime" => (int)$createTime,
                "modifiedTime" => $latest["modifiedTime"],
                "reminderTime" => $reminderTime !== null ? (int)$reminderTime : null,
                "contentPieces" => $pieces,
            ];
        }
        return $results;
    }
}
