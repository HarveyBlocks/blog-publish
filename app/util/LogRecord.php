<?php

namespace app\util;

class LogRecord {
    public string $date;
    public LogLevel $level;
    public string $msg;
    private string $title;


    public function __construct(string $date, LogLevel $level, string $title, string $msg) {
        $this->date = $date;
        $this->level = $level;
        $this->title = $title;
        $this->msg = $msg;
    }

    public function toString(): string {
        return sprintf("$this->date %5s [%20s] $this->msg", $this->level->name, $this->title);
    }
}
