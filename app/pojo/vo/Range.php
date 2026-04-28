<?php

namespace app\pojo\vo;

/**
 * @psalm-type RangeArray=array{lower:?string,upper:?string}
 */
class Range {
    public $lower;
    public $upper;

    public function __construct(?string $lower, ?string $upper) {
        $this->lower = $lower;
        $this->upper = $upper;
    }

    public static function fromArray(?array $range): ?self {
        if ($range === null) {
            return null;
        }
        return new self(
            $range["lower"] ?? $range["start"] ?? null,
            $range["upper"] ?? $range["end"] ?? null
        );
    }


    /**
     * @return array{0:string,1:string}
     */
    public function toDateTuple(): array {
        $l = $this->lower ?? "1970-01-01";
        $u = $this->upper ?? "9999-12-31";
        return [$l, $u];
    }

    /**
     * @return array{0:int,1:int}
     */
    public function dateRangeToSecondBounds(): array {
        $lower = $this->lower !== null ? (int)strtotime($this->lower . " 00:00:00") : 0;
        $upper = $this->upper !== null ? (int)strtotime($this->upper . " 23:59:59") : 2147483647;
        return [$lower, $upper];
    }

    /**
     * @return array{0:?int,1:?int}
     */
    public function toIntTuple(): array {
        $l = $this->lower !== null ? (int)$this->lower : null;
        $u = $this->upper !== null ? (int)$this->upper : null;
        return [$l, $u];
    }
}
