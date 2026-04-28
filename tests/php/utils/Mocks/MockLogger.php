<?php

namespace tests\php\utils\Mocks;

use app\util\Logger;
use app\util\LogLevel;

$root = dirname(__DIR__, 4);
require_once $root . '/app/util/Logger.php';
require_once $root . '/app/util/LogLevel.php';

class MockLogger extends Logger {
    public function __construct() {
        // Pass dummy values to parent constructor
        parent::__construct('php://memory', LogLevel::INFO, 'Test');
    }

    public function info($msg): void {
        echo "[INFO] $msg\n";
    }

    public function warn($msg): void {
        echo "[WARN] $msg\n";
    }

    public function error($msg): void {
        echo "[ERROR] $msg\n";
    }
}
