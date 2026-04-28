<?php

namespace app;

use app\util\LoggerFactory;
use app\util\LogLevel;
use PDO;
use PDOException;

require_once __DIR__ . "/ApplicationConfig.php";

class SimpleApplicationConfig implements ApplicationConfig {
    public function pdo(): PDO {
        $databaseFile = 'D:\IT_study\wamp64\www\data\database.sqlite';
        try {
            $pdo = new PDO('sqlite:' . $databaseFile);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            die('数据库连接失败: ' . $e->getMessage());
        }
        return $pdo;
    }


    public function loggerFactory(): LoggerFactory {
        return new LoggerFactory('D:\IT_study\wamp64\www\log\demo.log', level: LogLevel::DEBUG);
    }
}