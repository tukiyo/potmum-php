<?php
declare(strict_types=1);

namespace Potmum\Core;

/**
 * Simple line-by-line LCS diff generator (HTML output matching Potmum revision diffs).
 */
class Diff
{
    public static function html(string $oldText, string $newText): string
    {
        if ($oldText === $newText) {
            return '';
        }

        $oldLines = $oldText === '' ? [] : explode("\n", str_replace(["\r\n", "\r"], "\n", $oldText));
        $newLines = $newText === '' ? [] : explode("\n", str_replace(["\r\n", "\r"], "\n", $newText));

        $ops = self::compute($oldLines, $newLines);
        if (empty($ops)) {
            return '';
        }

        $html = "<div class=\"diff\"><ul>\n";
        foreach ($ops as [$type, $line]) {
            $escaped = View::e($line);
            if ($type === 'del') {
                $html .= "<li class=\"del\"><del>- {$escaped}</del></li>\n";
            } elseif ($type === 'ins') {
                $html .= "<li class=\"ins\"><ins>+ {$escaped}</ins></li>\n";
            } else {
                $html .= "<li class=\"unchanged\"><span>  {$escaped}</span></li>\n";
            }
        }
        $html .= '</ul></div>';
        return $html;
    }

    /**
     * @return array<int, array{0:string, 1:string}>
     */
    private static function compute(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);

        // Trim common prefix and suffix to keep DP table small and fast
        $start = 0;
        while ($start < $n && $start < $m && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = $n - 1;
        $endB = $m - 1;
        while ($endA >= $start && $endB >= $start && $a[$endA] === $b[$endB]) {
            $endA--;
            $endB--;
        }

        $prefix = [];
        for ($i = 0; $i < $start; $i++) {
            $prefix[] = ['eq', $a[$i]];
        }

        $midA = array_slice($a, $start, max(0, $endA - $start + 1));
        $midB = array_slice($b, $start, max(0, $endB - $start + 1));
        $la = count($midA);
        $lb = count($midB);

        $middle = [];
        // Guard against huge O(N*M) DP on massive files
        if ($la * $lb > 400000) {
            foreach ($midA as $line) {
                $middle[] = ['del', $line];
            }
            foreach ($midB as $line) {
                $middle[] = ['ins', $line];
            }
        } else {
            $dp = array_fill(0, $la + 1, array_fill(0, $lb + 1, 0));
            for ($i = $la - 1; $i >= 0; $i--) {
                for ($j = $lb - 1; $j >= 0; $j--) {
                    if ($midA[$i] === $midB[$j]) {
                        $dp[$i][$j] = $dp[$i + 1][$j + 1] + 1;
                    } else {
                        $dp[$i][$j] = max($dp[$i + 1][$j], $dp[$i][$j + 1]);
                    }
                }
            }

            $i = 0;
            $j = 0;
            while ($i < $la && $j < $lb) {
                if ($midA[$i] === $midB[$j]) {
                    $middle[] = ['eq', $midA[$i]];
                    $i++;
                    $j++;
                } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                    $middle[] = ['del', $midA[$i]];
                    $i++;
                } else {
                    $middle[] = ['ins', $midB[$j]];
                    $j++;
                }
            }
            while ($i < $la) {
                $middle[] = ['del', $midA[$i++]];
            }
            while ($j < $lb) {
                $middle[] = ['ins', $midB[$j++]];
            }
        }

        $suffix = [];
        for ($i = $endA + 1; $i < $n; $i++) {
            $suffix[] = ['eq', $a[$i]];
        }

        return array_merge($prefix, $middle, $suffix);
    }
}
