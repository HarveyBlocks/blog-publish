<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\util\Logger;
use app\util\UUID;
use Exception;
use PDO;

require_once __DIR__ . "/../util/UUID.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";

class CategoryManager {
    private const PRIVATE_ROOT = "/私密";
    private PDO $pdo;
    private Logger $logger;
    private ?UserManager $userManager = null;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("CategoryManager");
        $this->userManager = $context->getUserManager();
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_category (
                id TEXT PRIMARY KEY,
                user_id TEXT NOT NULL,
                path TEXT NOT NULL,
                count INTEGER NOT NULL DEFAULT 0,
                deleted INTEGER NOT NULL DEFAULT 0
            );
        ");
        $this->pdo->exec("
            CREATE UNIQUE INDEX IF NOT EXISTS idx_category_user_path
            ON tb_category(user_id, path);
        ");
    }

    /**
     * 判断分类是否位于“私密”根路径或其后代
     *
     * @param string $userId 用户ID
     * @param string $categoryId 分类ID
     * @return bool 是否为私密或其后代
     * @throws ServerException 404 分类不存在
     */
    public function isPrivateOrDescendant(string $userId, string $categoryId): bool {
        $stmt = $this->pdo->prepare("SELECT path FROM tb_category WHERE id = :id AND user_id = :user_id");
        $stmt->execute(["id" => $categoryId, "user_id" => $userId]);
        $path = $stmt->fetchColumn();
        if ($path === false || $path === null) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的分类");
        }
        return self::isChildOrSelf((string)$path, self::PRIVATE_ROOT);
    }

    public static function isChildOrSelf(string $path, string $parentPath): bool {
        return str_starts_with($path, $parentPath);
    }

    /**
     * @throws Exception UUID生成时异常
     */
    public function generatorDefault(string $userId): void {
        $defaults = ["/未分类", "/工作", "/最近删除", self::PRIVATE_ROOT];
        $ids = [UUID::generate(), UUID::generate(), UUID::generate(), UUID::generate()];
        $sql = "
            INSERT OR IGNORE INTO tb_category(id, user_id, path, count, deleted)
            VALUES (?, ?, ?, 0, 0),
                   (?, ?, ?, 0, 0),
                   (?, ?, ?, 0, 0),
                   (?, ?, ?, 0, 0)
        ";
        $params = [
            $ids[0], $userId, $defaults[0],
            $ids[1], $userId, $defaults[1],
            $ids[2], $userId, $defaults[2],
            $ids[3], $userId, $defaults[3],
        ];
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $this->logger->info("初始化默认分类成功, 用户: $userId, 数量: " . count($defaults));
    }

    /**
     * 查询某分类的直接子分类（非递归）
     *
     * @param string $userId 用户ID
     * @param ?string $categoryId 父分类ID；null 表示根路径
     * @return array<int,array{id:string,user_id:string,path:string,count:int}>
     * @throws ServerException 403 私密分类禁止通过该接口访问
     */
    public function searchDirectChildren(string $userId, ?string $categoryId): array {
        $parentPath = "/";
        if ($categoryId !== null) {
            $parent = $this->findById($userId, $categoryId);
            $parentPath = $parent["path"];
            if (self::isChildOrSelf($parentPath, self::PRIVATE_ROOT)) {
                throw new ServerException(HttpResponseCode::FORBIDDEN, "权限不足, 不得以这个API访问!");
            }
        }
        return $this->searchChildrenByPath($userId, $parentPath);
    }

    /**
     * 查询分类详情
     *
     * @param string $userId 用户ID
     * @param string $categoryId 分类ID
     * @return array{id:string,user_id:string,path:string,count:int}
     * @throws ServerException 404 分类不存在
     */
    public function findById(string $userId, string $categoryId): array {
        $stmt = $this->pdo->prepare("SELECT id, user_id, path, count FROM tb_category WHERE id = :id AND user_id = :user_id");
        $stmt->execute(["id" => $categoryId, "user_id" => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的分类");
        }
        return $row;
    }

    private function searchChildrenByPath(string $userId, string $parentPath): array {
        $parentPath = $this->normalizePath($parentPath);
        $prefix = $parentPath === "/" ? "/%" : $parentPath . "/%";
        $exclude = $parentPath === "/" ? "/%/%" : $parentPath . "/%/%";
        $stmt = $this->pdo->prepare("
            SELECT id, user_id, path, count
            FROM tb_category
            WHERE user_id = :user_id
              AND path LIKE :prefix
              AND path NOT LIKE :exclude
        ");
        $stmt->execute(["user_id" => $userId, "prefix" => $prefix, "exclude" => $exclude]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function normalizePath(string $path): string {
        if ($path === "" || $path === "/") return "/";
        if ($path[0] !== "/") $path = "/" . $path;
        return rtrim($path, "/");
    }

    /**
     * 查询私密分类的直接子分类（需校验隐私密码）
     *
     * @param string $userId 用户ID
     * @param array{categoryId:string,privatePassword:?string} $dto DTO
     * @return array<int,array{id:string,user_id:string,path:string,count:int}>
     * @throws ServerException 403 隐私密码错误；406 非私密分类
     */
    public function searchPrivateChildren(string $userId, array $dto): array {
        $categoryId = $dto["categoryId"] ?? null;
        $privatePassword = $dto["privatePassword"] ?? null;
        $parent = $this->findById($userId, $categoryId);
        $parentPath = $parent["path"];
        if (!self::isChildOrSelf($parentPath, self::PRIVATE_ROOT)) {
            throw new ServerException(HttpResponseCode::NOT_ACCEPTABLE, "普通分类, 应当以普通的APi查询!");
        }
        if (!$this->userManager?->verifyPrivatePassword($userId, (string)$privatePassword)) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "隐私密码错误!");
        }
        return $this->searchChildrenByPath($userId, $parentPath);
    }

    /**
     * 递归统计某分类及子树下的笔记数量总和
     *
     * @param string $userId 用户ID
     * @param ?string $categoryId 分类ID；null 表示根路径
     * @return int 总计数
     */
    public function countChildrenRecursively(string $userId, ?string $categoryId): int {
        $parentPath = "/";
        if ($categoryId !== null) {
            $parent = $this->findById($userId, $categoryId);
            $parentPath = $parent["path"];
        }
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(count), 0)
            FROM tb_category
            WHERE user_id = :user_id
              AND path LIKE :prefix
        ");
        $prefix = $parentPath === "/" ? "/%" : $parentPath . "%";
        $stmt->execute(["user_id" => $userId, "prefix" => $prefix]);
        $n = $stmt->fetchColumn();
        return (int)$n;
    }

    /**
     * 修改分类的父节点（整棵子树路径联动更新）
     *
     * @param string $userId 用户ID
     * @param array{categoryId:string,targetParentId:string} $dto 目标父分类
     * @return void
     * @throws ServerException 400 参数错误；404 分类不存在
     */
    public function moveCategory(string $userId, array $dto): void {
        $categoryId = $dto["categoryId"] ?? null;
        $targetParentId = $dto["targetParentId"] ?? null;
        $old = $this->findById($userId, $categoryId);
        $oldPath = $old["path"];
        $targetParentPath = "/";
        if ($targetParentId !== null) {
            $targetParent = $this->findById($userId, $targetParentId);
            $targetParentPath = $targetParent["path"];
        }
        $last = strrpos($oldPath, "/");
        $name = $last === false ? $oldPath : substr($oldPath, $last);
        $newPath = $this->normalizePath($targetParentPath . $name);
        $this->updateSubtreePaths($userId, $oldPath, $newPath);
    }

    private function updateSubtreePaths(string $userId, string $oldPath, string $newPath): void {
        $oldPath = $this->normalizePath($oldPath);
        $newPath = $this->normalizePath($newPath);
        $stmt1 = $this->pdo->prepare("
            UPDATE tb_category
            SET path = :new_path
            WHERE user_id = :user_id AND path = :old_path
        ");
        $stmt1->execute(["new_path" => $newPath, "user_id" => $userId, "old_path" => $oldPath]);
        $stmt2 = $this->pdo->prepare("
            UPDATE tb_category
            SET path = REPLACE(path, :old_prefix2, :new_prefix2)
            WHERE user_id = :user_id AND path LIKE :old_prefix
        ");
        $stmt2->execute([
            "old_prefix2" => $oldPath . "/",
            "new_prefix2" => $newPath . "/",
            "user_id" => $userId,
            "old_prefix" => $oldPath . "/%"
        ]);
    }

    /**
     * 重命名分类（保持父路径不变）
     *
     * @param string $userId 用户ID
     * @param array{categoryId:string,category:string} $dto 新分类名
     * @return void
     * @throws ServerException 400 参数错误/分类名非法；404 分类不存在
     */
    public function renameCategory(string $userId, array $dto): void {
        $categoryId = $dto["categoryId"] ?? null;
        $category = $dto["category"] ?? null;
        $old = $this->findById($userId, $categoryId);
        $oldPath = $old["path"];
        $last = strrpos($oldPath, "/");
        $base = $last === false ? "/" : substr($oldPath, 0, $last + 1);
        $newPath = $this->normalizePath($base . $category);
        $this->updateSubtreePaths($userId, $oldPath, $newPath);
    }

    /**
     * 创建分类（在指定父节点下）
     *
     * @param string $userId 用户ID
     * @param array{parentId:?string,category:string} $dto 父ID与分类名
     * @return string 新分类ID
     * @throws ServerException 400 分类名非法/已存在
     * @throws Exception UUID生成时异常
     */
    public function createCategory(string $userId, array $dto): string {
        $parentId = $dto["parentId"] ?? null;
        $category = $dto["category"] ?? null;
        $parentPath = "/";
        if ($parentId !== null) {
            $parent = $this->findById($userId, $parentId);
            $parentPath = $parent["path"];
        }
        $newPath = $this->normalizePath(($parentPath === "/" ? "" : $parentPath) . "/" . $category);
        $id = UUID::generate();
        $stmt = $this->pdo->prepare("INSERT INTO tb_category(id, user_id, path, count, deleted) VALUES (:id, :user_id, :path, 0, 0)");
        try {
            $stmt->execute(["id" => $id, "user_id" => $userId, "path" => $newPath]);
        } catch (\PDOException $e) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "分类已存在");
        }
        $this->logger->info("创建分类成功, 用户: $userId, 路径: $newPath");
        return $id;
    }

    /**
     * 删除分类子树（要求计数为0）
     *
     * @param string $userId 用户ID
     * @param string $categoryId 分类ID
     * @return void
     * @throws ServerException 400 子树计数不为0；404 分类不存在
     */
    public function deleteCategory(string $userId, string $categoryId): void {
        $cat = $this->findById($userId, $categoryId);
        $path = $cat["path"];
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(count), 0)
            FROM tb_category
            WHERE user_id = :user_id AND path LIKE :prefix
        ");
        $stmt->execute(["user_id" => $userId, "prefix" => $path . "%"]);
        $sum = (int)$stmt->fetchColumn();
        if ($sum > 0) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "分类下存在笔记, 不允许删除");
        }
        $del = $this->pdo->prepare("DELETE FROM tb_category WHERE user_id = :user_id AND path LIKE :prefix");
        $del->execute(["user_id" => $userId, "prefix" => $path . "%"]);
        $this->logger->info("删除分类成功, 用户: $userId, 路径: $path, 影响计数: $sum");
    }

    /**
     * @throws Exception UUID生成时异常
     */
    public function copyCategoryTo(string $targetUserId, string $sourceCategoryId): string {
        $srcPath = $this->getPathById($sourceCategoryId);
        $paths = $this->buildAncestorPaths((string)$srcPath);
        $valuesPlaceholders = implode(",", array_fill(0, count($paths), "(?, ?, ?, 0, 0)"));
        $sql = "
            INSERT OR IGNORE INTO tb_category(id, user_id, path, count, deleted)
            VALUES $valuesPlaceholders
        ";
        $params = [];
        $lastPath = end($paths);
        foreach ($paths as $p) {
            $params[] = UUID::generate();
            $params[] = $targetUserId;
            $params[] = $p;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $lastIdStmt = $this->pdo->prepare("SELECT id FROM tb_category WHERE user_id = :user_id AND path = :path");
        $lastIdStmt->execute(["user_id" => $targetUserId, "path" => $lastPath]);
        $lastId = $lastIdStmt->fetchColumn();
        $this->logger->info("拷贝分类成功, 目标用户: $targetUserId, 源路径: $srcPath, 新增节点数: " . $stmt->rowCount());
        return (string)$lastId;
    }

    public function getPathById(string $categoryId): string {
        $stmt = $this->pdo->prepare("SELECT path FROM tb_category WHERE id = :id");
        $stmt->execute(["id" => $categoryId]);
        $path = $stmt->fetchColumn();
        if ($path === false || $path === null) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的分类");
        }
        return (string)$path;
    }

    private function buildAncestorPaths(string $path): array {
        $path = $this->normalizePath($path);
        $parts = array_values(array_filter(explode("/", $path)));
        $acc = [];
        $current = "";
        foreach ($parts as $p) {
            $current = $current . "/" . $p;
            $acc[] = $current;
        }
        return $acc;
    }

    /**
     * 批量查询分类对应的用户ID
     *
     * @param array<string> $categoryIds 分类ID列表
     * @return array<string,string> 映射：categoryId => userId
     */
    public function findUsersByCategories(array $categoryIds): array {
        if (empty($categoryIds)) return [];
        $placeholders = implode(",", array_fill(0, count($categoryIds), "?"));
        $stmt = $this->pdo->prepare("SELECT id, user_id FROM tb_category WHERE id IN ($placeholders)");
        $stmt->execute($categoryIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) {
            $map[$row["id"]] = $row["user_id"];
        }
        return $map;
    }

    /**
     * 调整分类计数（允许正负；结果不小于0）
     *
     * @param string $categoryId 分类ID
     * @param int $delta 变更值
     * @return void
     * @throws ServerException 404 分类不存在；400 分类已删除/结果为负
     */
    public function increaseCategoryCount(string $categoryId, int $delta): void {
        $cur = $this->pdo->prepare("SELECT count, deleted FROM tb_category WHERE id = :id");
        $cur->execute(["id" => $categoryId]);
        $row = $cur->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "不存在的分类");
        }
        if ((int)$row["deleted"] !== 0) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "分类已删除");
        }
        $new = (int)$row["count"] + $delta;
        if ($new < 0) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "计数不能为负");
        }
        if ($delta === 0) return;
        $upd = $this->pdo->prepare("UPDATE tb_category SET count = :new WHERE id = :id");
        $upd->execute(["new" => $new, "id" => $categoryId]);
        $this->logger->info("更新分类计数成功, 分类: $categoryId, 变更: $delta, 前: " . (int)$row["count"] . ", 后: $new");
    }


    public function increaseCategoryCounts(array $categoryId, int $delta): void {
        if (count($categoryId) === 0) return;
        $placeholders = implode(",", array_fill(0, count($categoryId), "?"));
        $sql = "UPDATE tb_category SET count = count + ? WHERE id IN ($placeholders) AND deleted = 0";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$delta, ...$categoryId]);
        $this->logger->info("直接更新分类计数成功, 分类: " . implode(",", $categoryId) . ", 变更: $delta");
    }
}
