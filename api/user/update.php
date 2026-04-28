<?php

use app\http\HttpContext;

require_once __DIR__ . '/../../app/http/HttpContext.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $body = $ctx->requestBody();
    $um = $ctx->applicationContext->getUserManager();
    return $um->update($body);
}, 'POST');

