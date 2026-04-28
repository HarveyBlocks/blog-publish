<?php

namespace app\pojo\enums;

enum NoteType: int {
    case MARKDOWN = 0;
    case RICH_TEXT = 1;
}
