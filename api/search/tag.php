<?php

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\UserHolder;
use app\util\Exceptions;

require_once __DIR__ . '/../../app/http/HttpContext.php';
require_once __DIR__ . '/../../app/http/UserHolder.php';
require_once __DIR__ . '/../../app/http/HttpResponseCode.php';
require_once __DIR__ . '/../../app/util/Exceptions.php';

/**
 * 标签搜索接口
 * - 请求体：{ tags: string[], privatePassword?: string|null }
 *   - tags: 标签数组，非空字符串
 *   - privatePassword: 私密分类访问口令；不提供或为 null 时不访问私密分类
 * - 响应：NoteOverviewDto[]
 *   - id: 笔记ID
 *   - categoryId: 分类ID
 *   - categoryPath: 分类路径（如 /工作/项目A）
 *   - createTime: 创建时间（Unix 时间戳秒）
 *   - reminderTime: 提醒时间（Unix 时间戳秒或 null）
 */
HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $body = $ctx->requestBody() ?? [];
    $tags = $body['tags'] ?? null;
    Exceptions::requireTrue(is_array($tags), 'tags必须为数组', HttpResponseCode::BAD_REQUEST);
    foreach ($tags as $t) {
        Exceptions::requireTrue(is_string($t) && trim($t) !== '', '标签必须为非空字符串', HttpResponseCode::BAD_REQUEST);
    }
    $sm = $ctx->applicationContext->getSearchManager();
    $res = $sm->searchNoteSatisfyAllTags($userId, [
        'tags' => $tags,
        'privatePassword' => $body['privatePassword'] ?? null,
    ]);
    return array_map(function ($r) {
        if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
        if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
        if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
        return $r;
    }, $res);
}, 'POST');
