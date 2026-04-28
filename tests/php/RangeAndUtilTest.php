<?php

require_once __DIR__ . '/utils/Assert.php';
require_once __DIR__ . '/utils/TestContext.php';
$root = dirname(__DIR__, 2);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/utils/Mocks/MockLogger.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/pojo/enums/Role.php';
require_once $root . '/app/pojo/enums/NoteType.php';
require_once $root . '/app/pojo/vo/Range.php';
require_once $root . '/app/util/ManagerUtil.php';

use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use app\pojo\vo\Range;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $um = $ctx->getUserManager();
    $rm = $ctx->getRoleManager();
    $nm = $ctx->getNoteManager();
    $nvm = $ctx->getNoteVersionManager();

    $um->register(['phone' => '13977770001', 'nickname' => 'RUser', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13977770001'")->fetchColumn();
    $rootId = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' AND path = '/未分类'")
        ->fetchColumn();

    $noteId = "range-note-1";
    $nm->save([
        "id" => $noteId,
        "createTime" => "2024-12-20",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteId, $rootId, Role::AUTHOR);
    $nvm->save(["id" => "rv1", "version" => 1, "noteId" => $noteId, "userId" => $userId, "comment" => "c", "title" => null, "content" => "A1", "modifiedTime" => "2024-12-21"]);
    $nvm->save(["id" => "rv2", "version" => 2, "noteId" => $noteId, "userId" => $userId, "comment" => "c", "title" => "T2", "content" => null, "modifiedTime" => "2024-12-22"]);

    $note2 = "range-note-2";
    $nm->save([
        "id" => $note2,
        "createTime" => "2024-12-20",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($note2, $rootId, Role::AUTHOR);
    $nvm->save(["id" => "rv1b", "version" => 1, "noteId" => $note2, "userId" => $userId, "comment" => "c", "title" => "TB", "content" => "AB", "modifiedTime" => "2024-12-26"]);

    $mapAll = $nvm->latestNotesByIds([$noteId, $note2], null);
    Assert::assertSame("T2", $mapAll[$noteId]["title"], "null range merges title");
    Assert::assertSame("AB", $mapAll[$note2]["content"], "null range merges content");

    $rangeArr = ["lower" => "2024-12-22", "upper" => null];
    $mapUpperInf = $nvm->latestNotesByIds([$noteId, $note2], $rangeArr);
    Assert::assertSame("T2", $mapUpperInf[$noteId]["title"], "upper null considered infinite");

    $rangeObj = new Range(null, "2024-12-22");
    $mapLowerInf = $nvm->latestNotesByIds([$noteId, $note2], $rangeObj);
    Assert::assertSame("T2", $mapLowerInf[$noteId]["title"], "lower null considered infinite past");

    $ph = \app\util\ManagerUtil::placeholders(3);
    Assert::assertSame("?,?,?", $ph, "placeholders 3");
    $tuples = \app\util\ManagerUtil::repeatTuples(2, 3);
    Assert::assertSame("(?,?,?),(?,?,?)", $tuples, "repeatTuples 2x3");

} catch (Exception $e) {
    throw $e;
}
