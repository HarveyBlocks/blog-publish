<?php

namespace app\manager;

use app\ApplicationContext;
use app\pojo\vo\Range;
use app\pojo\vo\SortList;
use app\util\Logger;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../util/ManagerUtil.php";
require_once __DIR__ . "/../pojo/vo/Range.php";
require_once __DIR__ . "/../pojo/vo/SortList.php";
require_once __DIR__ . "/CategoryManager.php";
require_once __DIR__ . "/RoleManager.php";
require_once __DIR__ . "/NoteManager.php";
require_once __DIR__ . "/NoteVersionManager.php";
require_once __DIR__ . "/TagManager.php";
require_once __DIR__ . "/UserManager.php";

require_once __DIR__ . "/DispatchManager.php";

class SearchManager {
    private const OVERVIEW_CONTENT_LEN = 120;
    private PDO $pdo;
    private Logger $logger;
    private CategoryManager $categoryManager;
    private RoleManager $roleManager;
    private NoteManager $noteManager;
    private NoteVersionManager $noteVersionManager;
    private TagManager $tagManager;
    private UserManager $userManager;
    private DispatchManager $dispatchManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("SearchManager");
        $this->categoryManager = $context->getCategoryManager();
        $this->roleManager = $context->getRoleManager();
        $this->noteManager = $context->getNoteManager();
        $this->noteVersionManager = $context->getNoteVersionManager();
        $this->tagManager = $context->getTagManager();
        $this->userManager = $context->getUserManager();
        $this->dispatchManager = $context->getDispatchManager();
    }

    /**
     * 复杂搜索入口：组合过滤、版本填充、排序
     *
     * @param string $userId 当前登录用户ID
     * @param array{
     *   search:?string,                                        // 关键词（不区分大小写）
     *   createTimeRange:?array{start:?string,end:?string},      // 创建时间范围（yyyy-MM-dd）
     *   privatePassword:?string,                                // 私密分类访问口令
     *   modifiedTimeRange:?array{start:?string,end:?string},    // 修改时间范围（yyyy-MM-dd）
     *   isReminderNote:?bool,                                   // 是否限定为提醒笔记
     *   reminderTimeRange:?array{start:?int,end:?int},          // 提醒时间范围（Unix 秒）
     *   sortList:?array<int,array{field:string,sort:int}>       // 排序列表，field ∈ {'createTime','modifiedTime'}
     * } $dto
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string}}>
     */
    public function complexSearch(string $userId, array $dto): array {
        $search = array_key_exists("search", $dto) ? ($dto["search"] ?? null) : null;
        $createTimeRange = Range::fromArray($dto["createTimeRange"] ?? null);
        $privatePassword = array_key_exists("privatePassword", $dto) ? ($dto["privatePassword"] ?? null) : null;
        $modifiedTimeRange = Range::fromArray($dto["modifiedTimeRange"] ?? null);
        $isReminderNote = array_key_exists("isReminderNote", $dto) ? ($dto["isReminderNote"] ?? null) : null;
        $reminderTimeRange = Range::fromArray($dto["reminderTimeRange"] ?? null);
        $sortListDto = $dto["sortList"] ?? [];

        $base = $this->basicFilter($userId, $privatePassword, $createTimeRange, $isReminderNote, $reminderTimeRange);
        $filled = $this->fillVersion($base, $search, $modifiedTimeRange, $userId);

        $sortList = SortList::fromArray($sortListDto);
        usort($filled, $sortList->buildComparator());

        return $filled;
    }

    /**
     * 基础过滤
     * - 按用户、隐私访问权限、创建时间范围与提醒条件筛选基础笔记信息
     *
     * @param string $userId 当前登录用户ID
     * @param ?string $privatePassword 私密分类访问口令；为 null 则不访问私密分类
     * @param ?Range $createTimeRange 创建时间范围（yyyy-MM-dd）；包含边界；为 null 则不限制
     * @param ?bool $isReminderNote 是否只返回带提醒的笔记；为 null 则不限制
     * @param ?Range $reminderTimeRange 提醒时间范围（Unix 时间戳秒）；包含边界；为 null 则不限制
     * @return array<int,array{id:string,categoryId:string,categoryPath:string,createTime:int,reminderTime:?int}>
     *   - id: 笔记ID
     *   - categoryId: 分类ID
     *   - categoryPath: 分类路径（如 /工作/项目A）
     *   - createTime: 创建时间（Unix 时间戳秒）
     *   - reminderTime: 提醒时间（Unix 时间戳秒或 null）
     */
    public function basicFilter(
        string  $userId,
        ?string $privatePassword,
        ?Range  $createTimeRange,
        ?bool   $isReminderNote,
        ?Range  $reminderTimeRange
    ): array {

        $privateVisitable = false;
        if ($privatePassword !== null) {
            $privateVisitable = $this->userManager->verifyPrivatePassword($userId, (string)$privatePassword);
        }

        $cdLower = 0;
        $cdUpper = 2147483647;
        if ($createTimeRange !== null) {
            [$cdLower, $cdUpper] = $createTimeRange->dateRangeToSecondBounds();
        }

        $conds = [];
        $params = ["userId" => $userId, "cdLower" => $cdLower, "cdUpper" => $cdUpper];
        $conds[] = "c.user_id = :userId";
        $conds[] = "n.deleted = 0";
        $conds[] = "n.create_time BETWEEN :cdLower AND :cdUpper";
        if (!$privateVisitable) {
            $conds[] = "c.path NOT LIKE '/私密%'";
        }
        if ($isReminderNote !== null) {
            if ($isReminderNote) {
                $conds[] = "n.reminder_time IS NOT NULL";
                if ($reminderTimeRange !== null) {
                    [$rtLower, $rtUpper] = $reminderTimeRange->toIntTuple();
                    if ($rtLower !== null) {
                        $conds[] = "n.reminder_time >= :rtLower";
                        $params["rtLower"] = $rtLower;
                    }
                    if ($rtUpper !== null) {
                        $conds[] = "n.reminder_time <= :rtUpper";
                        $params["rtUpper"] = $rtUpper;
                    }
                }
            } else {
                $conds[] = "n.reminder_time IS NULL";
            }
        }
        $sql = "
            SELECT 
                n.id AS note_id, 
                r.category_id AS category_id, 
                c.path AS category_path,
                n.create_time AS create_time,
                n.reminder_time AS reminder_time
            FROM tb_category c
            JOIN tb_role r ON c.id = r.category_id
            JOIN tb_note n ON n.id = r.note_id
            WHERE " . implode(" AND ", $conds) . "
            ORDER BY n.create_time DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(function ($r) {
            return [
                "id" => (string)$r["note_id"],
                "categoryId" => (string)$r["category_id"],
                "categoryPath" => (string)$r["category_path"],
                "createTime" => (int)$r["create_time"],
                "reminderTime" => $r["reminder_time"] !== null ? (int)$r["reminder_time"] : null,
            ];
        }, $rows);
    }

    /**
     * 填充版本信息与内容片段，并依据关键词过滤
     *
     * @param array<int,array{id:string,categoryId:string,categoryPath:string,createTime:int,reminderTime:?int}> $src 基础过滤结果
     * @param ?string $word 关键词（大小写不敏感）；为 null 则不按关键词过滤
     * @param ?Range $modifiedTimeRange 修改时间范围（yyyy-MM-dd）；包含边界；为 null 则不限制
     * @param string $userId 当前登录用户ID
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     *   - title: 最新版本标题或 null
     *   - tags: 标签集合
     *   - modifiedTime: 最新版本修改时间（Unix 时间戳秒或 null）
     *   - contentPieces: 内容片段集合（用于概览展示）
     */
    public function fillVersion(array $src, ?string $word, ?Range $modifiedTimeRange, string $userId): array {
        if (count($src) === 0) return [];

        $rangeArr = null;
        if ($modifiedTimeRange !== null) {
            $rangeArr = ["lower" => $modifiedTimeRange->lower, "upper" => $modifiedTimeRange->upper];
        }

        $candidates = $this->dispatchManager->enrichNotes($userId, $src, $word, $rangeArr);

        $word = $word !== null ? trim((string)$word) : null;
        $wordLower = $word !== null ? mb_strtolower($word) : null;

        $results = [];
        foreach ($candidates as $candidate) {
            if ($wordLower === null || $this->matches($candidate, $wordLower)) {
                $results[] = $candidate;
            }
        }
        return $results;
    }

    private function matches(array $candidate, string $wordLower): bool {
        $path = mb_strtolower((string)$candidate["categoryPath"]);
        $title = $candidate["title"] !== null ? mb_strtolower((string)$candidate["title"]) : "";
        $tagsStr = mb_strtolower(implode(",", $candidate["tags"] ?? []));
        $contentStr = mb_strtolower(implode(" ", $candidate["contentPieces"] ?? []));
        return (mb_strpos($path, $wordLower) !== false)
            || (mb_strpos($title, $wordLower) !== false)
            || (mb_strpos($tagsStr, $wordLower) !== false)
            || (mb_strpos($contentStr, $wordLower) !== false);
    }

    public function searchNoteSatisfyAllTags(string $userId, array $dto): array {
        $tags = $dto['tags'] ?? [];
        $privatePassword = $dto['privatePassword'] ?? null;

        $noteIds = $this->tagManager->searchNoteSatisfyAllTags($userId, $tags);
        if (empty($noteIds)) return [];

        $categoryMap = $this->dispatchManager->findCategories($userId, $noteIds, $privatePassword);
        return $this->dispatchManager->wrapWithCategoryMap($userId, $categoryMap);
    }
}
