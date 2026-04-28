<?php

namespace app\pojo\enums;

enum SortField: string {
    case CREATE_DATE = 'createTime';
    case MODIFIED_DATE = 'modifiedTime';
    case CATEGORY = 'category';
    case TITLE = 'title';
}