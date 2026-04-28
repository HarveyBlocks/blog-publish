<?php

namespace app\manager;

use app\ApplicationContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\util\Exceptions;
use app\util\Logger;
use PDO;

require_once __DIR__ . "/../http/ServerException.php";
require_once __DIR__ . "/../http/HttpResponseCode.php";
require_once __DIR__ . "/../util/Exceptions.php";
require_once __DIR__ . "/../pojo/enums/Role.php";
require_once __DIR__ . "/NoteVersionManager.php";
require_once __DIR__ . "/DispatchManager.php";
require_once __DIR__ . "/RoleManager.php";

class HistoryManager {
    private PDO $pdo;
    private Logger $logger;
    private NoteVersionManager $noteVersionManager;
    private DispatchManager $dispatchManager;
    private RoleManager $roleManager;

    public function init(ApplicationContext $context): void {
        $this->pdo = $context->getPdo();
        $this->logger = $context->getLogger("HistoryManager");
        $this->noteVersionManager = $context->getNoteVersionManager();
        $this->dispatchManager = $context->getDispatchManager();
        $this->roleManager = $context->getRoleManager();
    }

    /**
     * 查询笔记的所有历史版本概要
     *
     * @param string $userId
     * @param string $noteId
     * @return array<int,array{version:int,title:?string,modifiedTime:int,modifiedUser:string}>
     */
    public function searchHistory(string $userId, string $noteId): array {
        $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
        Exceptions::requireExist($entity, "权限不足", HttpResponseCode::FORBIDDEN);

        return $this->noteVersionManager->findHistoryByNoteId($noteId);
    }

    /**
     * 查询特定版本的笔记详情
     *
     * @param string $userId
     * @param string $noteId
     * @param int $version
     * @return array
     */
    public function getHistoryDetail(string $userId, string $noteId, int $version): array {
        return $this->dispatchManager->findDetailById($userId, $noteId, $version);
    }

    /**
     * 回退到指定版本（删除该版本之后的所有版本）
     *
     * @param string $userId
     * @param string $noteId
     * @param int $version
     * @return void
     */
    public function backToHistory(string $userId, string $noteId, int $version): void {
        // 只有作者可以回退版本
        $authorId = $this->roleManager->findAuthor($noteId);
        if ($authorId !== $userId) {
            throw new ServerException(HttpResponseCode::FORBIDDEN, "只有作者可以回退版本");
        }

        $this->noteVersionManager->removeVersionsOver($noteId, $version);
    }
}
