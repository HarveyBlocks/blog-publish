<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\pojo\vo\Range;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';
require_once __DIR__ . '/../../app/pojo/vo/Range.php';

/**
 * 时间范围内的提醒查询
 * - 请求参数（QueryString）：
 *   - after?: number | null   起始时间（Unix 秒）
 *   - before?: number | null  结束时间（Unix 秒）
 *   至少提供一个参数
 * - 响应：NoteOverviewDto[]
 *   - id/title/tags/categoryId/categoryPath/createTime/modifiedTime/reminderTime/contentPieces
 */
HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $after = $_GET['after'] ?? null;
    $before = $_GET['before'] ?? null;
    Exceptions::requireTrue($after !== null || $before !== null, '至少提供after或before', HttpResponseCode::BAD_REQUEST);
    $range = new Range($after !== '' ? $after : null, $before !== '' ? $before : null);
    $cm = $ctx->applicationContext->getCalendarManager();
    $res = $cm->onReminderTimeRange($userId, $range);
    return array_map(function ($r) {
        if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
        if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
        if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
        return $r;
    }, $res);
}, 'GET');
