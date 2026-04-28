<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once $root . '/app/manager/StatisticManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/pojo/enums/Role.php';

use app\pojo\enums\Role;
use app\util\UUID;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $sm = $ctx->getStatisticManager();
    $um = $ctx->getUserManager();
    $log = new \tests\php\utils\Mocks\MockLogger();

    echo "Starting StatisticManager Test\n";

    // 1. Setup User
    $registerDto = [
        'phone' => '13800138000',
        'nickname' => 'StatUser',
        'password' => 'password123',
        'privatePassword' => 'private123'
    ];
    $um->register($registerDto);
    $userId = $pdo->query("SELECT id FROM tb_user WHERE phone = '13800138000'")->fetchColumn();
    Assert::assertTrue($userId !== false, "User should be registered");

    // 2. Setup Category (Default categories created)
    $categoryId = $pdo->query("SELECT id FROM tb_category WHERE user_id = '$userId' LIMIT 1")->fetchColumn();
    Assert::assertTrue($categoryId !== false, "Category should exist");

    // 3. Setup Note
    $noteId1 = UUID::generate();
    $pdo->exec("INSERT INTO tb_note (id, create_time, type, deleted) VALUES ('$noteId1', " . time() . ", 1, 0)");

    // 4. Setup Role
    $pdo->exec("INSERT INTO tb_role (note_id, category_id, role) VALUES ('$noteId1', '$categoryId', " . Role::AUTHOR->value . ")");

    // 5. Test visit()
    echo "Testing visit()...\n";
    $sm->visit($noteId1);
    $sm->visit($noteId1);

    $today = date("Y-m-d");
    $count = $pdo->query("SELECT visit_count FROM tb_statistic WHERE note_id = '$noteId1' AND date = '$today'")
        ->fetchColumn();
    Assert::assertSame(2, (int)$count, "Visit count should be 2");

    // 6. Test top()
    echo "Testing top()...\n";
    // Insert past data
    $pastDate = date("Y-m-d", strtotime("-2 days"));
    $pdo->exec("INSERT INTO tb_statistic (note_id, date, visit_count) VALUES ('$noteId1', '$pastDate', 10)");

    $top = $sm->top($userId);
    // Expected: noteId1 has 12 visits (2 today + 10 past)
    Assert::assertSame(1, count($top), "Should have 1 top note");
    Assert::assertSame($noteId1, $top[0]['note_id']);
    Assert::assertSame(12, $top[0]['visitCountSum']);

    // 7. Test latestDay()
    echo "Testing latestDay()...\n";
    // latestDay = 5 days. Should include pastDate (2 days ago) and today.
    $stats = $sm->latestDay($userId, 5);
    Assert::assertSame(1, count($stats), "Should return stats for 1 note");
    Assert::assertSame($noteId1, $stats[0]['note_id']);

    $records = $stats[0]['dateRecode'];
    // Should be sorted by date ASC: pastDate, today
    Assert::assertSame(2, count($records));
    Assert::assertSame($pastDate, $records[0]['date']);
    Assert::assertSame(10, $records[0]['visitCount']);
    Assert::assertSame($today, $records[1]['date']);
    Assert::assertSame(2, $records[1]['visitCount']);

    // Test filtering by latestDay
    $statsShort = $sm->latestDay($userId, 1);
    Assert::assertSame(1, count($statsShort));
    Assert::assertSame(1, count($statsShort[0]['dateRecode']), "Should only have 1 record for short range");
    Assert::assertSame($today, $statsShort[0]['dateRecode'][0]['date']);

    echo "All tests passed!\n";

} catch (Throwable $e) {
    echo "Test Failed: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
    exit(1);
}
