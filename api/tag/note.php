<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $noteId = $_GET['note'] ?? null;
    Exceptions::requireNotBlank($noteId, '需要提供笔记ID', HttpResponseCode::BAD_REQUEST);
    $userId = UserHolder::currentUserId();
    $tm = $ctx->applicationContext->getTagManager();
    return $tm->queryByNoteId($userId, (string)$noteId);
}, 'GET');
