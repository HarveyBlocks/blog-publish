<?php

namespace app\util;

use Exception;

/**
 * UUID 工具类，提供所有 DAO 层共有的 UUID 生成功能
 */
class UUID {
    /**
     * 生成 UUID v4
     * @return string UUID 字符串
     * @throws Exception random 抛出
     */
    public static function generate(): string {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // 设置版本为 0100
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // 设置变体为 10
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}

