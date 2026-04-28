<?php

use app\http\HttpContext;
use app\http\UserHolder;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $categoryId = isset($_GET['category']) ? (string)$_GET['category'] : null;
    if ($categoryId === '') $categoryId = null;
    $cm = $ctx->applicationContext->getCategoryManager();
    return $cm->countChildrenRecursively($userId, $categoryId);
}, 'GET');
