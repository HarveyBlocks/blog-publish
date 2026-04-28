<?php

namespace app\util;

use app\pojo\vo\Range;

class ManagerUtil {
    /**
     * @return string
     */
    public static function placeholders(int $n): string {
        return implode(",", array_fill(0, $n, "?"));
    }

    /**
     * @return string
     */
    public static function repeatTuples(int $n, int $m): string {
        $tuple = "(" . implode(",", array_fill(0, $m, "?")) . ")";
        return implode(",", array_fill(0, $n, $tuple));
    }

    /**
     * @param Range|array{lower:?string,upper:?string}|null $range
     * @return array{0:string,1:string}
     */
    public static function normalizeDateRange(null|Range|array $range): array {
        if ($range === null) {
            return ["1970-01-01", "9999-12-31"];
        }
        if ($range instanceof Range) {
            return $range->toDateTuple();
        }
        $l = $range["lower"] ?? null;
        $u = $range["upper"] ?? null;
        return [$l ?? "1970-01-01", $u ?? "9999-12-31"];
    }

    /**
     * @param Range|array{lower:?string,upper:?string}|null $range
     * @return array{0:int,1:int}
     */
    public static function normalizeDayRangeSeconds(null|Range|array $range): array {
        if ($range === null) {
            return [0, 2147483647];
        }
        if ($range instanceof Range) {
            [$l, $u] = $range->toDateTuple();
        } else {
            $l = $range["lower"] ?? null;
            $u = $range["upper"] ?? null;
        }
        $lower = $l !== null ? (int)strtotime($l . " 00:00:00") : 0;
        $upper = $u !== null ? (int)strtotime($u . " 23:59:59") : 2147483647;
        return [$lower, $upper];
    }

    /**
     * @param array<int,array{note_id:string,title:?string,content:?string,modified_time:mixed,version:int}> $rows
     * @return array<string,array{title:?string,content:?string,modifiedTime:int}>
     */
    public static function latestMergeRowsByNote(array $rows): array {
        $map = [];
        $current = null;
        $currentId = null;
        foreach ($rows as $r) {
            $nid = (string)$r["note_id"];
            if (!isset($map[$nid])) {
                $map[$nid] = [
                    "title" => null,
                    "content" => null,
                    "modifiedTime" => (int)$r["modified_time"],
                ];
            }
            $current = &$map[$nid];
            if ($current["title"] === null && $r["title"] !== null) {
                $current["title"] = (string)$r["title"];
            }
            if ($current["content"] === null && $r["content"] !== null) {
                $current["content"] = (string)$r["content"];
            }
            unset($current);
        }
        return $map;
    }

    /**
     * @param array<string> $tags
     * @return array<string>
     */
    public static function trimNonEmptyStrings(array $tags): array {
        return array_values(array_filter(array_map(fn($t) => trim((string)$t), $tags), fn($t) => $t !== ''));
    }

    /**
     * @param array<string> $vals
     * @return array<string>
     */
    public static function trimStrings(array $vals): array {
        return array_values(array_map(fn($t) => trim((string)$t), $vals));
    }

    /**
     * @param string $content
     * @param string $wordLower
     * @param int $len
     * @return array<int,string>
     */
    public static function extractPieces(string $content, string $wordLower, int $len = 40): array {
        $src = mb_strtolower($content);
        $pieces = [];
        $maxPieces = 3;
        $offset = 0;
        while ($maxPieces-- > 0) {
            $pos = mb_strpos($src, $wordLower, $offset);
            if ($pos === false) break;
            $start = max(0, $pos - $len);
            $end = min(mb_strlen($content), $pos + mb_strlen($wordLower) + $len);
            $pieces[] = mb_substr($content, $start, $end - $start);
            $offset = $pos + mb_strlen($wordLower);
        }
        return $pieces;
    }
}
