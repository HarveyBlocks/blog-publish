<?php

use app\http\HttpContext;
use app\http\UserHolder;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $tm = $ctx->applicationContext->getTagManager();
    return $tm->queryByNote($userId);
}, 'GET');
