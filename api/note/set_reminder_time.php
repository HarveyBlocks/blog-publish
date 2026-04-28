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
    $nm = $ctx->applicationContext->getNoteManager();
    $nm->setReminderTime($userId, $dto);
    return ['ok' => true];
}, 'POST');

