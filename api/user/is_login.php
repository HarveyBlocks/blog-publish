<?php

use app\http\HttpContext;
use app\http\UserHolder;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $logged = UserHolder::hasUserId();
    if ($logged) {
        $userDto = UserHolder::currentUser();
        return ['nickname' => $userDto['nickname']];
    } else {
        return ['nickname' => null];
    }
}, 'GET');
