<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $noteId = $_GET['note'] ?? null;
    $version = $_GET['version'] ?? null;
    Exceptions::requireNotBlank($noteId, '需要参数note', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireExist($version, '需要参数version', HttpResponseCode::BAD_REQUEST);
    $ver = (int)$version;
    $userId = UserHolder::currentUserId();
    $hm = $ctx->applicationContext->getHistoryManager();
    $r = $hm->getHistoryDetail($userId, (string)$noteId, $ver);
    if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
    if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
    if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
    return $r;
}, 'GET');

