<?php

namespace app\http;

use app\ApplicationContext;
use app\SimpleApplicationConfig;
use app\util\Logger;
use Throwable;

require_once __DIR__ . "/ServerException.php";
require_once __DIR__ . "/UserHolder.php";
require_once __DIR__ . "/../ApplicationContext.php";
require_once __DIR__ . "/../ApplicationConfig.php";
require_once __DIR__ . "/../SimpleApplicationConfig.php";
require_once __DIR__ . "/../util/Logger.php";


class HttpContext {
    public static HttpContext $INSTANCE;
    public ApplicationContext $applicationContext;

    public function __construct() {
        $this->applicationContext = new ApplicationContext(new SimpleApplicationConfig());
    }

    public static function wrap(callable $callback, $method = 'GET'): void {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin) {
            $parts = parse_url($origin);
            if ($parts !== false &&
                ($parts['scheme'] ?? '') === 'http' &&
                ($parts['host'] ?? '') === 'localhost'
            ) {
                // 原样回显（包含端口）
                header("Access-Control-Allow-Origin: $origin");
                header('Access-Control-Allow-Credentials: true');
            }
        } else {
            header("Access-Control-Allow-Origin: http:localhost:80");
        }
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            header('Access-Control-Max-Age: 86400');
            http_response_code(204);
            exit;
        }
        ob_start();
        try {
            header('Content-Type: application/json');
            self::execute($callback, $method);
        } catch (Throwable $t) {
            ob_clean();
            self::echoError($t);
        } finally {
            ob_end_flush();
        }
    }

    public static function execute(callable $callback, string $method): void {
        $httpContext = HttpContext::instance();
        $logger = $httpContext->getLogger('main');
        $httpContext->recordRequest($logger);
        try {
            $httpContext->requireMethod($method);
            session_start();
            $httpContext->requireLogin($_SERVER['REQUEST_URI']);
            $result = $callback($httpContext);
            echo json_encode($result);
        } catch (ServerException $e) {
            http_response_code($e->http_response_code);
        } catch (Throwable $e) {
            http_response_code(HttpResponseCode::INTERNAL_SERVER_ERROR->value);
        }
        if (isset($e)) {
            $logger->error(HttpContext::formatException($e));
            self::echoError($e);
        }
    }

    public static function instance(): HttpContext {
        if (!isset(HttpContext::$INSTANCE)) {
            HttpContext::$INSTANCE = new HttpContext();
        }
        return HttpContext::$INSTANCE;
    }

    public function getLogger(?string $title = null): Logger {
        return $this->applicationContext->getLogger($title);
    }

    private function recordRequest(Logger $logger): void {
        $requestInfo = [
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'uri' => $_SERVER['REQUEST_URI'] ?? '',
            'query' => $_SERVER['QUERY_STRING'] ?? '',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? '',
        ];
        $logMessage = sprintf(
            "Request: %s %s?%s, IP: %s, User-Agent: %s, Host: %s",
            $requestInfo['method'],
            $requestInfo['uri'],
            $requestInfo['query'],
            $requestInfo['ip'],
            $requestInfo['user_agent'],
            $requestInfo['host']
        );
        $logger->trace($logMessage);
    }

    /**
     * @throws ServerException
     */
    private function requireMethod($method): void {
        $requestMethod = $_SERVER['REQUEST_METHOD'];
        if ($requestMethod !== $method) {
            header('Allow: ' . $method);
            throw new ServerException(HttpResponseCode::METHOD_NOT_ALLOWED, '请求方式错误, 此接口仅支持' . $method . '请求, 不允许用' . $requestMethod . '的方式发起请求');
        }
    }

    /**
     * @param string $requestUri
     * @throws ServerException
     */
    private function requireLogin(string $requestUri): void {
        if (preg_match('#^/api/user/is_login(\.php)?#', $requestUri)) {
            return;
        }
        $login = UserHolder::hasUserId();
        if (preg_match('#^/api/user/(login|register)(\.php)?#', $requestUri)) {
            // 登录页
            if (!$login) {
                return;
            }
            throw new ServerException(HttpResponseCode::FORBIDDEN, "不得重复登录");
        }
        if ($login) {
            return;
        }
        throw new ServerException(HttpResponseCode::UNAUTHORIZED, "请先登录");
    }

    private static function formatException(Throwable $e): string {
        $output = get_class($e) . ': ' . $e->getMessage() . "\n";
        foreach ($e->getTrace() as $i => $frame) {
            $file = $frame['file'] ?? '[internal function]';
            $line = $frame['line'] ?? '';
            $func = $frame['function'] ?? '';
            $class = $frame['class'] ?? '';
            $type = $frame['type'] ?? '';
            $output .= sprintf(
                "    #%d %s(%s): %s%s%s()\n",
                $i, $file, $line, $class, $type, $func
            );
        }
        return $output;
    }

    /**
     * @param Throwable $e
     * @return void
     */
    public static function echoError(Throwable $e): void {
        echo json_encode([
            'msg' => $e->getMessage(),
            'stack' => $e->getTraceAsString()
        ]);
    }

    public function requestBody() {
        return json_decode(file_get_contents('php://input'), true);
    }
}
