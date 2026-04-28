<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\pojo\enums\NoteType;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';
require_once __DIR__ . '/../../app/pojo/enums/NoteType.php';

HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $dto = $ctx->requestBody() ?? [];
    Exceptions::requireNotBlank($dto['title'] ?? null, '需要提供标题', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireNotBlank($dto['categoryId'] ?? null, '需要提供分类ID', HttpResponseCode::BAD_REQUEST);
    Exceptions::requireExist($dto['type'] ?? null, '需要提供笔记类型', HttpResponseCode::BAD_REQUEST);
    $dto['content'] = $dto['content'] ?? '...';
    if (array_key_exists('tags', $dto)) {
        Exceptions::requireTrue(is_array(value: $dto['tags']), 'tags必须为数组', HttpResponseCode::BAD_REQUEST);
    }
    $logger = $ctx->getLogger();
    $typeRaw = $dto['type'];
    $typeEnum = is_int($typeRaw) ? NoteType::tryFrom($typeRaw) :
        (is_string($typeRaw) ? (strtolower($typeRaw) === 'markdown' ? NoteType::MARKDOWN : (strtolower($typeRaw) === 'rich_text' ? NoteType::RICH_TEXT : null)) : null);
    $logger->debug($typeEnum->name);
    Exceptions::requireExist($typeEnum, '非法的笔记类型', HttpResponseCode::BAD_REQUEST);
    $dm = $ctx->applicationContext->getDispatchManager();
    $noteId = $dm->createNote($userId, $dto);
    return ['id' => $noteId];
}, 'POST');
