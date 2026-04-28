<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
require_once $root . '/app/manager/CalendarManager.php';
require_once $root . '/app/manager/HistoryManager.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
require_once $root . '/app/manager/TagManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/pojo/enums/NoteType.php';
require_once $root . '/app/pojo/enums/Role.php';

use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $cm = $ctx->getCalendarManager();
    $hm = $ctx->getHistoryManager();
    $nm = $ctx->getNoteManager();
    $rm = $ctx->getRoleManager();
    $nvm = $ctx->getNoteVersionManager();
    $tm = $ctx->getTagManager();
    $um = $ctx->getUserManager();

    // Seed user
    $phone = '1391234' . rand(1000, 9999);
    $um->register(['phone' => $phone, 'nickname' => 'CalHistUser', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '$phone'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();

    // --- Calendar Test ---
    $noteRem = "c-note-rem-" . uniqid();
    $futureTime = time() + 3600; // 1 hour later
    $nm->save([
        "id" => $noteRem,
        "createTime" => date("Y-m-d H:i:s"),
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => $futureTime
    ]);
    $rm->insert($noteRem, $rootId, Role::AUTHOR);
    $nvm->save([
        "id" => "cv-" . uniqid(),
        "version" => 1,
        "noteId" => $noteRem,
        "userId" => $userId,
        "comment" => "init",
        "title" => "Reminder Note",
        "content" => "Don't forget",
        "modifiedTime" => date("Y-m-d H:i:s")
    ]);

    $rems = $cm->reminderAfterNow($userId);
    Assert::assertTrue(count($rems) >= 1, "Should find reminder");
    $found = false;
    foreach ($rems as $r) {
        if ($r['id'] === $noteRem) $found = true;
    }
    Assert::assertTrue($found, "Found specific reminder note");

    $rems24 = $cm->reminderIn24H($userId);
    $found24 = false;
    foreach ($rems24 as $r) {
        if ($r['id'] === $noteRem) $found24 = true;
    }
    Assert::assertTrue($found24, "Found in 24h");

    // --- History Test ---
    $noteHist = "h-note-hist-" . uniqid();
    $nm->save([
        "id" => $noteHist,
        "createTime" => date("Y-m-d H:i:s"),
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteHist, $rootId, Role::AUTHOR);

    // v1
    $nvm->save([
        "id" => "hv-1-" . uniqid(),
        "version" => 1,
        "noteId" => $noteHist,
        "userId" => $userId,
        "comment" => "v1",
        "title" => "Title V1",
        "content" => "Content V1",
        "modifiedTime" => date("Y-m-d H:i:s", time() - 1000)
    ]);
    // v2
    $nvm->save([
        "id" => "hv-2-" . uniqid(),
        "version" => 2,
        "noteId" => $noteHist,
        "userId" => $userId,
        "comment" => "v2",
        "title" => "Title V2",
        "content" => "Content V2",
        "modifiedTime" => date("Y-m-d H:i:s")
    ]);

    $historyList = $hm->searchHistory($userId, $noteHist);
    Assert::assertSame(2, count($historyList), "Should have 2 versions");

    // Check details
    $detailV1 = $hm->getHistoryDetail($userId, $noteHist, 1);
    Assert::assertSame("Title V1", $detailV1["title"]);

    $detailV2 = $hm->getHistoryDetail($userId, $noteHist, 2);
    Assert::assertSame("Title V2", $detailV2["title"]);

    // Back to version 1 (should delete version 2)
    $hm->backToHistory($userId, $noteHist, 1);

    $historyListAfter = $hm->searchHistory($userId, $noteHist);
    Assert::assertSame(1, count($historyListAfter), "Should have 1 version after rollback");
    Assert::assertSame(1, $historyListAfter[0]["version"], "Remaining version is 1");

    echo "Calendar and History Manager tests passed!\n";

} catch (Throwable $e) {
    echo "Test Failed: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
    exit(1);
}
