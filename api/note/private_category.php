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
    $userId = UserHolder::currentUserId();
    $dto = $ctx->requestBody() ?? [];
    Exceptions::requireNotBlank($dto['categoryId'] ?? null, '需要提供分类ID', HttpResponseCode::BAD_REQUEST);
    $dm = $ctx->applicationContext->getDispatchManager();
    $res = $dm->searchPrivateNotes($userId, $dto);
    return array_map(function ($r) {
        if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
        if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
        if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
        return $r;
    }, $res);
}, 'POST');
