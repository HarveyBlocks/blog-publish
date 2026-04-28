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
 * 复杂搜索接口
 * - 请求体：SearchDto
 *   {
 *     search?: string|null,
 *     createDateRange?: {start?: string|null, end?: string|null}|null,  // 旧字段名，yyyy-MM-dd
 *     createTimeRange?: {start?: string|null, end?: string|null}|null,  // 新字段名，yyyy-MM-dd
 *     privatePassword?: string|null,
 *     modifiedDateRange?: {start?: string|null, end?: string|null}|null, // 旧字段名，yyyy-MM-dd
 *     modefiedDateRange?: {start?: string|null, end?: string|null}|null, // 常见拼写错误，亦支持
 *     modifiedTimeRange?: {start?: string|null, end?: string|null}|null, // 新字段名，yyyy-MM-dd
 *     isReminderNote?: boolean|null,
 *     reminderTimeRange?: {start?: number|null, end?: number|null}|null, // Unix 秒
 *     sortList?: Array<{field: 'createTime'|'modifiedTime', sort: 1|-1}>|null
 *   }
 * - 响应：NoteOverviewDto[]（已填充 title/tags/contentPieces 等）
 */
HttpContext::wrap(function (HttpContext $ctx) {
    $userId = UserHolder::currentUserId();
    $dto = $ctx->requestBody() ?? [];
    Exceptions::requireTrue(is_array($dto), '请求体必须为对象', HttpResponseCode::BAD_REQUEST);
    // 兼容旧字段别名：createDateRange/modifiedDateRange
    // - 外部请求允许传入 createDateRange/modifiedDateRange
    // - 内部Manager统一使用 createTimeRange/modifiedTimeRange
    if (!array_key_exists('createTimeRange', $dto) && array_key_exists('createDateRange', $dto)) {
        $dto['createTimeRange'] = $dto['createDateRange'];
    }
    if (!array_key_exists('modifiedTimeRange', $dto)) {
        if (array_key_exists('modifiedDateRange', $dto)) {
            $dto['modifiedTimeRange'] = $dto['modifiedDateRange'];
        } elseif (array_key_exists('modefiedDateRange', $dto)) { // 兼容常见拼写错误
            $dto['modifiedTimeRange'] = $dto['modefiedDateRange'];
        }
    }
    $sm = $ctx->applicationContext->getSearchManager();
    $res = $sm->complexSearch($userId, $dto);
    return array_map(function ($r) {
        if (array_key_exists('createTime', $r) && $r['createTime'] !== null) $r['createTime'] = (string)$r['createTime'];
        if (array_key_exists('modifiedTime', $r) && $r['modifiedTime'] !== null) $r['modifiedTime'] = (string)$r['modifiedTime'];
        if (array_key_exists('reminderTime', $r) && $r['reminderTime'] !== null) $r['reminderTime'] = (string)$r['reminderTime'];
        return $r;
    }, $res);
}, 'POST');
