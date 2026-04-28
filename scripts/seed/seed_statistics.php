<?php

require_once __DIR__ . '/../../app/ApplicationContext.php';
require_once __DIR__ . '/../../app/ApplicationConfig.php';
require_once __DIR__ . '/../../app/SimpleApplicationConfig.php';
require_once __DIR__ . '/../../app/manager/StatisticManager.php';

use app\ApplicationContext;
use app\SimpleApplicationConfig;

$ctx = new ApplicationContext(new SimpleApplicationConfig());
$pdo = $ctx->getPdo();

$stmt = $pdo->query("SELECT DISTINCT note_id FROM tb_role WHERE role = 0");
$noteIds = array_map(fn($r) => $r['note_id'], $stmt->fetchAll(PDO::FETCH_ASSOC));

$days = isset($_GET['days']) ? max(1, intval($_GET['days'])) : 7;

foreach ($noteIds as $nid) {
    for ($d = 0; $d < $days; $d++) {
        $dateStr = date('Y-m-d', strtotime("-$d days"));
        $cnt = random_int(0, 5);
        if ($cnt > 0) {
            $ins = $pdo->prepare("
                INSERT INTO tb_statistic (note_id, date, visit_count) VALUES (:nid,:date,:cnt)
                ON CONFLICT(note_id, date) DO UPDATE SET visit_count = visit_count + excluded.visit_count
            ");
            $ins->execute(['nid' => $nid, 'date' => $dateStr, 'cnt' => $cnt]);
        }
    }
}

echo json_encode(['ok' => true, 'noteCount' => count($noteIds), 'days' => $days], JSON_UNESCAPED_UNICODE);

