<?php

namespace app;

use app\util\LoggerFactory;
use PDO;

interface ApplicationConfig {
    public function pdo(): PDO;

    public function loggerFactory(): LoggerFactory;
}
