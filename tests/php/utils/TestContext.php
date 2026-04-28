<?php

require_once __DIR__ . '/Assert.php';
require_once __DIR__ . '/Mocks/MockLogger.php';
require_once __DIR__ . '/../../../app/ApplicationContext.php';
require_once __DIR__ . '/../../../app/ApplicationConfig.php';
require_once __DIR__ . '/../../../app/util/LoggerFactory.php';

use app\ApplicationConfig;
use app\ApplicationContext;
use app\util\LoggerFactory;

function createTestContext(): ApplicationContext {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $config = new class($pdo) implements ApplicationConfig {
        private PDO $pdo;
        private LoggerFactory $lf;

        public function __construct(PDO $pdo) {
            $this->pdo = $pdo;
            $this->lf = new class extends LoggerFactory {
                public function __construct() {}

                public function getLogger(?string $title = null): \app\util\Logger {
                    return new \tests\php\utils\Mocks\MockLogger();
                }
            };
        }

        public function pdo(): PDO {
            return $this->pdo;
        }

        public function loggerFactory(): LoggerFactory {
            return $this->lf;
        }
    };
    return new ApplicationContext($config);
}
