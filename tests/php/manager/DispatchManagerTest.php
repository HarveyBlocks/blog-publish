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
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
require_once $root . '/app/manager/DispatchManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/manager/TagManager.php';
require_once $root . '/app/pojo/enums/Role.php';
require_once $root . '/app/pojo/enums/NoteType.php';

use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $um = $ctx->getUserManager();
    $cm = $ctx->getCategoryManager();
    $rm = $ctx->getRoleManager();
    $nm = $ctx->getNoteManager();
    $nvm = $ctx->getNoteVersionManager();
    $tm = $ctx->getTagManager();
    $dm = $ctx->getDispatchManager();

    $um->register(['phone' => '13999990001', 'nickname' => 'DUser', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13999990001'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();

    $noteId = "d-note-1";
    $nm->save([
        "id" => $noteId,
        "createTime" => "2024-12-23",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteId, $rootId, Role::AUTHOR);
    $tm->addTags($userId, ["noteId" => $noteId, "tags" => ["work", "doc"]]);
    $nvm->save([
        "id" => "dv1",
        "version" => 1,
        "noteId" => $noteId,
        "userId" => $userId,
        "comment" => "init",
        "title" => "T1",
        "content" => "C1",
        "modifiedTime" => "2024-12-23"
    ]);
    $nvm->save([
        "id" => "dv2",
        "version" => 2,
        "noteId" => $noteId,
        "userId" => $userId,
        "comment" => "update",
        "title" => null,
        "content" => "C2",
        "modifiedTime" => "2024-12-24"
    ]);

    $ov = $dm->findOverviewById($userId, $rootId, $noteId);
    Assert::assertSame($noteId, $ov["id"], "overview id ok");
    Assert::assertSame("T1", $ov["title"], "overview title fallback ok");
    Assert::assertSame($rootId, $ov["categoryId"], "overview category ok");
    Assert::assertSame("/未分类", $ov["categoryPath"], "overview category path ok");
    Assert::assertSame((int)strtotime("2024-12-24 00:00:00"), $ov["modifiedTime"], "overview modifiedTime ok");

    $list = $dm->searchNotesByCategory($userId, $rootId);
    Assert::assertSame(1, count($list), "list one overview");

    // explicit version detail check (v1)
    $detailV1 = $dm->findDetailById($userId, $noteId, 1);
    Assert::assertSame("C1", $detailV1["content"], "detail content version 1");
    Assert::assertSame("T1", $detailV1["title"], "detail title version 1");

    $detail = $dm->findDetailById($userId, $noteId, -1);
    Assert::assertSame($noteId, $detail["id"], "detail id ok");
    Assert::assertSame($rootId, $detail["categoryId"], "detail category ok");
    Assert::assertSame("C2", $detail["content"], "detail content latest ok");
    Assert::assertSame("T1", $detail["title"], "detail title fallback ok");
    $today = date("Y-m-d");
    $visited = (int)$pdo->query("SELECT visit_count FROM tb_statistic WHERE note_id = '$noteId' AND date = '$today'")
        ->fetchColumn();
    Assert::assertSame(2, $visited, "visit counted twice");

    // parameter validation for searchNotesByCategory
    try {
        $dm->searchNotesByCategory('', $rootId);
        throw new Exception("should fail on empty userId");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "empty userId 400");
    }
    try {
        $dm->searchNotesByCategory($userId, '');
        throw new Exception("should fail on empty categoryId");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "empty categoryId 400");
    }
    try {
        $dm->searchNotesByCategory($userId, 'non-existent');
        throw new Exception("should fail on not found category");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "not found category 404");
    }

    // permission check: user without role cannot get detail
    $um->register(['phone' => '13999990002', 'nickname' => 'NoRole', 'password' => 'p', 'privatePassword' => 'pp']);
    $noRoleUser = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13999990002'")->fetchColumn();
    try {
        $dm->findDetailById($noRoleUser, $noteId, -1);
        throw new Exception("should fail on no role");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "no role 403");
    }

} catch (Exception $e) {
    throw $e;
}
