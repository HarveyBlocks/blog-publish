<?php


namespace app;

use app\manager\CalendarManager;
use app\manager\CategoryManager;
use app\manager\DispatchManager;
use app\manager\HistoryManager;
use app\manager\NoteManager;
use app\manager\NoteVersionManager;
use app\manager\RoleManager;
use app\manager\SearchManager;
use app\manager\ShareHistoryManager;
use app\manager\ShareManager;
use app\manager\StatisticManager;
use app\manager\TagManager;
use app\manager\UserManager;
use app\util\Logger;
use app\util\LoggerFactory;
use PDO;

require_once __DIR__ . "/util/Logger.php";
require_once __DIR__ . "/util/LoggerFactory.php";
require_once __DIR__ . "/util/LogLevel.php";
require_once __DIR__ . "/util/LogRecord.php";
require_once __DIR__ . "/manager/CategoryManager.php";
require_once __DIR__ . "/manager/UserManager.php";
require_once __DIR__ . "/manager/RoleManager.php";
require_once __DIR__ . "/manager/NoteManager.php";
require_once __DIR__ . "/manager/NoteVersionManager.php";
require_once __DIR__ . "/manager/TagManager.php";
require_once __DIR__ . "/manager/DispatchManager.php";
require_once __DIR__ . "/manager/SearchManager.php";
require_once __DIR__ . "/manager/StatisticManager.php";
require_once __DIR__ . "/manager/ShareManager.php";
require_once __DIR__ . "/manager/ShareHistoryManager.php";
require_once __DIR__ . "/manager/CalendarManager.php";
require_once __DIR__ . "/manager/HistoryManager.php";

class ApplicationContext {
    private PDO $pdo;
    private LoggerFactory $loggerFactory;
    private array $managers = [];

    public function __construct(ApplicationConfig $config) {
        $this->pdo = $config->pdo();
        $this->loggerFactory = $config->loggerFactory();
        $this->initializeManagers();
    }

    private function initializeManagers(): void {
        $this->managers['CategoryManager'] = new CategoryManager();
        $this->managers['UserManager'] = new UserManager();
        $this->managers['RoleManager'] = new RoleManager();
        $this->managers['NoteManager'] = new NoteManager();
        $this->managers['NoteVersionManager'] = new NoteVersionManager();
        $this->managers['TagManager'] = new TagManager();
        $this->managers['DispatchManager'] = new DispatchManager();
        $this->managers['SearchManager'] = new SearchManager();
        $this->managers['StatisticManager'] = new StatisticManager();
        $this->managers['ShareManager'] = new ShareManager();
        $this->managers['ShareHistoryManager'] = new ShareHistoryManager();
        $this->managers['CalendarManager'] = new CalendarManager();
        $this->managers['HistoryManager'] = new HistoryManager();

        foreach ($this->managers as $manager) {
            $manager->init($this);
        }
    }

    public function getPdo(): PDO {
        return $this->pdo;
    }

    public function getLogger(?string $title = null): Logger {
        return $this->loggerFactory->getLogger($title);
    }

    public function getManager(string $name): ?object {
        return $this->managers[$name] ?? null;
    }

    public function getCategoryManager(): ?CategoryManager {
        return $this->managers['CategoryManager'] ?? null;
    }

    public function getUserManager(): ?UserManager {
        return $this->managers['UserManager'] ?? null;
    }

    public function getRoleManager(): ?RoleManager {
        return $this->managers['RoleManager'] ?? null;
    }

    public function getNoteManager(): ?NoteManager {
        return $this->managers['NoteManager'] ?? null;
    }

    public function getNoteVersionManager(): ?NoteVersionManager {
        return $this->managers['NoteVersionManager'] ?? null;
    }

    public function getTagManager(): ?TagManager {
        return $this->managers['TagManager'] ?? null;
    }

    public function getDispatchManager(): ?DispatchManager {
        return $this->managers['DispatchManager'] ?? null;
    }

    public function getSearchManager(): ?SearchManager {
        return $this->managers['SearchManager'] ?? null;
    }

    public function getStatisticManager(): ?StatisticManager {
        return $this->managers['StatisticManager'] ?? null;
    }

    public function getShareManager(): ?ShareManager {
        return $this->managers['ShareManager'] ?? null;
    }

    public function getShareHistoryManager(): ?ShareHistoryManager {
        return $this->managers['ShareHistoryManager'] ?? null;
    }

    public function getCalendarManager(): ?CalendarManager {
        return $this->managers['CalendarManager'] ?? null;
    }

    public function getHistoryManager(): ?HistoryManager {
        return $this->managers['HistoryManager'] ?? null;
    }
}
