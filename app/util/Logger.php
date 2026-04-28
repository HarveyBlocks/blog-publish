<?php

namespace app\util;

class Logger {
    private string $logFilePath;
    private string $title;
    private LogLevel $level;

    public function __construct(string $logFilePath, LogLevel $level, string $title) {
        $this->logFilePath = $logFilePath;
        $this->title = $title;
        $this->level = $level;
    }

    public function error($msg): void {
        $this->log(LogLevel::ERROR, $msg);
    }

    public function log(LogLevel $level, $msg): void {
        if (!$this->level->test($level)) {
            return;
        }
        $date = date('Y-m-d H:i:s');
        $logRecord = new LogRecord($date, $level, $this->title, "" . $msg);
        $logString = $logRecord->toString();
        // write to $logFilePath
        file_put_contents($this->logFilePath, $logString . "\n", FILE_APPEND | LOCK_EX);
    }

    public function warn($msg): void {
        $this->log(LogLevel::WARN, $msg);
    }

    public function info($msg): void {
        $this->log(LogLevel::INFO, $msg);
    }

    public function debug($msg): void {
        $this->log(LogLevel::DEBUG, $msg);
    }

    public function trace($msg): void {
        $this->log(LogLevel::TRACE, $msg);
    }
}
