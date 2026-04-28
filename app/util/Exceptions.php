<?php

namespace app\util;

use app\http\HttpResponseCode;
use app\http\ServerException;

class Exceptions {
    public static function requireExist($obj, $msg, $code = HttpResponseCode::NOT_FOUND): void {
        if ($obj === null) {
            throw new ServerException($code, $msg);
        }
    }

    public static function requireTrue($flag, $msg, $code = HttpResponseCode::BAD_REQUEST): void {
        if (!$flag) {
            throw new ServerException($code, $msg);
        }
    }

    public static function checkTrue($flag, $msg, $code = HttpResponseCode::INTERNAL_SERVER_ERROR): void {
        if (!$flag) {
            throw new ServerException($code, $msg);
        }
    }

    public static function requireNotBlank(?string $val, string $msg, $code = HttpResponseCode::BAD_REQUEST): void {
        if ($val === null || trim($val) === '') {
            throw new ServerException($code, $msg);
        }
    }


    public static function TODO($msg): void {
        throw new ServerException(501, $msg);
    }
}
