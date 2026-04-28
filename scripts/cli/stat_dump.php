<?php

require_once __DIR__ . '/../../app/ApplicationContext.php';
require_once __DIR__ . '/../../app/SimpleApplicationConfig.php';
require_once __DIR__ . '/../../app/manager/StatisticManager.php';

use app\ApplicationContext;
use app\SimpleApplicationConfig;

$ctx = new ApplicationContext(new SimpleApplicationConfig());
$pdo = $ctx->getPdo();
$sm = $ctx->getStatisticManager();

// 选择一个存在分类的用户
$userId = null;
$stmt = $pdo->query("SELECT user_id FROM tb_category WHERE deleted = 0 LIMIT 1");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    $userId = $row['user_id'];
}

if ($userId === null) {
    echo json_encode(['error' => 'no_user'], JSON_UNESCAPED_UNICODE);
    exit(0);
}

$top = $sm->top($userId);
$latest = $sm->latestDay($userId, 7);

echo json_encode(['userId' => $userId, 'top' => $top, 'latest' => $latest], JSON_UNESCAPED_UNICODE);

