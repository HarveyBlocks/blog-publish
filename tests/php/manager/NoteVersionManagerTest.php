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
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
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

    $um->register(['phone' => '13800138011', 'nickname' => 'NV', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138011'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();

    $noteId = "nvm-1";
    $nm->save([
        "id" => $noteId,
        "createTime" => "2024-12-23",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteId, $rootId, Role::AUTHOR);

    $nvm->save([
        "id" => "v1",
        "version" => 1,
        "noteId" => $noteId,
        "userId" => $userId,
        "comment" => "c1",
        "title" => null,
        "content" => "A",
        "modifiedTime" => "2024-12-24"
    ]);
    $nvm->save([
        "id" => "v2",
        "version" => 2,
        "noteId" => $noteId,
        "userId" => $userId,
        "comment" => "c2",
        "title" => "T",
        "content" => null,
        "modifiedTime" => "2024-12-25"
    ]);

    $latest = $nvm->latestNoteById($noteId, -1);
    Assert::assertSame("T", $latest["title"], "latest title fallback works");
    Assert::assertSame("A", $latest["content"], "latest content fallback works");
    Assert::assertSame((int)strtotime("2024-12-25 00:00:00"), $latest["modifiedTime"], "latest modified date returned");

    $nvm->commitNoteUpdate($userId, [
        "noteId" => $noteId,
        "comment" => "c3",
        "title" => "T3",
        "content" => "A3"
    ]);
    $maxV = (int)$pdo->query("SELECT MAX(version) FROM tb_note_version WHERE note_id = '$noteId'")->fetchColumn();
    Assert::assertSame(3, $maxV, "commitNoteUpdate increases version");

    $note2 = "nvm-2";
    $nm->save([
        "id" => $note2,
        "createTime" => "2024-12-23",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($note2, $rootId, Role::AUTHOR);
    $nvm->save([
        "id" => "v1b",
        "version" => 1,
        "noteId" => $note2,
        "userId" => $userId,
        "comment" => "c1b",
        "title" => "TB",
        "content" => "AB",
        "modifiedTime" => "2024-12-26"
    ]);

    $map = $nvm->latestNotesByIds([$noteId, $note2], null);
    Assert::assertSame("T3", $map[$noteId]["title"], "batch picks latest title");
    Assert::assertSame("AB", $map[$note2]["content"], "batch picks latest content");

    $nvm->removeVersionsOver($noteId, 1);
    $countAfter = (int)$pdo->query("SELECT COUNT(1) FROM tb_note_version WHERE note_id = '$noteId'")->fetchColumn();
    Assert::assertSame(1, $countAfter, "removeVersionsOver deletes high versions");

    $hist = $nvm->findHistoryByNoteId($note2);
    Assert::assertTrue(count($hist) === 1, "history returns one row");
    Assert::assertSame(1, $hist[0]["version"], "history sorted asc");

    // removeVersionsOver negative ignores
    $beforeCnt = (int)$pdo->query("SELECT COUNT(1) FROM tb_note_version WHERE note_id = '$note2'")->fetchColumn();
    $nvm->removeVersionsOver($note2, -1);
    $afterCnt = (int)$pdo->query("SELECT COUNT(1) FROM tb_note_version WHERE note_id = '$note2'")->fetchColumn();
    Assert::assertSame($beforeCnt, $afterCnt, "removeVersionsOver negative ignored");

    // findHistoryByNoteId empty id -> 400
    try {
        $nvm->findHistoryByNoteId('');
        throw new Exception("empty noteId should fail");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "findHistory empty 400");
    }

    // commitNoteUpdate without previous version -> 404
    $note3 = "nvm-3";
    $nm->save([
        "id" => $note3,
        "createTime" => "2024-12-23",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($note3, $rootId, Role::AUTHOR);
    try {
        $nvm->commitNoteUpdate($userId, [
            "noteId" => $note3,
            "comment" => "first",
            "title" => "X",
            "content" => "Y"
        ]);
        throw new Exception("commit without previous should fail");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "commit without previous 404");
    }

    // commitNoteUpdate with read-only user -> 403
    $um->register(['phone' => '13800138012', 'nickname' => 'NVRead', 'password' => 'p', 'privatePassword' => 'pp']);
    $readUser = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138012'")->fetchColumn();
    $readRoot = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$readUser' AND path = '/未分类'")
        ->fetchColumn();
    $rm->insert($noteId, $readRoot, Role::READ);
    try {
        $nvm->commitNoteUpdate($readUser, [
            "noteId" => $noteId,
            "comment" => "try",
            "title" => "R",
            "content" => "R"
        ]);
        throw new Exception("read-only commit should fail");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "read-only commit 403");
    }

} catch (Exception $e) {
    throw $e;
}
