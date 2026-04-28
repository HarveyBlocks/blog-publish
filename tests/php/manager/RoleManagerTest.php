<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/manager/CategoryManager.php';
require_once $root . '/app/manager/RoleManager.php';

use app\manager\RoleManager;
use app\pojo\enums\Role;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    // Running RoleManager Tests

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $cm = $ctx->getCategoryManager();
    $rm = new RoleManager();
    $rm->init($ctx);
    $log = new \tests\php\utils\Mocks\MockLogger();

    // Register real users to generate default categories
    $um = $ctx->getUserManager();
    $log->info("注册用户 U1, U2");
    $um->register(['phone' => '13800138002', 'nickname' => 'U1', 'password' => 'p1', 'privatePassword' => 'pp1']);
    $um->register(['phone' => '13800138003', 'nickname' => 'U2', 'password' => 'p2', 'privatePassword' => 'pp2']);
    $u1 = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138002'")->fetchColumn();
    $u2 = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138003'")->fetchColumn();

    $u1RootId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$u1' AND path = '/未分类'")->fetchColumn();
    $u1WorkId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$u1' AND path = '/工作'")->fetchColumn();
    Assert::assertTrue(!empty($u1RootId) && !empty($u1WorkId), "u1 default categories exist");

    $noteId = 'n1';
    $log->info("插入作者角色到未分类");
    $rm->insert($noteId, $u1RootId, Role::AUTHOR);
    $role = $rm->queryRoleByCategory($u1RootId, $noteId);
    Assert::assertSame(Role::AUTHOR, $role, "Author role inserted");

    $cntRoot = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u1RootId'")->fetchColumn();
    Assert::assertSame(1, $cntRoot, "Count increased after insert");

    $log->info("移动笔记到工作分类");
    $rm->moveNoteCategory($u1, ["noteId" => $noteId, "categoryId" => $u1WorkId]);
    $cntRootAfter = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '" . $u1RootId . "'")->fetchColumn();
    $cntWorkAfter = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '" . $u1WorkId . "'")->fetchColumn();
    Assert::assertSame(0, $cntRootAfter, "Count decreased on source");
    Assert::assertSame(1, $cntWorkAfter, "Count increased on target");
    $entityAfterMove = $rm->queryRoleEntity($u1, $noteId);
    Assert::assertSame($u1WorkId, $entityAfterMove['categoryId'], "Role moved to target category");

    $u2RootId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$u2' AND path = '/未分类'")->fetchColumn();
    $log->info("为 U2 插入读角色");
    $rm->insert($noteId, $u2RootId, Role::READ);
    $cntU2Root = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u2RootId'")->fetchColumn();
    Assert::assertSame(1, $cntU2Root, "u2 count increased after insert");

    $log->info("U2 删除其读角色");
    $deletedRoleNonAuthor = $rm->dispatchDeleteNote($u2, $noteId);
    Assert::assertSame(Role::READ, $deletedRoleNonAuthor, "Non-author deletion returns role");
    $cntU2RootAfter = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u2RootId'")->fetchColumn();
    Assert::assertSame(0, $cntU2RootAfter, "u2 count decreased after delete");

    $log->info("U1 作为作者删除所有角色");
    $deletedRoleAuthor = $rm->dispatchDeleteNote($u1, $noteId);
    Assert::assertSame(Role::AUTHOR, $deletedRoleAuthor, "Author deletion returns role");
    $remainRows = (int)$pdo->query("SELECT COUNT(*) FROM tb_role WHERE note_id = '$noteId'")->fetchColumn();
    Assert::assertSame(0, $remainRows, "All role rows deleted for author");
    $cntWorkAfterDelete = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u1WorkId'")->fetchColumn();
    Assert::assertSame(0, $cntWorkAfterDelete, "Author delete decreases count");

    $log->info("测试移动失败场景");
    $rm->insert('n3', $u1RootId, Role::WRITE);
    try {
        $rm->moveNoteCategory($u1, ["noteId" => 'n3', "categoryId" => 'non-existent']);
    } catch (Exception $e) {
    }
    $cntU1RootAfterFailed = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '" . $u1RootId . "'")
        ->fetchColumn();
    Assert::assertSame(1, $cntU1RootAfterFailed, "Counts unchanged on failed move");
    $entityAfterFailed = $rm->queryRoleEntity($u1, 'n3');
    Assert::assertSame($u1RootId, $entityAfterFailed['categoryId'], "Role remains on source after failed move");

    $log->info("查询作者");
    $rm->insert('n2', $u1RootId, Role::AUTHOR);
    $author = $rm->findAuthor('n2');
    Assert::assertSame($u1, $author, "findAuthor returns u1");
    $authors = $rm->findAuthors(['n2']);
    Assert::assertSame($u1, $authors['n2'], "findAuthors returns u1 for n2");

    $log->info("批量插入性能测试 300 条");
    // Performance baseline: bulk insert roles using batchUpsert
    $dtos = [];
    for ($i = 0; $i < 300; $i++) {
        $dtos[] = [
            'noteId' => "batch_$i",
            'categoryId' => $u1RootId,
            'role' => Role::READ->value
        ];
    }
    $start = microtime(true);
    $rm->batchUpsert($dtos);
    $elapsed = microtime(true) - $start;
    Assert::assertTrue($elapsed < 1.0, "Batch upsert 300 roles under 1s");

    // Verify count update
    $cntRootFinal = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u1RootId'")->fetchColumn();
    // Previous count (1 for n2 + 1 for n1? no n1 moved. n2 inserted. n3 inserted.)
    // Let's rely on delta. We inserted 300 new notes into u1RootId.
    // Wait, batchUpsert increments count.
    // Before batch:
    // u1RootId has 'n2' (author), 'n3' (write). 'n1' moved to work.
    // So count should be 2.
    // After batch 300: count should be 302.
    Assert::assertSame(302, $cntRootFinal, "Count updated correctly after batchUpsert");

    // Verify role existence
    $roleBatch0 = $rm->queryRoleByCategory($u1RootId, "batch_0");
    Assert::assertSame(Role::READ, $roleBatch0, "Batch role inserted correctly");

    // Test Batch Update (Upsert)
    // Change role for first 10
    $updateDtos = [];
    for ($i = 0; $i < 10; $i++) {
        $updateDtos[] = [
            'noteId' => "batch_$i",
            'categoryId' => $u1RootId,
            'role' => Role::WRITE->value
        ];
    }
    $rm->batchUpsert($updateDtos);

    // Count should NOT change
    $cntRootFinal2 = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$u1RootId'")->fetchColumn();
    Assert::assertSame(302, $cntRootFinal2, "Count should not change on update");

    $roleBatch0Updated = $rm->queryRoleByCategory($u1RootId, "batch_0");
    Assert::assertSame(Role::WRITE, $roleBatch0Updated, "Batch role updated correctly");

    // RoleManager tests completed successfully.

} catch (Exception $e) {
    throw $e;
} catch (Throwable $e) {
    throw $e;
}
