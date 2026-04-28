<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\util\Exceptions;
use app\util\Logger;
use app\util\UUID;
use Exception;
use PDO;

require_once __DIR__ . "/../ApplicationContext.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/UUID.php";

class UserManager {
    private ?PDO $pdo = null;
    private ?Logger $logger = null;
    private ?CategoryManager $categoryManager = null;
    private ?ApplicationContext $context = null;

    public function __construct() {}

    public function init(ApplicationContext $context): void {
        $this->context = $context;
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger(static::class);
        $this->categoryManager = $context->getCategoryManager();
        $this->initTable();
    }

    /**
     * 初始化数据库表
     */
    private function initTable(): void {
        $sql = "CREATE TABLE IF NOT EXISTS tb_user (
            id TEXT PRIMARY KEY,
            phone TEXT NOT NULL UNIQUE,
            nickname TEXT NOT NULL,
            password TEXT NOT NULL,
            private_password TEXT
        )";
        $this->pdo->exec($sql);
    }

    /**
     * 注册用户
     * @param array $registerDto 包含 phone, nickname, password, privatePassword
     * @return array{id:string,nickname:string,phone:string}
     * @throws Exception 生成UUID产生的异常
     */
    public function register(array $registerDto): array {
        $phone = $registerDto['phone'] ?? null;
        $nickname = $registerDto['nickname'] ?? null;
        $password = $registerDto['password'] ?? null;
        $privatePassword = $registerDto['privatePassword'] ?? null;

        Exceptions::requireNotBlank($phone, "需要提供手机号", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($nickname, "需要提供昵称", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($password, "需要提供密码", HttpResponseCode::BAD_REQUEST);

        $this->logger->info("开始注册用户，手机号: " . $phone);

        $userId = UUID::generate();

        $stmt = $this->pdo->prepare(
            "INSERT INTO tb_user (id, phone, nickname, password, private_password) 
             VALUES (:id, :phone, :nickname, :password, :private_password)"
        );
        try {
            $stmt->execute([
                'id' => $userId,
                'phone' => $phone,
                'nickname' => $nickname,
                'password' => $password,
                'private_password' => $privatePassword
            ]);
        } catch (Exception $e) {
            throw new ServerException(HttpResponseCode::BAD_REQUEST, "手机号已存在");
        }
        $this->categoryManager->generatorDefault($userId);
        $this->logger->info("用户注册成功，ID: " . $userId . ", 昵称: " . $nickname);
        return [
            'id' => $userId,
            'nickname' => $nickname,
            'phone' => $phone
        ];
    }

    /**
     * 用户登录
     * @param array $loginDto 包含 phone, password
     * @return array{id:string,nickname:string,phone:string}
     */
    public function login(array $loginDto): array {
        $phone = $loginDto['phone'] ?? null;
        $password = $loginDto['password'] ?? null;

        Exceptions::requireNotBlank($phone, "需要提供手机号", HttpResponseCode::BAD_REQUEST);
        Exceptions::requireNotBlank($password, "需要提供密码", HttpResponseCode::BAD_REQUEST);

        $this->logger->info("用户尝试登录，手机号: " . $phone);

        $stmt = $this->pdo->prepare("SELECT id, password, nickname, phone FROM tb_user WHERE phone = :phone");
        $stmt->execute(['phone' => $phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "账号不存在");
        }

        if ($user['password'] !== $password) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "账号或密码错误");
        }

        $this->logger->info("用户登录成功，ID: " . $user['id'] . ", 昵称: " . $user['nickname']);
        return [
            'id' => (string)$user['id'],
            'nickname' => (string)$user['nickname'],
            'phone' => (string)$user['phone'],
        ];
    }

    /**
     * 批量查询用户信息
     * @param array<string> $userIds 用户ID列表
     * @return array<string, array{id:string,nickname:string,phone:string}> 映射：userId => userDto
     */
    public function findByIds(array $userIds): array {
        if (empty($userIds)) return [];
        $placeholders = implode(",", array_fill(0, count($userIds), "?"));
        $stmt = $this->pdo->prepare("SELECT id, phone, nickname FROM tb_user WHERE id IN ($placeholders)");
        $stmt->execute($userIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) {
            $map[$row["id"]] = [
                'id' => $row['id'],
                'nickname' => $row['nickname'],
                'phone' => $row['phone']
            ];
        }
        return $map;
    }

    /**
     * 更改用户信息
     * @param array $userUpdateDto 包含 id, nickname, phone, password, privatePassword
     * @return array{id:string,nickname:string,phone:string} UserDto 包含 id, nickname, phone
     */
    public function update(array $userUpdateDto): array {
        $userId = $userUpdateDto['id'] ?? null;
        Exceptions::requireNotBlank($userId, "需要提供用户ID", HttpResponseCode::BAD_REQUEST);

        $this->logger->info("开始更新用户信息，用户ID: " . $userId);

        $stmt = $this->pdo->prepare("SELECT id FROM tb_user WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        if ($stmt->fetch(PDO::FETCH_ASSOC) === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "查询不存在的用户信息");
        }

        $updateFields = [];
        $params = ['id' => $userId];

        if (isset($userUpdateDto['nickname'])) {
            $updateFields[] = "nickname = :nickname";
            $params['nickname'] = $userUpdateDto['nickname'];
        }

        if (isset($userUpdateDto['phone'])) {
            $checkStmt = $this->pdo->prepare("SELECT id FROM tb_user WHERE phone = :phone AND id != :id");
            $checkStmt->execute(['phone' => $userUpdateDto['phone'], 'id' => $userId]);
            if ($checkStmt->fetch(PDO::FETCH_ASSOC)) {
                throw new ServerException(HttpResponseCode::BAD_REQUEST, "手机号已被其他用户使用");
            }
            $updateFields[] = "phone = :phone";
            $params['phone'] = $userUpdateDto['phone'];
        }

        if (isset($userUpdateDto['password'])) {
            $updateFields[] = "password = :password";
            $params['password'] = $userUpdateDto['password'];
        }

        if (isset($userUpdateDto['privatePassword'])) {
            $updateFields[] = "private_password = :private_password";
            $params['private_password'] = $userUpdateDto['privatePassword'];
        }

        if (!empty($updateFields)) {
            $sql = "UPDATE tb_user SET " . implode(", ", $updateFields) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $this->logger->info("用户信息更新成功，ID: " . $userId . ", 更新字段数: " . count($updateFields));
        }

        return $this->find($userId);
    }

    /**
     * 依据ID查询用户信息
     * @param string $userId 用户ID
     * @return array{id:string,nickname:string,phone:string} UserDto 包含 id, nickname, phone
     */
    public function find(string $userId): array {
        $stmt = $this->pdo->prepare("SELECT id, phone, nickname FROM tb_user WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "查询不存在的用户信息");
        }

        return [
            'id' => $user['id'],
            'nickname' => $user['nickname'],
            'phone' => $user['phone']
        ];
    }

    /**
     * 验证隐私密码
     * @param string $userId 用户ID
     * @param string $privatePassword 隐私密码
     * @return bool 验证结果
     */
    public function verifyPrivatePassword(string $userId, string $privatePassword): bool {
        $stmt = $this->pdo->prepare("SELECT private_password FROM tb_user WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "账号不存在");
        }

        $result = $user['private_password'] === $privatePassword;
        if (!$result) {
            $this->logger->warn("隐私密码验证失败，用户ID: " . $userId);
        }
        return $result;
    }

    /**
     * @param string $phone
     * @return string
     */
    public function findIdByPhone(string $phone): string {
        Exceptions::requireNotBlank($phone, "需要提供手机号", HttpResponseCode::BAD_REQUEST);
        $stmt = $this->pdo->prepare("SELECT id FROM tb_user WHERE phone = :phone");
        $stmt->execute(['phone' => $phone]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new ServerException(HttpResponseCode::NOT_FOUND, "账号不存在");
        }
        return (string)$row['id'];
    }
}
