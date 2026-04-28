<?php

require_once __DIR__ . '/../../app/ApplicationContext.php';
require_once __DIR__ . '/../../app/ApplicationConfig.php';
require_once __DIR__ . '/../../app/SimpleApplicationConfig.php';
require_once __DIR__ . '/../../app/manager/UserManager.php';
require_once __DIR__ . '/../../app/manager/CategoryManager.php';
require_once __DIR__ . '/../../app/manager/RoleManager.php';
require_once __DIR__ . '/../../app/manager/NoteManager.php';
require_once __DIR__ . '/../../app/manager/NoteVersionManager.php';
require_once __DIR__ . '/../../app/manager/TagManager.php';
require_once __DIR__ . '/../../app/manager/StatisticManager.php';
require_once __DIR__ . '/../../app/util/UUID.php';

use app\ApplicationContext;
use app\SimpleApplicationConfig;
use app\util\UUID;

$ctx = new ApplicationContext(new SimpleApplicationConfig());
$pdo = $ctx->getPdo();
$userManager = $ctx->getUserManager();
$categoryManager = $ctx->getCategoryManager();
$roleManager = $ctx->getRoleManager();
$noteManager = $ctx->getNoteManager();
$versionManager = $ctx->getNoteVersionManager();
$tagManager = $ctx->getTagManager();
$statManager = $ctx->getStatisticManager();

function pick(array $arr) {
    return $arr[random_int(0, count($arr) - 1)];
}

$pdo->beginTransaction();

// 1) 用户
$users = [
    ['phone' => '13900000001', 'nickname' => 'Alice', 'password' => 'p1'],
    ['phone' => '13900000002', 'nickname' => 'Bob', 'password' => 'p2'],
    ['phone' => '13900000003', 'nickname' => 'Carol', 'password' => 'p3'],
];
$userDtos = [];
foreach ($users as $u) {
    // register 返回 {id, nickname, phone}
    $userDtos[] = $userManager->register($u);
}

// 2) 默认分类
foreach ($userDtos as $ud) {
    $categoryManager->generatorDefault($ud['id']);
}

// 查询分类ID映射
function loadCategories(PDO $pdo, string $userId): array {
    $stmt = $pdo->prepare("SELECT id, path FROM tb_category WHERE user_id = :uid AND deleted = 0");
    $stmt->execute(['uid' => $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $r) {
        $map[$r['path']] = $r['id'];
    }
    return $map;
}

// 3) 生成笔记、角色、版本、标签、统计
$tagsPool = ['工作', '学习', '后端', '前端', '日志', '算法', '数据库', '架构'];
$types = [0, 1]; // 假设 0: MARKDOWN, 1: RICH_TEXT
$now = time();

foreach ($userDtos as $ud) {
    $uid = $ud['id'];
    $cats = loadCategories($pdo, $uid);
    $workCat = $cats['/工作'] ?? reset($cats);
    $uncat = $cats['/未分类'] ?? $workCat;

    $noteIds = [];
    for ($i = 0; $i < 10; $i++) {
        $nid = UUID::generate();
        $type = pick($types);
        $stmt = $pdo->prepare("INSERT INTO tb_note (id, create_time, reminder_time, type, deleted) VALUES (:id, :cd, NULL, :type, 0)");
        $stmt->execute(['id' => $nid, 'cd' => $now - $i * 86400, 'type' => $type]);
        $noteIds[] = $nid;
    }

    // 角色绑定（半数放到工作，半数未分类）
    $roleValues = [];
    foreach ($noteIds as $idx => $nid) {
        $cid = ($idx % 2 === 0) ? $workCat : $uncat;
        $roleValues[] = "('$nid','$cid',0)";
    }
    $pdo->exec("INSERT INTO tb_role (note_id, category_id, role) VALUES " . implode(',', $roleValues));

    // 版本与标签
    foreach ($noteIds as $idx => $nid) {
        $title = "笔记{$idx}-{$ud['nickname']}";
        $content = "这是 {$ud['nickname']} 的第 {$idx} 篇测试笔记，包含若干关键字与长文本用于检索与统计演示。";
        $versionManager->saveNewVersion($nid, $uid, [
            'comment' => 'seed_init',
            'title' => $title,
            'content' => $content,
            'modifiedTime' => $now - $idx * 43200,
        ]);
        $pickedTags = array_unique([pick($tagsPool), pick($tagsPool), pick($tagsPool)]);
        foreach ($pickedTags as $tg) {
            $stmt = $pdo->prepare("INSERT INTO tb_tag (user_id, note_id, tag) VALUES (:uid,:nid,:tag)");
            $stmt->execute(['uid' => $uid, 'nid' => $nid, 'tag' => $tg]);
        }
    }

    // 统计（最近 7 天随机访问）
    for ($d = 0; $d < 7; $d++) {
        $dateStr = date('Y-m-d', strtotime("-$d days"));
        foreach ($noteIds as $nid) {
            $cnt = random_int(0, 3);
            if ($cnt > 0) {
                $stmt = $pdo->prepare("
                    INSERT INTO tb_statistic (note_id, date, visit_count) VALUES (:nid,:date,:cnt)
                    ON CONFLICT(note_id, date) DO UPDATE SET visit_count = visit_count + excluded.visit_count
                ");
                $stmt->execute(['nid' => $nid, 'date' => $dateStr, 'cnt' => $cnt]);
            }
        }
    }
}

$pdo->commit();

echo json_encode(['ok' => true, 'users' => array_map(fn($u) => $u['id'], $userDtos)], JSON_UNESCAPED_UNICODE);
