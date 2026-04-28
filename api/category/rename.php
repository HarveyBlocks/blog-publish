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
    $cm = $ctx->applicationContext->getCategoryManager();
    $category = $body['category'] ?? null;
    Exceptions::requireNotBlank($category, '分类名不能为空', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireTrue(!str_contains((string)$category, '/'), '分类名非法', HttpResponseCode::BAD_REQUEST);
    $cm->renameCategory($userId, [
        'categoryId' => $categoryId,
        'category' => $category,
    ]);
    return ['ok' => true];
}, 'POST');
