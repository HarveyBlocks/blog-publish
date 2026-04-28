<?php

use app\http\HttpContext;

require_once __DIR__ . '/../../app/http/HttpContext.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $um = $ctx->applicationContext->getUserManager();
    $id = $_GET['id'] ?? null;
    if ($id === null || $id === '') {
        return ['msg' => '缺少参数id'];
    }
    return $um->find($id);
}, 'GET');

