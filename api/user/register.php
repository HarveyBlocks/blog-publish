<?php

use app\http\HttpContext;
use app\http\UserHolder;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $body = $ctx->requestBody();
    $um = $ctx->applicationContext->getUserManager();

    $userDto = $um->register($body);
    UserHolder::setUserSession($userDto['id'], $userDto['nickname'], $userDto['phone']);
    return ['nickname' => $userDto['nickname']];
}, 'POST');
