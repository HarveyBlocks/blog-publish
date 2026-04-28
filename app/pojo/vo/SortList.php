<?php

namespace app\pojo\vo;

require_once __DIR__ . "/../enums/SortField.php";

use app\pojo\enums\SortField;

class SortList {
    /**
     * @var array<int, array{field:string, sort:int}> $items
     */
    private array $items;

    public function __construct(array $items) {
        $this->items = $items;
    }

    /**
     * @param ?array<int, array{field:string, sort:int}> $arr
     */
    public static function fromArray(?array $arr): self {
        return new self($arr ?? []);
    }

    public function buildComparator(): callable {
        $validItems = [];
        foreach ($this->items as $item) {
            $f = $item['field'] ?? '';
            $s = (int)($item['sort'] ?? 0);

            $enum = SortField::tryFrom($f);
            if ($enum) {
                $validItems[] = ['field' => $enum, 'sort' => $s];
            }
        }

        return function ($a, $b) use ($validItems) {
            foreach ($validItems as $k) {
                $enum = $k['field'];
                $s = $k['sort'];

                // Map enum to array key in result
                $key = match ($enum) {
                    SortField::CREATE_DATE => 'createTime',
                    SortField::MODIFIED_DATE => 'modifiedTime',
                    SortField::CATEGORY => 'categoryPath',
                    SortField::TITLE => 'title',
                };

                $av = $a[$key] ?? null;
                $bv = $b[$key] ?? null;

                $cmp = $this->compareValues($av, $bv);
                if ($cmp !== 0) {
                    return $s >= 0 ? $cmp : -$cmp;
                }
            }
            return 0;
        };
    }

    private function compareValues($a, $b): int {
        if ($a === $b) return 0;
        if ($a === null) return -1;
        if ($b === null) return 1;
        if (is_int($a) && is_int($b)) return $a <=> $b;
        $sa = is_array($a) ? implode(",", $a) : (string)$a;
        $sb = is_array($b) ? implode(",", $b) : (string)$b;
        return strcmp($sa, $sb);
    }
}
