<?php

namespace app\manager;

use app\ApplicationContext;
use app\pojo\vo\Range;
use app\util\Logger;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../pojo/vo/Range.php";
require_once __DIR__ . "/SearchManager.php";

class CalendarManager {
    private PDO $pdo;
    private Logger $logger;
    private SearchManager $searchManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("CalendarManager");
        $this->searchManager = $context->getSearchManager();
    }

    /**
     * 查询当前及之后的所有通知
     *
     * @param string $userId
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     */
    public function reminderAfterNow(string $userId): array {
        $after = time();
        $base = $this->searchManager->basicFilter($userId, null, null, true, new Range((string)$after, null));
        return $this->searchManager->fillVersion($base, null, null, $userId);
    }

    /**
     * 查询24小时内的所有通知
     *
     * @param string $userId
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     */
    public function reminderIn24H(string $userId): array {
        $after = time();
        $before = $after + 24 * 60 * 60;
        $base = $this->searchManager->basicFilter($userId, null, null, true, new Range((string)$after, (string)$before));
        return $this->searchManager->fillVersion($base, null, null, $userId);
    }

    /**
     * 查询提醒时间范围内的所有通知
     *
     * @param string $userId
     * @param Range $range
     * @return array<int,array{id:string,title:?string,categoryId:string,categoryPath:string,tags:array<string>,createTime:int,modifiedTime:?int,reminderTime:?int,contentPieces:array<string>}>
     */
    public function onReminderTimeRange(string $userId, Range $range): array {
        $base = $this->searchManager->basicFilter($userId, null, null, true, $range);
        return $this->searchManager->fillVersion($base, null, null, $userId);
    }
}
