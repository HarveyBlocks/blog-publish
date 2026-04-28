<?php

require_once __DIR__ . '/../../app/ApplicationContext.php';
require_once __DIR__ . '/../../app/SimpleApplicationConfig.php';
require_once __DIR__ . '/../../app/manager/UserManager.php';
require_once __DIR__ . '/../../app/manager/CategoryManager.php';
require_once __DIR__ . '/../../app/manager/RoleManager.php';
require_once __DIR__ . '/../../app/manager/NoteManager.php';
require_once __DIR__ . '/../../app/manager/NoteVersionManager.php';
require_once __DIR__ . '/../../app/manager/TagManager.php';
require_once __DIR__ . '/../../app/pojo/enums/Role.php';
require_once __DIR__ . '/../../app/pojo/enums/NoteType.php';
require_once __DIR__ . '/../../app/util/UUID.php';

use app\ApplicationContext;
use app\pojo\enums\NoteType;
use app\pojo\enums\Role;
use app\SimpleApplicationConfig;
use app\util\UUID;

$ctx = new ApplicationContext(new SimpleApplicationConfig());
$um = $ctx->getUserManager();
$cm = $ctx->getCategoryManager();
$rm = $ctx->getRoleManager();
$nm = $ctx->getNoteManager();
$vm = $ctx->getNoteVersionManager();
$tm = $ctx->getTagManager();

function pick(array $arr) {
    return $arr[random_int(0, count($arr) - 1)];
}

$users = [
    ['phone' => '13900010001', 'nickname' => 'Alice', 'password' => 'p1', 'privatePassword' => 'pp1'],
    ['phone' => '13900010002', 'nickname' => 'Bob', 'password' => 'p2', 'privatePassword' => 'pp2'],
    ['phone' => '13900010003', 'nickname' => 'Carol', 'password' => 'p3', 'privatePassword' => 'pp3'],
];

$tagPool = ['工作', '学习', '后端', '前端', '日志', '算法', '数据库', '架构', '测试', '演示'];
$types = [NoteType::MARKDOWN, NoteType::RICH_TEXT];
$now = time();

$created = [];

foreach ($users as $u) {
    $ud = $um->register($u);
    $userId = $ud['id'];
    $testCatId = $cm->createCategory($userId, ['parentId' => null, 'category' => '测试数据']);
    $noteIds = [];
    for ($i = 0; $i < 12; $i++) {
        $nid = UUID::generate();
        $cd = $now - $i * 86400;
        $nm->save([
            'id' => $nid,
            'createTime' => $cd,
            'type' => pick($types)->value,
            'reminderTime' => null,
        ]);
        $rm->insert($nid, $testCatId, Role::AUTHOR);
        $vid = UUID::generate();
        $vm->save([
            'id' => $vid,
            'version' => 1,
            'noteId' => $nid,
            'userId' => $userId,
            'comment' => 'init',
            'title' => '测试笔记 ' . ($i + 1) . ' - ' . $ud['nickname'],
            'content' => '这是由 ' . $ud['nickname'] . ' 创建的第 ' . ($i + 1) . ' 条测试数据，用于检索与统计验证。',
            'modifiedTime' => $cd,
        ]);
        $tags = array_values(array_unique([pick($tagPool), pick($tagPool), pick($tagPool)]));
        $tm->addTags($userId, ['noteId' => $nid, 'tags' => $tags]);
        $noteIds[] = $nid;
    }
    $created[] = ['userId' => $userId, 'categoryId' => $testCatId, 'noteIds' => $noteIds];
}

echo json_encode(['ok' => true, 'created' => $created], JSON_UNESCAPED_UNICODE);

