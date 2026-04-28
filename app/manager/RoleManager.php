<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\pojo\enums\Role;
use app\util\Exceptions;
use app\util\Logger;
use app\util\ManagerUtil;
use PDO;
use Throwable;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/CategoryManager.php";
require_once __DIR__ . "/../pojo/enums/Role.php";
require_once __DIR__ . "/../util/ManagerUtil.php";

class RoleManager {
    private PDO $pdo;
    private Logger $logger;
    private CategoryManager $categoryManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("RoleManager");
        $cm = $context->getCategoryManager();
        if ($cm === null) {
            throw new ServerException(HttpResponseCode::INTERNAL_SERVER_ERROR, "CategoryManager 未初始化");
        }
        $this->categoryManager = $cm;
        $this->initTable();
    }

    private function initTable(): void {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tb_role (
                note_id TEXT NOT NULL,
                category_id TEXT NOT NULL,
                role INTEGER NOT NULL,
                PRIMARY KEY(note_id, category_id)
            );
        ");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_role_category ON tb_role(category_id)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_role_note ON tb_role(note_id)");
    }

    /**
     * 绑定笔记到分类并设置角色
     *
     * @param string $noteId 笔记ID
     * @param string $categoryId 分类ID
     * @param \app\pojo\enums\Role $role 角色
     * @return void
     * @throws ServerException 400 参数错误；400 笔记已在该分类下
     * @throws Throwable SQL 事务异常
     */
    public function insert(string $noteId, string $categoryId, Role $role): void {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO tb_role(note_id, category_id, role) VALUES(:note_id, :category_id, :role)");
            $stmt->execute(["note_id" => $noteId, "category_id" => $categoryId, "role" => $role->value]);
            $this->categoryManager->increaseCategoryCount($categoryId, 1);
            $this->pdo->commit();
            $this->logger->info("插入角色成功, 笔记: $noteId, 分类: $categoryId, 角色: " . $role->value);
        } catch (\PDOException $e) {
            $this->pdo->rollBack();
            // WARN 不佳的实现
            if ($e->getCode() === "23000") {
                throw new ServerException(HttpResponseCode::BAD_REQUEST, "笔记已在该分类下");
            }
            throw $e;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateRole(string $noteId, string $categoryId, Role $role): void {
        $stmt = $this->pdo->prepare("UPDATE tb_role SET role = :role WHERE note_id = :note_id AND category_id = :category_id");
        $stmt->execute(["role" => $role->value, "note_id" => $noteId, "category_id" => $categoryId]);
        $this->logger->info("更新角色成功, 笔记: $noteId, 分类: $categoryId, 角色: " . $role->value);
    }

    /**
     * 解除笔记与分类的绑定
     *
     * @param string $noteId 笔记ID
     * @param string $categoryId 分类ID
     * @return void
     * @throws Throwable SQL 事务异常
     */
    public function deleteRole(string $noteId, string $categoryId): void {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("DELETE FROM tb_role WHERE note_id = :note_id AND category_id = :category_id");
            $stmt->execute(["note_id" => $noteId, "category_id" => $categoryId]);
            $this->pdo->commit();
            $this->logger->info("删除角色成功, 笔记: $noteId, 分类: $categoryId");
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * 查询分类下某笔记的角色
     *
     * @param string $categoryId 分类ID
     * @param string $noteId 笔记ID
     * @return \app\pojo\enums\Role|null 角色或空
     */
    public function queryRoleByCategory(string $categoryId, string $noteId): ?Role {
        $stmt = $this->pdo->prepare("SELECT role FROM tb_role WHERE note_id = :note_id AND category_id = :category_id");
        $stmt->execute(["note_id" => $noteId, "category_id" => $categoryId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? Role::from((int)$val) : null;
    }

    /**
     * 查询分类下绑定的所有笔记ID
     *
     * @param string $categoryId 分类ID
     * @return array<string> 笔记ID列表
     */
    public function queryNoteIds(string $categoryId): array {
        $stmt = $this->pdo->prepare("SELECT note_id FROM tb_role WHERE category_id = :category_id");
        $stmt->execute(["category_id" => $categoryId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map(fn($r) => $r["note_id"], $rows);
        $this->logger->info("笔记ID数量: " . count($ids));
        return $ids;
    }

    /**
     * 将笔记移动到目标分类（计数联动）
     *
     * @param string $userId 用户ID
     * @param array{noteId:string,categoryId:string} $dto 目标分类
     * @return void
     * @throws ServerException 400 参数错误；403 权限不足；404 分类/角色不存在
     * @throws Throwable SQL 事务异常
     */
    public function moveNoteCategory(string $userId, array $dto): void {
        $noteId = $dto["noteId"] ?? null;
        $targetCategoryId = $dto["categoryId"] ?? null;
        $entity = $this->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "需要访问该笔记的权限", HttpResponseCode::FORBIDDEN);
        $role = $entity["role"];
        Exceptions::requireTrue($this->canWrite($role), "需要可写权限才能移动分类", HttpResponseCode::FORBIDDEN);
        $this->categoryManager->findById($userId, $targetCategoryId);
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE tb_role
                SET category_id = :target
                WHERE note_id = :note_id AND category_id = :source
            ");
            $stmt->execute(["target" => $targetCategoryId, "note_id" => $noteId, "source" => $entity["categoryId"]]);
            $this->categoryManager->increaseCategoryCount($entity["categoryId"], -1);
            $this->categoryManager->increaseCategoryCount($targetCategoryId, +1);
            $this->pdo->commit();
            $this->logger->info("移动笔记分类成功, 用户: $userId, 笔记: $noteId, 源分类: " . $entity["categoryId"] . ", 目标分类: $targetCategoryId");
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * 查询指定用户对某笔记的角色实体
     *
     * @param string $userId 用户ID
     * @param string $noteId 笔记ID
     * @return array{role:\app\pojo\enums\Role,categoryId:string}|null 返回值可能是null!
     */
    public function queryRoleEntity(string $userId, string $noteId): ?array {
        $sql = "
            SELECT r.role as role, r.category_id as categoryId
            FROM tb_role r
            INNER JOIN tb_category c ON r.category_id = c.id
            WHERE c.user_id = :user_id AND r.note_id = :note_id
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $userId, "note_id" => $noteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || $row === null) return null;
        $row["role"] = Role::from((int)$row["role"]);
        return $row;
    }

    private function canWrite(Role $role): bool {
        return $role === Role::AUTHOR || $role === Role::WRITE;
    }

    /**
     * 分发删除笔记相关的角色记录（作者删除则删除所有）
     *
     * @param string $userId 用户ID
     * @param string $noteId 笔记ID
     * @return \app\pojo\enums\Role 操作时的角色
     * @throws ServerException 403 权限不足
     * @throws Throwable SQL 事务异常
     */
    public function dispatchDeleteNote(string $userId, string $noteId): Role {
        $entity = $this->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "需要访问该笔记的权限", HttpResponseCode::FORBIDDEN);
        $role = $entity["role"];
        $this->pdo->beginTransaction();
        try {
            if ($this->isAuthor($role)) {
                $idsStmt = $this->pdo->prepare("SELECT category_id FROM tb_role WHERE note_id = :note_id");
                $idsStmt->execute(["note_id" => $noteId]);
                $rows = $idsStmt->fetchAll(PDO::FETCH_ASSOC);
                $ids = array_map(fn($r) => (string)$r["category_id"], $rows);
                if (count($ids) > 0) {
                    $this->categoryManager->increaseCategoryCounts($ids, -1);
                }
                $del = $this->pdo->prepare("DELETE FROM tb_role WHERE note_id = :note_id");
                $del->execute(["note_id" => $noteId]);
            } else {
                $del = $this->pdo->prepare("DELETE FROM tb_role WHERE note_id = :note_id AND category_id = :category_id");
                $del->execute(["note_id" => $noteId, "category_id" => $entity["categoryId"]]);
                $this->categoryManager->increaseCategoryCount((string)$entity["categoryId"], -1);
            }
            $this->pdo->commit();
            $removed = $this->isAuthor($role) ? (int)$del->rowCount() : 1;
            $this->logger->info("删除笔记相关角色成功, 用户: $userId, 笔记: $noteId, 角色: " . $role->value . ", 删除数: $removed");
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $role;
    }

    private function isAuthor(Role $role): bool {
        return $role === Role::AUTHOR;
    }

    /**
     * 批量插入或更新角色
     * @param array<array{noteId:string, categoryId:string, role:int}> $dtos
     */
    public function batchUpsert(array $dtos): void {
        if (empty($dtos)) return;

        // 1. 提取 (noteId, categoryId) 对
        $pairs = [];
        $noteIds = [];
        foreach ($dtos as $d) {
            $pairs[$d['noteId'] . '|' . $d['categoryId']] = true;
            $noteIds[] = $d['noteId'];
        }
        $noteIds = array_unique($noteIds);

        // 2. 检查哪些已存在 (为了正确更新 Category Count)
        $existingPairs = [];
        if (!empty($noteIds)) {
            $chunks = array_chunk($noteIds, 500);
            foreach ($chunks as $chunk) {
                $placeholders = ManagerUtil::placeholders(count($chunk));
                $stmt = $this->pdo->prepare("SELECT note_id, category_id FROM tb_role WHERE note_id IN ($placeholders)");
                $stmt->execute($chunk);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $existingPairs[$row['note_id'] . '|' . $row['category_id']] = true;
                }
            }
        }

        // 3. 统计新增的分类计数
        $newCounts = [];
        foreach ($dtos as $d) {
            $key = $d['noteId'] . '|' . $d['categoryId'];
            if (!isset($existingPairs[$key])) {
                // 这是新增的
                $catId = $d['categoryId'];
                if (!isset($newCounts[$catId])) $newCounts[$catId] = 0;
                $newCounts[$catId]++;
                // 标记为已存在，防止重复计算 (如果 dtos 有重复)
                $existingPairs[$key] = true;
            }
        }

        // 4. 批量执行 Insert/Update
        // 使用 INSERT ... ON CONFLICT DO UPDATE (SQLite)
        $values = [];
        $insertParams = [];
        foreach ($dtos as $d) {
            $values[] = "(?, ?, ?)";
            $insertParams[] = $d['noteId'];
            $insertParams[] = $d['categoryId'];
            $insertParams[] = $d['role'];
        }

        // 分批插入
        $insertChunks = array_chunk($values, 500);
        $insertParamsChunks = array_chunk($insertParams, 500 * 3); // 3 params per row

        for ($i = 0; $i < count($insertChunks); $i++) {
            $v = implode(", ", $insertChunks[$i]);
            $sql = "INSERT INTO tb_role (note_id, category_id, role) VALUES $v ON CONFLICT(note_id, category_id) DO UPDATE SET role = excluded.role";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($insertParamsChunks[$i]);
        }

        // 5. 更新分类计数
        foreach ($newCounts as $catId => $count) {
            $this->categoryManager->increaseCategoryCount($catId, $count);
        }

        $this->logger->info("Batch Upsert 完成, 处理条目: " . count($dtos) . ", 新增计数分类数: " . count($newCounts));
    }

    /**
     * TODO 确定是否还存在更好的实现
     */
    public function upsert(string $noteId, string $categoryId, Role $role): void {
        $this->logger->info("Upsert 角色开始, 笔记: $noteId, 分类: $categoryId, 角色: " . $role->value);

        $ins = $this->pdo->prepare("INSERT OR IGNORE INTO tb_role(note_id, category_id, role) VALUES(:note_id, :category_id, :role)");
        $ins->execute(["note_id" => $noteId, "category_id" => $categoryId, "role" => $role->value]);

        if ($ins->rowCount() > 0) {
            $this->categoryManager->increaseCategoryCount($categoryId, 1);
            $this->logger->info("Upsert 插入新角色完成");
        } else {
            $upd = $this->pdo->prepare("UPDATE tb_role SET role = :role WHERE note_id = :note_id AND category_id = :category_id");
            $upd->execute(["role" => $role->value, "note_id" => $noteId, "category_id" => $categoryId]);
            $this->logger->info("Upsert 更新角色完成");
        }
    }

    /**
     * 查询笔记作者ID
     *
     * @param string $noteId 笔记ID
     * @return ?string 作者用户ID
     */
    public function findAuthor(string $noteId): ?string {
        $sql = "
            SELECT c.user_id AS authorId
            FROM tb_role r
            JOIN tb_category c ON c.id = r.category_id
            WHERE r.note_id = :note_id AND r.role = :role
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["note_id" => $noteId, "role" => Role::AUTHOR->value]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string)$val : null;
    }

    /**
     * 查询笔记的所有角色记录
     *
     * @param string $noteId 笔记ID
     * @return array<array{categoryId:string, role:int}> 角色列表
     */
    public function queryRolesByNoteId(string $noteId): array {
        $stmt = $this->pdo->prepare("SELECT category_id as categoryId, role FROM tb_role WHERE note_id = :note_id");
        $stmt->execute(["note_id" => $noteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 批量查询多个笔记的作者
     *
     * @param array<string> $noteIds 笔记ID列表
     * @return array<string,string> 映射：noteId => authorId
     */
    public function findAuthors(array $noteIds): array {
        if (count($noteIds) === 0) return [];
        $placeholders = ManagerUtil::placeholders(count($noteIds));
        $sql = "
            SELECT r.note_id, c.user_id AS authorId
            FROM tb_role r
            JOIN tb_category c ON c.id = r.category_id
            WHERE r.role = ? AND r.note_id IN ($placeholders)
        ";
        $params = [Role::AUTHOR->value, ...$noteIds];
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[$r["note_id"]] = $r["authorId"];
        }
        return $map;
    }
}
