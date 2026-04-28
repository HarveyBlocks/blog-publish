<?php

use app\http\HttpContext;
use app\http\UserHolder;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $cm = $ctx->applicationContext->getCalendarManager();
    $res = $cm->reminderAfterNow($userId);
    return array_map(function ($r) {
        if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
        if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
        if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
        return $r;
    }, $res);
}, 'GET');
