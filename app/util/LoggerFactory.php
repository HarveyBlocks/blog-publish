<?php

namespace app\util;

class LoggerFactory {
    private string $logFilePath;
    private LogLevel $level;
    private array $cache = [];

    public function __construct($logFilePath, LogLevel $level = LogLevel::INFO) {
        $this->level = $level;
        $this->logFilePath = $logFilePath;
        $dir = dirname($logFilePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
    }

    public function getLogger(?string $title = null): Logger {
        if (!$title) {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
            $title = $trace[1]['class'] ?? 'main';
            $parts = explode('\\', $title);
            $title = end($parts);
        }

        if (!isset($this->cache[$title])) {
            $this->cache[$title] = new Logger($this->logFilePath, $this->level, $title);
        }
        return $this->cache[$title];
    }
}
