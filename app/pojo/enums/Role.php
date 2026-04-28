<?php

namespace app\pojo\enums;

enum Role: int {
    case AUTHOR = 0;
    case READ = 1;
    case WRITE = 2;
}