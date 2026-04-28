<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';
require_once __DIR__ . '/../../app/pojo/enums/Role.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $dto = $ctx->requestBody() ?? [];

    Exceptions::requireNotBlank($dto['noteId'] ?? null, "需要提供笔记ID", HttpResponseCode::BAD_REQUEST);
    Exceptions::requireExist($dto['role'] ?? null, "需要提供权限", HttpResponseCode::BAD_REQUEST);

    $shareManager = $ctx->applicationContext->getShareManager();
    $token = $shareManager->share($userId, $dto);

    return ['token' => $token];
}, 'POST');
