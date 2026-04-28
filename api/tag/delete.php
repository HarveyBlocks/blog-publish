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
    Exceptions::requireNotBlank($dto['noteId'] ?? null, '需要提供笔记ID', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireTrue(is_array($dto['tags'] ?? null), '需要提供标签列表', HttpResponseCode::BAD_REQUEST);
    $tm = $ctx->applicationContext->getTagManager();
    $tm->deleteTags($userId, [
        'noteId' => (string)$dto['noteId'],
        'tags' => $dto['tags'],
    ]);
    return ['ok' => true];
}, 'POST');
