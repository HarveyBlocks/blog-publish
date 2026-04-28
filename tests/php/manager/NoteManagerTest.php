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
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/http/ServerException.php';
require_once $root . '/app/http/HttpResponseCode.php';
require_once $root . '/app/pojo/enums/Role.php';
require_once $root . '/app/pojo/enums/NoteType.php';

use app\http\HttpResponseCode;
use app\http\ServerException;
use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $cm = $ctx->getCategoryManager();
    $rm = $ctx->getRoleManager();
    $nm = $ctx->getNoteManager();
    $um = $ctx->getUserManager();

    // Register users and defaults
    $um->register(['phone' => '13800138010', 'nickname' => 'U', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138010'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();
    $privId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/私密'")
        ->fetchColumn();

    // Seed a note and author role
    $noteId = "note-x";
    $nm->save([
        "id" => $noteId,
        "createTime" => "2024-12-22",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteId, $rootId, Role::AUTHOR);

    try {
        $nm->save([
            "id" => "bad-type",
            "createTime" => "2024-12-22",
            "type" => 999,
            "reminderTime" => null
        ]);
        throw new Exception("invalid type should fail");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "invalid type 400");
    }
    try {
        $nm->save([
            "id" => "bad-date",
            "createTime" => "",
            "type" => NoteType::MARKDOWN->value,
            "reminderTime" => null
        ]);
        throw new Exception("empty createTime should fail");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "empty createTime 400");
    }
    try {
        $nm->save([
            "id" => $noteId,
            "createTime" => "2024-12-22",
            "type" => NoteType::MARKDOWN->value,
            "reminderTime" => null
        ]);
        throw new Exception("duplicate id should fail");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "duplicate id 400");
    }

    // Test findById
    $one = $nm->findById($noteId);
    Assert::assertSame($noteId, $one["id"], "findById returns correct id");
    Assert::assertSame(NoteType::MARKDOWN->value, $one["type"], "type enum stored as int");
    Assert::assertSame(null, $one["reminder_time"], "reminderTime is null");

    // Test findByIds
    // Bulk insert 10 notes in a single SQL to verify performance path and avoid N+1
    $values = [];
    $params = [];
    for ($i = 0; $i < 10; $i++) {
        $values[] = "(?, ?, NULL, ?, 0)";
        $params[] = "note-$i";
        $params[] = "2024-12-2" . ($i % 9);
        $params[] = NoteType::MARKDOWN->value;
    }
    $sql = "INSERT INTO tb_note(id, create_time, reminder_time, type, deleted) VALUES " . implode(",", $values);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $ids = array_map(fn($i) => "note-$i", range(0, 9));
    $many = $nm->findByIds($ids);
    Assert::assertSame(10, count($many), "findByIds returns 10 rows");

    // setReminderTime: cancel
    $nm->setReminderTime($userId, ["noteId" => $noteId, "reminderTime" => null]);
    $rt1 = $pdo->query("SELECT reminder_time FROM tb_note WHERE id = '$noteId'")->fetchColumn();
    Assert::assertTrue($rt1 === null, "cancel reminder sets null");

    // setReminderTime: past -> ignore
    $past = (string)(time() - 10);
    $nm->setReminderTime($userId, ["noteId" => $noteId, "reminderTime" => $past]);
    $rt2 = $pdo->query("SELECT reminder_time FROM tb_note WHERE id = '$noteId'")->fetchColumn();
    Assert::assertTrue($rt2 === null, "past reminder ignored");

    // setReminderTime: future -> set
    $futureInt = (int)(time() + 3600);
    $nm->setReminderTime($userId, ["noteId" => $noteId, "reminderTime" => $futureInt]);
    $rt3 = $pdo->query("SELECT reminder_time FROM tb_note WHERE id = '$noteId'")->fetchColumn();
    Assert::assertSame($futureInt, (int)$rt3, "future reminder set");

    // setReminderTime: private category -> 403
    $rm->moveNoteCategory($userId, ["noteId" => $noteId, "categoryId" => $privId]);
    try {
        $nm->setReminderTime($userId, ["noteId" => $noteId, "reminderTime" => (string)(time() + 7200)]);
        throw new Exception("should throw 403 for private category");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "private category forbidden");
    }
    // Move back to root
    $rm->moveNoteCategory($userId, ["noteId" => $noteId, "categoryId" => $rootId]);

    // setReminderTime: non-author -> 403
    // Create a second user with READ role
    $um->register(['phone' => '13800138011', 'nickname' => 'U2', 'password' => 'p2', 'privatePassword' => 'pp2']);
    $user2 = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13800138011'")->fetchColumn();
    $u2root = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$user2' AND path = '/未分类'")
        ->fetchColumn();
    $rm->insert($noteId, $u2root, Role::READ);
    try {
        $nm->setReminderTime($user2, ["noteId" => $noteId, "reminderTime" => (string)(time() + 7200)]);
        throw new Exception("should throw 403 for non-author");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "non-author forbidden");
    }

    // Performance: findByIds 500 ids under threshold
    $values = [];
    $params = [];
    $ids500 = [];
    for ($i = 0; $i < 500; $i++) {
        $values[] = "(?, ?, NULL, ?, 0)";
        $params[] = "bulk_$i";
        $params[] = "2024-12-01";
        $params[] = NoteType::MARKDOWN->value;
        $ids500[] = "bulk_$i";
    }
    $sql = "INSERT INTO tb_note(id, create_time, reminder_time, type, deleted) VALUES " . implode(",", $values);
    $pdo->prepare($sql)->execute($params);
    $start = microtime(true);
    $res500 = $nm->findByIds($ids500);
    $elapsed = microtime(true) - $start;
    Assert::assertSame(500, count($res500), "findByIds returns 500 rows");
    Assert::assertTrue($elapsed < 1.5, "findByIds(500) under 1.5s");

} catch (Exception $e) {
    throw $e;
}
