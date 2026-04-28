<?php

require_once __DIR__ . '/../utils/Assert.php';
require_once __DIR__ . '/../utils/TestContext.php';
$root = dirname(__DIR__, 3);
require_once $root . '/app/ApplicationContext.php';
require_once $root . '/app/ApplicationConfig.php';
require_once $root . '/app/util/LoggerFactory.php';
require_once $root . '/app/util/LogLevel.php';
require_once __DIR__ . '/../utils/Mocks/MockLogger.php';
require_once $root . '/app/http/HttpResponseCode.php';

use app\http\HttpResponseCode;
use app\http\ServerException;
use tests\php\utils\Assert;

try {

    // Adjust error reporting
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    // Running UserManager Tests

    $ctx = createTestContext();
    $pdo = $ctx->getPdo();
    $userManager = $ctx->getUserManager();
    $log = new \tests\php\utils\Mocks\MockLogger();

    // Test 1: Register
    // [Test 1] Register
    $log->info("开始测试注册流程");
    $registerDto = [
        'phone' => '13800138000',
        'nickname' => 'TestUser',
        'password' => 'password123',
        'privatePassword' => 'private123'
    ];
    $userRegistered = $userManager->register($registerDto);
    Assert::assertSame('TestUser', $userRegistered['nickname'], "Register should return nickname");

    // Verify DB
    $log->info("验证注册写入数据库");
    $stmt = $pdo->query("SELECT * FROM tb_user WHERE phone = '13800138000'");
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    Assert::assertTrue($user !== false, "User should be in DB");
    Assert::assertSame('TestUser', $user['nickname'], "Nickname match");
    Assert::assertSame('private123', $user['private_password'], "Private password match");

    // Test 2: Login Success
    // [Test 2] Login Success
    $log->info("测试登录成功");
    $loginDto = [
        'phone' => '13800138000',
        'password' => 'password123'
    ];
    $loginUser = $userManager->login($loginDto);
    Assert::assertSame('TestUser', $loginUser['nickname'], "Login should return nickname");

    // Test 3: Login Fail (Wrong Password)
    // [Test 3] Login Fail (Wrong Password)
    $log->info("测试登录失败: 密码错误");
    $loginDtoFail = [
        'phone' => '13800138000',
        'password' => 'wrongpass'
    ];
    try {
        $userManager->login($loginDtoFail);
        throw new Exception("Should have thrown exception");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "Wrong password should return 403");
        // PASS: ServerException 403 thrown for wrong password
    }

    // Test 4: Login Fail (User Not Found)
    // [Test 4] Login Fail (User Not Found)
    $log->info("测试登录失败: 用户不存在");
    $loginDtoNotFound = [
        'phone' => '19999999999',
        'password' => 'any'
    ];
    try {
        $userManager->login($loginDtoNotFound);
        throw new Exception("Should have thrown exception");
    } catch (ServerException $e) {
        Assert::assertSame(HttpResponseCode::FORBIDDEN->value, $e->http_response_code, "User not found should return 403");
        // PASS: ServerException 403 thrown for user not found
    }

    // Test 5: Find
    // [Test 5] Find
    $log->info("测试查询用户信息");
    $foundUser = $userManager->find($user['id']);
    if (is_array($foundUser)) {
        Assert::assertSame('TestUser', $foundUser['nickname'], "Find should return correct user nickname");
    } else {
        Assert::assertTrue(false, "Find should return an array");
    }

    // Test 6: Verify Private Password
    // [Test 6] Verify Private Password
    $log->info("测试隐私密码校验");
    $isValid = $userManager->verifyPrivatePassword($user['id'], 'private123');
    Assert::assertTrue($isValid, "Private password should be valid");

    $isInvalid = $userManager->verifyPrivatePassword($user['id'], 'wrong');
    Assert::assertTrue(!$isInvalid, "Private password should be invalid");

    // Test 7: Update
    // [Test 7] Update
    $log->info("测试更新用户信息");
    $updateDto = [
        'id' => $user['id'],
        'nickname' => 'UpdatedUser'
    ];
    $updatedUser = $userManager->update($updateDto);
    Assert::assertSame('UpdatedUser', $updatedUser['nickname'], "Nickname should be updated");

    // Verify in DB
    $log->info("验证数据库中的更新结果");
    $stmt = $pdo->query("SELECT nickname FROM tb_user WHERE id = '" . $user['id'] . "'");
    $dbNick = $stmt->fetchColumn();
    Assert::assertSame('UpdatedUser', $dbNick, "DB should be updated");

    // All tests completed successfully.

} catch (Exception $e) {
    throw $e;
}
