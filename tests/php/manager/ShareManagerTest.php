<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/manager/CategoryManager.php';
require_once $root . '/app/manager/RoleManager.php';
require_once $root . '/app/manager/NoteManager.php';
require_once $root . '/app/manager/NoteVersionManager.php';
require_once $root . '/app/manager/DispatchManager.php';
require_once $root . '/app/manager/UserManager.php';
require_once $root . '/app/manager/TagManager.php';
require_once $root . '/app/manager/ShareManager.php';
require_once $root . '/app/pojo/enums/Role.php';
require_once $root . '/app/pojo/enums/NoteType.php';

use app\manager\DispatchManager;
use app\manager\NoteManager;
use app\manager\NoteVersionManager;
use app\manager\RoleManager;
use app\manager\ShareManager;
use app\manager\TagManager;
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
    $rm = new RoleManager();
    $rm->init($ctx);
    $nm = new NoteManager();
    $nm->init($ctx);
    $nvm = new NoteVersionManager();
    $nvm->init($ctx);
    $tm = new TagManager();
    $tm->init($ctx);
    $dm = new DispatchManager();
    $dm->init($ctx);
    $sm = new ShareManager();
    $sm->init($ctx);

    // author
    $um->register(['phone' => '13950000001', 'nickname' => 'Author', 'password' => 'p', 'privatePassword' => 'pp']);
    $authorId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13950000001'")->fetchColumn();
    $authorRoot = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$authorId' AND path = '/未分类'")
        ->fetchColumn();

    $noteId = "share-note-1";
    $nm->save([
        "id" => $noteId,
        "createTime" => "2024-12-20",
        "type" => NoteType::MARKDOWN->value,
        "reminderTime" => null
    ]);
    $rm->insert($noteId, $authorRoot, Role::AUTHOR);
    $tm->addTags($authorId, ["noteId" => $noteId, "tags" => ["s1", "s2"]]);
    $nvm->save([
        "id" => "sv1",
        "version" => 1,
        "noteId" => $noteId,
        "userId" => $authorId,
        "comment" => "c1",
        "title" => "ST",
        "content" => "SC",
        "modifiedTime" => "2024-12-21"
    ]);

    // 通过 ShareManager 直接批量生成分享令牌
    $tokens = $sm->batchInsertTokens([$noteId], Role::READ->value, null);
    Assert::assertSame(1, count($tokens), "create one token");
    $token = $tokens[0]["token"];

    // same user fork (no copy)
    $ovSelf = $sm->fork($authorId, $token);
    Assert::assertSame($noteId, $ovSelf["id"], "self fork overview id");
    Assert::assertSame("ST", $ovSelf["title"], "self fork title");

    // other user fork
    $um->register(['phone' => '13950000002', 'nickname' => 'Forker', 'password' => 'p', 'privatePassword' => 'pp']);
    $forkerId = (string)$pdo->query("SELECT id FROM tb_user WHERE phone = '13950000002'")->fetchColumn();
    $ovOther = $sm->fork($forkerId, $token);
    Assert::assertSame($noteId, $ovOther["id"], "other fork overview id");
    $forkerRoot = (string)$pdo->query("SELECT id FROM tb_category WHERE user_id = '$forkerId' AND path = '/未分类'")
        ->fetchColumn();
    $noteCount = (int)$pdo->query("SELECT SUM(count) FROM tb_category WHERE user_id = '$forkerId'")->fetchColumn();
    Assert::assertTrue($noteCount >= 1, "forked note counted");

    // forkAll
    $batch = $sm->batchInsertTokens([$noteId], Role::READ->value, null);
    $batchToken = $batch[0]["token"];
    $list = $sm->forkAll($forkerId, [$batchToken]);
    Assert::assertTrue(count($list) >= 1, "forkAll returns items");

    // [New Test] forkAll Batch Optimization Logic
    // Setup: Author has CatA (contains NoteA1, NoteA2) and CatB (contains NoteB1)
    // All shared. Forker forks all 3.
    // Expect: 2 copyCategoryTo calls (one for CatA, one for CatB). 
    // Forker gets 2 new categories.

    // Create CatA and CatB for Author
    $catAId = $cm->createCategory($authorId, ["parentId" => $authorRoot, "category" => "CatA"]);
    $catBId = $cm->createCategory($authorId, ["parentId" => $authorRoot, "category" => "CatB"]);

    // Create Notes
    $noteA1 = "nA1";
    $nm->save(["id" => $noteA1, "createTime" => "2024-01-01", "type" => 1]);
    $noteA2 = "nA2";
    $nm->save(["id" => $noteA2, "createTime" => "2024-01-01", "type" => 1]);
    $noteB1 = "nB1";
    $nm->save(["id" => $noteB1, "createTime" => "2024-01-01", "type" => 1]);

    // Set Roles
    $rm->upsert($noteA1, $catAId, Role::AUTHOR);
    $rm->upsert($noteA2, $catAId, Role::AUTHOR);
    $rm->upsert($noteB1, $catBId, Role::AUTHOR);

    // Add Tags
    $tm->addTags($authorId, ["noteId" => $noteA1, "tags" => ["TagA1"]]);
    $tm->addTags($authorId, ["noteId" => $noteB1, "tags" => ["TagB1"]]);

    // Create Versions (needed for Overview)
    $nvm->save(["id" => "vA1", "version" => 1, "noteId" => $noteA1, "userId" => $authorId, "title" => "TitleA1", "content" => "C", "modifiedTime" => 1]);
    $nvm->save(["id" => "vA2", "version" => 1, "noteId" => $noteA2, "userId" => $authorId, "title" => "TitleA2", "content" => "C", "modifiedTime" => 1]);
    $nvm->save(["id" => "vB1", "version" => 1, "noteId" => $noteB1, "userId" => $authorId, "title" => "TitleB1", "content" => "C", "modifiedTime" => 1]);

    // Share
    $tokensA = $sm->batchInsertTokens([$noteA1, $noteA2], Role::READ->value, null);
    $tokensB = $sm->batchInsertTokens([$noteB1], Role::READ->value, null);

    $allTokens = [$tokensA[0]['token'], $tokensA[1]['token'], $tokensB[0]['token']];

    // Fork All
    $forkResults = $sm->forkAll($forkerId, $allTokens);
    Assert::assertSame(3, count($forkResults), "Forked 3 notes");

    // Verify Forker Categories
    // Should have 2 new categories (copies of CatA and CatB)
    // Check by path? copyCategoryTo appends to target's root? No, it recreates path structure.
    // Author Path: /未分类/CatA -> Forker Path: /未分类/CatA
    // Since Forker already has /未分类, it might create /未分类/CatA (if it doesn't exist)
    // Wait, copyCategoryTo implementation:
    // It builds ancestor paths.
    // If Author has /A/B, and Forker has nothing.
    // It copies /A, then /A/B.
    // Here Author has /未分类/CatA. Forker has /未分类.
    // So it should insert /未分类/CatA (if not exists) and /未分类/CatB.

    // Let's verify NoteA1 and NoteA2 have SAME Category ID for Forker
    $forkerRoleA1 = $rm->queryRoleEntity($forkerId, $noteA1);
    $forkerRoleA2 = $rm->queryRoleEntity($forkerId, $noteA2);
    $forkerRoleB1 = $rm->queryRoleEntity($forkerId, $noteB1);

    Assert::assertSame($forkerRoleA1['categoryId'], $forkerRoleA2['categoryId'], "Notes from same source cat should be in same target cat");
    Assert::assertNotSame($forkerRoleA1['categoryId'], $forkerRoleB1['categoryId'], "Notes from diff source cat should be in diff target cat");

    // Verify Tags
    $tagsA1 = $tm->queryByNoteId($forkerId, $noteA1);
    Assert::assertTrue(in_array("TagA1", $tagsA1), "Tags copied for A1");

    // Verify History
    // Hard to check history directly without manager method, query DB
    $histCount = (int)$pdo->query("SELECT count(*) FROM tb_share_history WHERE user_id = '$forkerId'")->fetchColumn();
    Assert::assertTrue($histCount >= 3, "Share history recorded");

    // invalid token: findShare throws 400, fork throws 400
    try {
        $sm->findShare('');
        throw new Exception("findShare should fail for empty token");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "empty token findShare 400");
    }
    try {
        $sm->fork($forkerId, '');
        throw new Exception("fork should fail for empty token");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::BAD_REQUEST->value, $e->http_response_code, "empty token fork 400");
    }

    // expired token
    $expiredRows = $sm->batchInsertTokens([$noteId], Role::READ->value, time() - 5);
    $expiredToken = $expiredRows[0]["token"];
    try {
        $sm->findShare($expiredToken);
        throw new Exception("findShare should fail for expired token");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "expired token findShare 404");
    }
    try {
        $sm->fork($forkerId, $expiredToken);
        throw new Exception("fork should fail for expired token");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "expired token fork 404");
    }

    // forkAll mixed tokens: valid + expired
    $validRows = $sm->batchInsertTokens([$noteId], Role::READ->value, null);
    $validToken = $validRows[0]["token"];
    $mixed = $sm->forkAll($forkerId, [$expiredToken, $validToken]);
    Assert::assertSame(1, count($mixed), "forkAll filters expired tokens");

    // findShares with empty list
    $none = $sm->findShares([]);
    Assert::assertSame(0, count($none), "findShares empty tokens returns empty");

    $boundaryRows = $sm->batchInsertTokens([$noteId], Role::READ->value, time());
    $boundaryToken = $boundaryRows[0]["token"];
    try {
        $sm->findShare($boundaryToken);
        throw new Exception("findShare should fail for boundary expire");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "boundary expire findShare 404");
    }
    try {
        $sm->fork($forkerId, $boundaryToken);
        throw new Exception("fork should fail for boundary expire");
    } catch (\app\http\ServerException $e) {
        Assert::assertSame(\app\http\HttpResponseCode::NOT_FOUND->value, $e->http_response_code, "boundary expire fork 404");
    }
    $dupes = $sm->findShares([$validToken, $validToken]);
    Assert::assertSame(1, count($dupes), "findShares returns unique rows for duplicate inputs");

} catch (Exception $e) {
    throw $e;
}
