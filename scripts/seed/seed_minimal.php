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
require_once __DIR__ . '/../../app/pojo/enums/Role.php';
require_once __DIR__ . '/../../app/pojo/enums/NoteType.php';
require_once __DIR__ . '/../../app/util/UUID.php';

use app\ApplicationContext;
use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use app\SimpleApplicationConfig;
use app\util\UUID;

$ctx = new ApplicationContext(new SimpleApplicationConfig());
$pdo = $ctx->getPdo();
$um = $ctx->getUserManager();
$cm = $ctx->getCategoryManager();
$rm = $ctx->getRoleManager();
$nm = $ctx->getNoteManager();
$vm = $ctx->getNoteVersionManager();
$tm = $ctx->getTagManager();
$sm = $ctx->getStatisticManager();

$userDto = $um->register(['phone' => '13900000001', 'nickname' => 'SeedUser', 'password' => 'p1', 'privatePassword' => 'pp1']);
$userId = $userDto['id'];

$stmt = $pdo->prepare("SELECT id, path FROM tb_category WHERE user_id = :uid AND deleted = 0");
$stmt->execute(['uid' => $userId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$uncatId = null;
foreach ($rows as $r) {
    if ($r['path'] === '/未分类') {
        $uncatId = $r['id'];
        break;
    }
}
if ($uncatId === null) {
    $uncatId = $cm->createCategory($userId, ['parentId' => null, 'category' => '未分类']);
}

$now = time();
$notes = [];
for ($i = 0; $i < 5; $i++) {
    $nid = UUID::generate();
    $nm->save([
        'id' => $nid,
        'createTime' => $now - $i * 86400,
        'type' => NoteType::MARKDOWN->value,
        'reminderTime' => null,
    ]);
    $rm->insert($nid, $uncatId, Role::AUTHOR);
    $vm->save([
        'id' => UUID::generate(),
        'version' => 1,
        'noteId' => $nid,
        'userId' => $userId,
        'comment' => 'init',
        'title' => '种子笔记 ' . ($i + 1),
        'content' => '用于统计测试的最小数据集。',
        'modifiedTime' => $now - $i * 86400,
    ]);
    $tm->addTags($userId, ['noteId' => $nid, 'tags' => ['测试', '统计']]);
    $notes[] = $nid;
}

for ($d = 0; $d < 7; $d++) {
    $dateStr = date('Y-m-d', strtotime("-$d days"));
    foreach ($notes as $nid) {
        $cnt = random_int(1, 3);
        $stmt = $pdo->prepare("
            INSERT INTO tb_statistic (note_id, date, visit_count) VALUES (:nid,:date,:cnt)
            ON CONFLICT(note_id, date) DO UPDATE SET visit_count = visit_count + excluded.visit_count
        ");
        $stmt->execute(['nid' => $nid, 'date' => $dateStr, 'cnt' => $cnt]);
    }
}

echo json_encode(['ok' => true, 'userId' => $userId, 'notes' => $notes], JSON_UNESCAPED_UNICODE);

