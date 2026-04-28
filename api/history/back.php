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
    Exceptions::requireNotBlank($noteId, '需要note-id', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireTrue($version >= 0, '无效的版本: 版本必须为正', HttpResponseCode::BAD_REQUEST);
    $userId = UserHolder::currentUserId();
    $hm = $ctx->applicationContext->getHistoryManager();
    $hm->backToHistory($userId, (string)$noteId, $version);
    return ['ok' => true];
}, 'GET');

