<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
require_once $root . '/app/manager/SearchManager.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
require_once $root . '/app/manager/TagManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/pojo/enums/NoteType.php';
require_once $root . '/app/pojo/enums/Role.php';
require_once $root . '/app/pojo/vo/Range.php';

use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use app\pojo\vo\Range;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $sm = $ctx->getSearchManager();
    $nm = $ctx->getNoteManager();
    $rm = $ctx->getRoleManager();
    $nvm = $ctx->getNoteVersionManager();
    $tm = $ctx->getTagManager();
    $um = $ctx->getUserManager();

    // Seed user and categories
    $um->register(['phone' => '13912340001', 'nickname' => 'SearchUser', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13912340001'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();

    // Seed notes
    $noteA = "s-note-A";
    $nm->save([
        "id" => $noteA,
        "createTime" => "2024-12-20",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteA, $rootId, Role::AUTHOR);
    $tm->addTags($userId, ["noteId" => $noteA, "tags" => ["java", "work"]]);
    $nvm->save([
        "id" => "sv-A1",
        "version" => 1,
        "noteId" => $noteA,
        "userId" => $userId,
        "comment" => "init",
        "title" => "Java Basics",
        "content" => "Java是编译型语言，很多人喜欢Java。",
        "modifiedTime" => "2024-12-21"
    ]);

    $noteB = "s-note-B";
    $nm->save([
        "id" => $noteB,
        "createTime" => "2024-12-22",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => time() + 3600
    ]);
    $rm->insert($noteB, $rootId, Role::AUTHOR);
    $tm->addTags($userId, ["noteId" => $noteB, "tags" => ["python", "work"]]);
    $nvm->save([
        "id" => "sv-B1",
        "version" => 1,
        "noteId" => $noteB,
        "userId" => $userId,
        "comment" => "init",
        "title" => "Python Guide",
        "content" => "Python is great for scripting.",
        "modifiedTime" => "2024-12-23"
    ]);

    // complexSearch with keyword 'Java'
    $dto = [
        "search" => "Java",
        "createTimeRange" => ["start" => "2024-12-19", "end" => "2024-12-31"],
        "privatePassword" => null,
        "modifiedTimeRange" => null,
        "isReminderNote" => null,
        "reminderTimeRange" => null,
        "sortList" => [
            ["field" => "createTime", "sort" => -1]
        ]
    ];
    $list = $sm->complexSearch($userId, $dto);
    Assert::assertSame(1, count($list), "Only Java note matches");
    Assert::assertSame($noteA, $list[0]["id"], "First result Java note A");
    Assert::assertTrue(count($list[0]["contentPieces"]) >= 1, "Pieces exist");

    // reminderAfterNow check using basicFilter
    $now = time();
    $range = new Range((string)$now, null);
    $rem = $sm->basicFilter($userId, null, null, true, $range);
    $ids = array_map(fn($e) => $e["id"], $rem);
    Assert::assertTrue(in_array($noteB, $ids), "Reminder includes noteB");

    // Test searchNoteSatisfyAllTags
    // Note A has tags: java, work
    // Note B has tags: python, work
    $resWork = $sm->searchNoteSatisfyAllTags($userId, ["tags" => ["work"]]);
    Assert::assertSame(2, count($resWork), "Both notes have tag 'work'");

    $resJavaWork = $sm->searchNoteSatisfyAllTags($userId, ["tags" => ["java", "work"]]);
    Assert::assertSame(1, count($resJavaWork), "Only noteA has java and work");
    Assert::assertSame($noteA, $resJavaWork[0]["id"]);

    $resMix = $sm->searchNoteSatisfyAllTags($userId, ["tags" => ["python", "java"]]);
    Assert::assertSame(0, count($resMix), "No note has both python and java");

    // Test basicFilter with Range objects directly
    $createRange = new Range("2024-12-19", "2024-12-31");
    $filtered = $sm->basicFilter($userId, null, $createRange, null, null);
    Assert::assertTrue(count($filtered) >= 1, "basicFilter with Range object should return results");

    // Test SortList ignoring invalid fields
    // 'content' is not in SortField enum, so it should be ignored.
    // 'createTime' is valid.
    $dtoSort = [
        "search" => "Java",
        "sortList" => [
            ["field" => "content", "sort" => 1], // Should be ignored
            ["field" => "createTime", "sort" => -1]
        ]
    ];
    $listSort = $sm->complexSearch($userId, $dtoSort);
    Assert::assertSame($noteA, $listSort[0]["id"], "Should sort by createTime, ignoring invalid field 'content'");

    echo "SearchManager tests passed!\n";

} catch (Throwable $e) {
    echo "Test Failed: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
    exit(1);
}

