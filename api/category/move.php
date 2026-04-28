<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/ServerException.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $body = $ctx->requestBody();
    $categoryId = $body['categoryId'] ?? null;
    Exceptions::requireNotBlank($categoryId, '需要提供分类ID', HttpResponseCode::BAD_REQUEST);
    $targetParentId = $body['targetParentId'] ?? null;
    if ($targetParentId === '') $targetParentId = null;
    $cm = $ctx->applicationContext->getCategoryManager();
    $cm->moveCategory($userId, [
        'categoryId' => $categoryId,
        'targetParentId' => $targetParentId,
    ]);
    return ['ok' => true];
}, 'POST');
