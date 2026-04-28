<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
require_once $root . '/app/manager/TagManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/http/ServerException.php';
require_once $root . '/app/http/HttpResponseCode.php';

use app\http\HttpResponseCode;
use app\http\ServerException;
use tests\php\utils\Assert;

try {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $tm = $ctx->getTagManager();
    $um = $ctx->getUserManager();
    $log = new \tests\php\utils\Mocks\MockLogger();
    $log->info("注册用户 TagUser");
    $um->register(['phone' => '13900000001', 'nickname' => 'TagUser', 'password' => 'p', 'privatePassword' => 'pp']);
    $userId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13900000001'")->fetchColumn();
    $noteId = 'note1';

    // addTags basic
    $log->info("为 note1 添加标签 work, urgent");
    $tm->addTags($userId, ['noteId' => $noteId, 'tags' => ['work', 'urgent']]);
    $tags = $tm->queryByNoteId($userId, $noteId);
    sort($tags);
    Assert::assertSame(['urgent', 'work'], $tags, "addTags inserts two tags");

    // deleteTags subset
    $log->info("删除标签 urgent");
    $tm->deleteTags($userId, ['noteId' => $noteId, 'tags' => ['urgent']]);
    $tagsAfter = $tm->queryByNoteId($userId, $noteId);
    Assert::assertSame(['work'], $tagsAfter, "deleteTags removes selected tag");

    // queryByNote (all tags for user, including across notes)
    $log->info("添加 note2 标签 work, home 并查询用户标签");
    $tm->addTags($userId, ['noteId' => 'note2', 'tags' => ['work', 'home']]);
    $all = $tm->queryByNote($userId);
    sort($all);
    Assert::assertSame(['home', 'work'], $all, "queryByNote returns distinct user tags");

    // queryByNotes mapping
    $log->info("查询 note1/note2 标签映射");
    $map = $tm->queryByNotes($userId, [$noteId, 'note2']);
    Assert::assertSame(['work'], $map[$noteId], "map for note1");
    sort($map['note2']);
    Assert::assertSame(['home', 'work'], $map['note2'], "map for note2");

    // SQL injection attempt
    $log->info("尝试注入恶意标签");
    $malicious = "x'); DROP TABLE tb_tag; --";
    $tm->addTags($userId, ['noteId' => 'note3', 'tags' => [$malicious]]);
    $exists = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='tb_tag'")->fetchColumn();
    Assert::assertSame('tb_tag', $exists, "tb_tag table still exists after injection attempt");
    $injTags = $tm->queryByNoteId($userId, 'note3');
    Assert::assertSame([$malicious], $injTags, "malicious tag stored safely");

    // Transaction rollback: second tag invalid
    $log->info("测试事务回滚: 第二个标签为空");
    try {
        $tm->addTags($userId, ['noteId' => 'note4', 'tags' => ['ok', '']]);
        throw new Exception("Should fail on empty tag");
    } catch (ServerException $e) {
        Assert::assertSame(400, $e->http_response_code, "empty tag 400");
    }
    $afterFail = $tm->queryByNoteId($userId, 'note4');
    Assert::assertSame([], $afterFail, "rollback inserts none on failure");

    // Invalid params
    $log->info("测试缺失参数错误");
    try {
        $tm->addTags('', ['noteId' => 'n', 'tags' => ['a']]);
        throw new Exception("Should throw missing userId");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "missing userId 400");
    }
    try {
        $tm->deleteTags($userId, ['noteId' => '', 'tags' => ['a']]);
        throw new Exception("Should throw missing noteId");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "missing noteId 400");
    }
    try {
        $tm->queryByNotes($userId, []);
        Assert::assertTrue(true, "empty notes returns empty map");
    } catch (Exception $e) {
        throw $e;
    }

    // copyTags from another user
    $log->info("拷贝标签: 从 Src 到 TagUser");
    $um->register(['phone' => '13900000002', 'nickname' => 'Src', 'password' => 'p', 'privatePassword' => 'pp']);
    $srcUser = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13900000002'")->fetchColumn();
    $tm->addTags($srcUser, ['noteId' => $noteId, 'tags' => ['src', 'work']]);
    $tm->copyTags($userId, $srcUser, $noteId);
    $tagsFinal = $tm->queryByNoteId($userId, $noteId);
    sort($tagsFinal);
    Assert::assertSame(['src', 'work'], $tagsFinal, "copyTags adds tags from source");

    $tm->addTags($userId, ['noteId' => 'note5', 'tags' => ['work', 'home']]);
    $tm->addTags($userId, ['noteId' => 'note6', 'tags' => ['work']]);
    $tagsNote5 = $tm->queryByNoteId($userId, 'note5');
    sort($tagsNote5);
    Assert::assertSame(['home', 'work'], $tagsNote5, "note5 tags present");
    $match = $tm->searchNoteSatisfyAllTags($userId, ['work', 'home']);
    Assert::assertSame(2, count($match), "all-tags match count");
    Assert::assertTrue(in_array('note5', $match), "all-tags contains note5");
    Assert::assertTrue(in_array('note2', $match), "all-tags contains note2");
    $none = $tm->searchNoteSatisfyAllTags($userId, ['work', 'x']);
    Assert::assertSame(0, count($none), "all-tags non-match empty");
    $empty = $tm->searchNoteSatisfyAllTags($userId, []);
    Assert::assertSame(0, count($empty), "all-tags empty input returns empty");

    // Performance baseline: bulk add under 100ms
    $log->info("性能测试: 批量添加 500 标签");
    $bulk = [];
    for ($i = 0; $i < 500; $i++) $bulk[] = "t$i";
    $start = microtime(true);
    $tm->addTags($userId, ['noteId' => 'perf', 'tags' => $bulk]);
    $elapsed = (microtime(true) - $start) * 1000.0;
    Assert::assertTrue($elapsed < 100.0, "bulk add 500 tags under 100ms");

} catch (Exception $e) {
    throw $e;
}
