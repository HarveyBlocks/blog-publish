<?php

namespace app\util;

enum LogLevel: int {
    case FATAL = 6;
    case ERROR = 5;
    case WARN = 4;
    case INFO = 3;
    case DEBUG = 2;
    case TRACE = 1;

    public function test(LogLevel $level): bool {
        return $this->value <= $level->value;
    }
}
