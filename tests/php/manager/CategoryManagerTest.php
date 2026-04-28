<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
require_once $root . '/app/manager/CategoryManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/http/ServerException.php';
require_once $root . '/app/http/HttpResponseCode.php';

use app\http\HttpResponseCode;
use app\http\ServerException;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    // Running CategoryManager Tests
    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $cm = $ctx->getCategoryManager();
    $um = $ctx->getUserManager();
    $log = new \tests\php\utils\Mocks\MockLogger();
    $log->info("注册用户 CMUser");
    $um->register(['phone' => '13800138001', 'nickname' => 'CMUser', 'password' => 'password123', 'privatePassword' => 'private123']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138001'")->fetchColumn();

    $log->info("验证默认分类创建");
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tb_category WHERE user_id = :u");
    $stmt->execute(['u' => $userId]);
    $count = (int)$stmt->fetchColumn();
    Assert::assertSame(4, $count, "Default categories should be created");

    $workId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/工作'")->fetchColumn();
    Assert::assertTrue(!empty($workId), "Work category exists");

    $newId = $cm->createCategory($userId, ['parentId' => $workId, 'category' => '项目A']);
    Assert::assertTrue(!empty($newId), "Create category returns id");

    $tmpId = $cm->createCategory($userId, ['parentId' => null, 'category' => '项目B']);
    $cm->renameCategory($userId, ['categoryId' => $tmpId, 'category' => '项目C']);

    $children = $cm->searchDirectChildren($userId, null);
    $names = array_map(fn($c) => basename($c['path']), $children);
    Assert::assertTrue(in_array('未分类', $names), "Root has 未分类");
    Assert::assertTrue(in_array('工作', $names), "Root has 工作");
    Assert::assertTrue(in_array('最近删除', $names), "Root has 最近删除");
    Assert::assertTrue(in_array('私密', $names), "Root has 私密");

    $sum = $cm->countChildrenRecursively($userId, null);
    Assert::assertSame(0, $sum, "Default counts are zero");

    $log->info("重命名工作为上班");
    $cm->renameCategory($userId, ['categoryId' => $workId, 'category' => '上班']);
    $renamed = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/上班'")->fetchColumn();
    Assert::assertTrue(!empty($renamed), "Work renamed to 上班");

    $log->info("移动上班到未分类");
    $cm->moveCategory($userId, ['categoryId' => $renamed, 'targetParentId' => $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn()]);
    $moved = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类/上班'")
        ->fetchColumn();
    Assert::assertTrue(!empty($moved), "Category moved under 未分类");

    $log->info("删除移动后的分类");
    $cm->deleteCategory($userId, $moved);
    $deleted = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类/上班'")
        ->fetchColumn();
    Assert::assertTrue($deleted === false || $deleted === null, "Deleted category not found");

    $privateId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/私密'")->fetchColumn();
    $log->info("测试私密查询的权限控制");
    try {
        $cm->searchDirectChildren($userId, $privateId);
        throw new Exception("Should throw 403");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "Forbidden for private via normal API");
    }
    // Manager层不再校验缺失的categoryId（由API层处理）
    $rootId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")->fetchColumn();
    try {
        $cm->searchPrivateChildren($userId, ['categoryId' => $rootId, 'privatePassword' => 'private123']);
        throw new Exception("Should throw 406");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::NOT_ACCEPTABLE->value, $e->http_response_code, "406 non-private category");
    }
    try {
        $cm->searchPrivateChildren($userId, ['categoryId' => $privateId, 'privatePassword' => 'wrong']);
        throw new Exception("Should throw 403");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "403 wrong private password");
    }

    $log->info("构建私密多层分类并验证查询一致性");
    $pA = $cm->createCategory($userId, ['parentId' => $privateId, 'category' => 'A']);
    $pB = $cm->createCategory($userId, ['parentId' => $pA, 'category' => 'B']);
    $pC = $cm->createCategory($userId, ['parentId' => $pB, 'category' => 'C']);
    $privChildren = $cm->searchPrivateChildren($userId, ['categoryId' => $pA, 'privatePassword' => 'private123']);
    $privNames = array_map(fn($c) => basename($c['path']), $privChildren);
    Assert::assertTrue(in_array('B', $privNames), "Private direct child exists");
    Assert::assertTrue(!in_array('C', $privNames), "Private grandchildren excluded");

    $log->info("验证计数更新与边界条件");
    $deepId = $pC;
    $cm->increaseCategoryCount($deepId, 5);
    $cnt = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$deepId'")->fetchColumn();
    Assert::assertSame(5, $cnt, "Count increased by 5");
    $cm->increaseCategoryCount($deepId, 2);
    $cnt2 = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$deepId'")->fetchColumn();
    Assert::assertSame(7, $cnt2, "Alias increase works");

    try {
        $cm->increaseCategoryCount($deepId, -8);
        throw new Exception("Should not allow negative below zero");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "400 for negative below zero");
    }
    $cm->increaseCategoryCount($deepId, 0);
    $cnt3 = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$deepId'")->fetchColumn();
    Assert::assertSame(7, $cnt3, "Zero delta keeps count unchanged");

    $log->info("测试跨用户拷贝分类");
    $srcUser = 'src';
    $cm->generatorDefault($srcUser);
    $srcA = $cm->createCategory($srcUser, ['parentId' => null, 'category' => 'A']);
    $srcB = $cm->createCategory($srcUser, ['parentId' => $srcA, 'category' => 'B']);
    $srcC = $cm->createCategory($srcUser, ['parentId' => $srcB, 'category' => 'C']);
    $copiedId = $cm->copyCategoryTo($userId, $srcC);
    Assert::assertTrue(!empty($copiedId), "Copy returns id");
    $targetDeepId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/A/B/C'")
        ->fetchColumn();
    Assert::assertSame($targetDeepId, $copiedId, "Deep path id matches");
    $copiedId2 = $cm->copyCategoryTo($userId, $srcC);
    Assert::assertSame($copiedId, $copiedId2, "Copy is idempotent");

    $log->info("验证拷贝后的计数更新");
    $cm->increaseCategoryCount($targetDeepId, 5);
    $cnt = (int)$pdo->query("SELECT count FROM tb_category WHERE id = '$targetDeepId'")->fetchColumn();
    Assert::assertSame(5, $cnt, "Count increased by 5");

    // Exception flows: invalid inputs
    try {
        $cm->deleteCategory($userId, $targetDeepId);
        throw new Exception("Should throw for non-empty category delete");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "Delete non-empty category 400");
    }

    // CategoryManager tests completed successfully.

} catch (Exception $e) {
    throw $e;
}
