<?php

namespace app\http;
require_once __DIR__ . "/../util/Exceptions.php";

use app\util\Exceptions;

class UserHolder {

    public static function currentUserId(): string {
        return UserHolder::currentUser()['id'];
    }

    public static function currentUser(): array {
        Exceptions::requireTrue(self::hasUserId(), "未登录, 请登录", HttpResponseCode::UNAUTHORIZED);
        return [
            'id' => $_SESSION["user_id"],
            'nickname' => $_SESSION["nickname"],
            'phone' => $_SESSION["phone"]
        ];
    }

    /**
     * @return bool
     */
    public static function hasUserId(): bool {
        return isset($_SESSION["user_id"]);
    }

    public static function setUserSession($userId, $nickname, $phone): void {
        $_SESSION['user_id'] = $userId;
        $_SESSION['nickname'] = $nickname;
        $_SESSION['phone'] = $phone;
    }

    public static function unsetUserSession(): void {
        session_destroy();
    }


}
