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
    $categoryId = isset($_GET['category']) ? (string)$_GET['category'] : null;
    Exceptions::requireNotBlank($categoryId, '缺少分类ID', HttpResponseCode::NOT_ACCEPTABLE);
    $cm = $ctx->applicationContext->getCategoryManager();
    return $cm->findById($userId, $categoryId);
}, 'GET');
