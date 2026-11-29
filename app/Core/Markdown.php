<?php
declare(strict_types=1);

namespace Potmum\Core;

/**
 * Self-contained Qiita-compliant GFM (GitHub Flavored Markdown) renderer:
 * - Heading anchors & Table of Contents (TOC) generation
 * - Fenced code blocks (``` and ~~~) with lang:filename header, copy button,
 *   local syntax highlighting, diff / diff_<lang>, mermaid, and math blocks
 * - Multi-backtick inline code spans & CSS <color> preview chips
 * - Qiita Note callouts (:::note [info|warn|alert] ... :::) with nested Markdown
 * - Collapsible <details> / <summary> blocks with nested Markdown
 * - Safe HTML subset (<dl>/<dt>/<dd>, <table>/<caption>, <img width>, <br>, <kbd>, <sub>, <sup>, <!-- comments -->)
 * - Footnotes ([^id] / [^id]: text) with auto-numbering and backlinks
 * - Reference-style links ([text][id] / [id] + [id]: url "title")
 * - Inline math ($`...`$), backslash escapes, and local Unicode emoji shortcodes
 * - Tables with alignment, task lists, nested lists, blockquotes, horizontal rules
 * - Strict XSS protection (zero external requests)
 */
class Markdown
{
    private const EMOJI_MAP = [
        '+1' => '👍', '-1' => '👎', 'thumbsup' => '👍', 'thumbsdown' => '👎',
        'smile' => '😄', 'grinning' => '😀', 'smiley' => '😃', 'grin' => '😁',
        'laughing' => '😆', 'sweat_smile' => '😅', 'joy' => '😂', 'rofl' => '🤣',
        'blush' => '😊', 'innocent' => '😇', 'wink' => '😉', 'relieved' => '😌',
        'heart_eyes' => '😍', 'kissing_heart' => '😘', 'kissing' => '😗',
        'kissing_smiling_eyes' => '😙', 'kissing_closed_eyes' => '😚',
        'yum' => '😋', 'stuck_out_tongue' => '😛', 'stuck_out_tongue_winking_eye' => '😜',
        'thinking' => '🤔', 'neutral_face' => '😐', 'expressionless' => '😑',
        'unamused' => '😒', 'sweat' => '😓', 'pensive' => '😔', 'confused' => '😕',
        'disappointed' => '😞', 'worried' => '😟', 'angry' => '😠', 'rage' => '😡',
        'cry' => '😢', 'sob' => '😭', 'scream' => '😱', 'flushed' => '😳',
        'sleeping' => '😴', 'sunglasses' => '😎', 'nerd_face' => '🤓',
        'partying_face' => '🥳', 'exploding_head' => '🤯', 'pleading_face' => '🥺',
        'clap' => '👏', 'raised_hands' => '🙌', 'pray' => '🙏', 'muscle' => '💪',
        'ok_hand' => '👌', 'v' => '✌️', 'wave' => '👋', 'point_right' => '👉',
        'point_left' => '👈', 'point_up' => '👆', 'point_down' => '👇',
        'eyes' => '👀', 'brain' => '🧠', 'bow' => '🙇',
        'heart' => '❤️', 'broken_heart' => '💔', 'sparkling_heart' => '💖',
        'star' => '⭐', 'star2' => '🌟', 'sparkles' => '✨', 'zap' => '⚡',
        'fire' => '🔥', 'boom' => '💥', '100' => '💯', 'tada' => '🎉',
        'confetti_ball' => '🎊', 'trophy' => '🏆', 'medal' => '🏅', 'crown' => '👑',
        'bulb' => '💡', 'memo' => '📝', 'book' => '📖', 'books' => '📚',
        'bookmark' => '🔖', 'link' => '🔗', 'paperclip' => '📎', 'pushpin' => '📌',
        'pencil' => '📝', 'pencil2' => '✏️', 'mag' => '🔍', 'lock' => '🔒',
        'unlock' => '🔓', 'key' => '🔑', 'shield' => '🛡️', 'wrench' => '🔧',
        'hammer' => '🔨', 'gear' => '⚙️', 'package' => '📦', 'rocket' => '🚀',
        'computer' => '💻', 'desktop_computer' => '🖥️', 'keyboard' => '⌨️',
        'bug' => '🐛', 'ant' => '🐜', 'whale' => '🐳', 'octocat' => '🐙',
        'penguin' => '🐧', 'snake' => '🐍', 'gem' => '💎', 'coffee' => '☕',
        'beer' => '🍺', 'pizza' => '🍕', 'sushi' => '🍣', 'apple' => '🍎',
        'warning' => '⚠️', 'no_entry' => '⛔', 'no_entry_sign' => '🚫',
        'x' => '❌', 'o' => '⭕', 'heavy_check_mark' => '✔️', 'white_check_mark' => '✅',
        'ballot_box_with_check' => '☑️', 'question' => '❓', 'exclamation' => '❗',
        'information_source' => 'ℹ️', 'sos' => '🆘', 'new' => '🆕', 'ok' => '🆗',
        'arrow_right' => '➡️', 'arrow_left' => '⬅️', 'arrow_up' => '⬆️', 'arrow_down' => '⬇️',
        'recycle' => '♻️', 'hourglass' => '⌛', 'stopwatch' => '⏱️', 'calendar' => '📅',
        'chart_with_upwards_trend' => '📈', 'bar_chart' => '📊', 'clipboard' => '📋',
        'file_folder' => '📁', 'open_file_folder' => '📂', 'page_facing_up' => '📄',
        'email' => '📧', 'bell' => '🔔', 'mega' => '📣', 'speech_balloon' => '💬',
        'construction' => '🚧', 'rotating_light' => '🚨', 'checkered_flag' => '🏁',
        'jp' => '🇯🇵', 'us' => '🇺🇸', 'earth_asia' => '🌏',
    ];

    /** @var array<int, array{level:int, id:string, text:string}> */
    private array $headings = [];
    /** @var array<string, int> */
    private array $headingIds = [];
    /** @var array<string, array{url:string, title:string}> */
    private array $refLinks = [];
    /** @var array<string, string> */
    private array $footnoteDefs = [];
    /** @var array<string, int> */
    private array $footnoteOrder = [];
    private bool $useRedirector;

    public function __construct(?bool $useRedirector = null)
    {
        $this->useRedirector = $useRedirector ?? Config::useRedirector();
    }

    /**
     * @return array{html:string, toc:string, headings:array}
     */
    public static function render(string $text): array
    {
        $parser = new self();
        $html = $parser->parse($text);
        $toc = $parser->buildToc();
        return [
            'html' => $html,
            'toc' => $toc,
            'headings' => $parser->headings,
        ];
    }

    public static function toHtml(string $text): string
    {
        return self::render($text)['html'];
    }

    public static function toToc(string $text): string
    {
        return self::render($text)['toc'];
    }

    public function parse(string $text): string
    {
        $this->headings = [];
        $this->headingIds = [];
        $this->refLinks = [];
        $this->footnoteDefs = [];
        $this->footnoteOrder = [];

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $text);

        // Pre-pass: extract reference links and footnote definitions outside fenced code blocks
        $lines = $this->extractDefinitions($lines);

        $html = $this->parseBlocks($lines);

        // Append footnotes section if any footnote was referenced
        if (!empty($this->footnoteOrder)) {
            $html .= "\n" . $this->renderFootnotesSection();
        }

        return $html;
    }

    /**
     * Pre-pass collecting [id]: url "title" and [^id]: footnote definitions while ignoring fenced blocks.
     *
     * @param string[] $lines
     * @return string[]
     */
    private function extractDefinitions(array $lines): array
    {
        $kept = [];
        $count = count($lines);
        $i = 0;
        $inFence = false;
        $fenceChar = '';
        $fenceLen = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (!$inFence && preg_match('/^(`{3,}|~{3,})\s*(.*)$/', $line, $m)) {
                $inFence = true;
                $fenceChar = $m[1][0];
                $fenceLen = strlen($m[1]);
                $kept[] = $line;
                $i++;
                continue;
            }
            if ($inFence) {
                if (preg_match('/^' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $line)) {
                    $inFence = false;
                }
                $kept[] = $line;
                $i++;
                continue;
            }

            // Footnote definition: [^id]: text
            if (preg_match('/^\[\^([^\]]+)\]:\s*(.*)$/', $line, $m)) {
                $fnId = trim($m[1]);
                $fnLines = [$m[2]];
                $i++;
                while ($i < $count && preg_match('/^(?: {2,4}|\t)(.+)$/', $lines[$i], $cm)) {
                    $fnLines[] = $cm[1];
                    $i++;
                }
                if ($fnId !== '') {
                    $this->footnoteDefs[$fnId] = trim(implode("\n", $fnLines));
                }
                continue;
            }

            // Reference link definition: [id]: url "title"
            if (preg_match('/^\s{0,3}\[([^\^\]]+)\]:\s*<?([^\s>]+)>?(?:\s+(?:"([^"]*)"|\'([^\']*)\'|\(([^)]*)\)))?\s*$/', $line, $m)) {
                $refKey = mb_strtolower(trim($m[1]), 'UTF-8');
                $url = $this->sanitizeUrl(trim($m[2]));
                $title = $m[3] ?? ($m[4] ?? ($m[5] ?? ''));
                if ($refKey !== '' && $url !== '') {
                    $this->refLinks[$refKey] = ['url' => $url, 'title' => $title];
                    $i++;
                    continue;
                }
            }

            $kept[] = $line;
            $i++;
        }

        return $kept;
    }

    private function parseBlocks(array $lines): string
    {
        $out = [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            // Blank line
            if (trim($line) === '') {
                $i++;
                continue;
            }

            // HTML comment block <!-- ... -->
            if (preg_match('/^\s*<!--/', $line)) {
                if (str_contains($line, '-->')) {
                    $remainder = trim((string)preg_replace('/<!--.*?-->/s', '', $line));
                    $i++;
                    if ($remainder !== '') {
                        $out[] = '<p>' . $this->parseInline($remainder) . '</p>';
                    }
                    continue;
                }
                $i++;
                while ($i < $count && !str_contains($lines[$i], '-->')) {
                    $i++;
                }
                if ($i < $count) {
                    $i++;
                }
                continue;
            }

            // Fenced code block (``` or ~~~)
            if (preg_match('/^(`{3,}|~{3,})\s*(.*)$/', $line, $m)) {
                $fence = $m[1];
                $fenceChar = $fence[0];
                $fenceLen = strlen($fence);
                $info = trim($m[2]);
                $codeLines = [];
                $i++;
                while ($i < $count) {
                    if (preg_match('/^' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $lines[$i])) {
                        $i++;
                        break;
                    }
                    $codeLines[] = $lines[$i];
                    $i++;
                }
                $out[] = $this->renderCodeBlock(implode("\n", $codeLines), $info);
                continue;
            }

            // Qiita Note callout: :::note [info|warn|alert] ... :::
            if (preg_match('/^:::note(?:\s+(info|warn|alert))?\s*$/i', trim($line), $m)) {
                $type = strtolower($m[1] ?? 'info');
                if ($type === '') {
                    $type = 'info';
                }
                $noteLines = [];
                $depth = 1;
                $i++;
                $inFence = false;
                $fChar = '';
                $fLen = 0;
                while ($i < $count) {
                    $cur = $lines[$i];
                    if (!$inFence && preg_match('/^(`{3,}|~{3,})/', $cur, $fm)) {
                        $inFence = true;
                        $fChar = $fm[1][0];
                        $fLen = strlen($fm[1]);
                    } elseif ($inFence && preg_match('/^' . preg_quote($fChar, '/') . '{' . $fLen . ',}\s*$/', $cur)) {
                        $inFence = false;
                    } elseif (!$inFence) {
                        if (preg_match('/^:::note(?:\s+(info|warn|alert))?\s*$/i', trim($cur))) {
                            $depth++;
                        } elseif (trim($cur) === ':::') {
                            $depth--;
                            if ($depth === 0) {
                                $i++;
                                break;
                            }
                        }
                    }
                    $noteLines[] = $cur;
                    $i++;
                }
                $out[] = $this->renderNoteBlock($type, $noteLines);
                continue;
            }

            // Collapsible <details> / <summary> block
            if (preg_match('/^\s*<details(\s+open)?\s*>\s*(.*)$/i', $line, $m)) {
                $isOpen = !empty($m[1]);
                $detailsLines = [];
                if (trim($m[2]) !== '') {
                    $detailsLines[] = $m[2];
                }
                $i++;
                $closed = false;
                if (!empty($detailsLines) && preg_match('/<\/details>\s*$/i', $detailsLines[0])) {
                    $detailsLines[0] = (string)preg_replace('/<\/details>\s*$/i', '', $detailsLines[0]);
                    $closed = true;
                }
                $inFence = false;
                $fChar = '';
                $fLen = 0;
                while (!$closed && $i < $count) {
                    $cur = $lines[$i];
                    if (!$inFence && preg_match('/^(`{3,}|~{3,})/', $cur, $fm)) {
                        $inFence = true;
                        $fChar = $fm[1][0];
                        $fLen = strlen($fm[1]);
                    } elseif ($inFence && preg_match('/^' . preg_quote($fChar, '/') . '{' . $fLen . ',}\s*$/', $cur)) {
                        $inFence = false;
                    } elseif (!$inFence && preg_match('/^(.*?)<\/details>\s*$/i', $cur, $cm)) {
                        if (trim($cm[1]) !== '') {
                            $detailsLines[] = $cm[1];
                        }
                        $i++;
                        $closed = true;
                        break;
                    }
                    $detailsLines[] = $cur;
                    $i++;
                }
                $out[] = $this->renderDetailsBlock($isOpen, $detailsLines);
                continue;
            }

            // Safe HTML <dl> definition list block
            if (preg_match('/^\s*<dl\b[^>]*>/i', $line)) {
                $dlLines = [$line];
                $closed = stripos($line, '</dl>') !== false;
                $i++;
                while (!$closed && $i < $count) {
                    $dlLines[] = $lines[$i];
                    if (stripos($lines[$i], '</dl>') !== false) {
                        $closed = true;
                    }
                    $i++;
                }
                $out[] = $this->renderSafeDefinitionList(implode("\n", $dlLines));
                continue;
            }

            // Safe HTML <table> block
            if (preg_match('/^\s*<table\b[^>]*>/i', $line)) {
                $tblLines = [$line];
                $closed = stripos($line, '</table>') !== false;
                $i++;
                while (!$closed && $i < $count) {
                    $tblLines[] = $lines[$i];
                    if (stripos($lines[$i], '</table>') !== false) {
                        $closed = true;
                    }
                    $i++;
                }
                $out[] = $this->renderSafeHtmlTable(implode("\n", $tblLines));
                continue;
            }

            // ATX Heading (# to ######)
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $level = strlen($m[1]);
                $rawHeading = trim($m[2]);
                $out[] = $this->renderHeading($level, $rawHeading);
                $i++;
                continue;
            }

            // Horizontal rule
            if (preg_match('/^\s*(?:(?:\*\s*){3,}|(?:-\s*){3,}|(?:_\s*){3,})$/', $line)) {
                $out[] = '<hr>';
                $i++;
                continue;
            }

            // Blockquote
            if (preg_match('/^\s*>\s?(.*)$/', $line)) {
                $quoteLines = [];
                while ($i < $count && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $qm)) {
                    $quoteLines[] = $qm[1];
                    $i++;
                }
                $inner = $this->parseBlocks($quoteLines);
                $out[] = "<blockquote>\n{$inner}\n</blockquote>";
                continue;
            }

            // GFM Table (header | delimiter)
            if (
                $i + 1 < $count &&
                str_contains($line, '|') &&
                preg_match('/^\s*\|?\s*:?-{3,}:?\s*(?:\|\s*:?-{3,}:?\s*)+\|?\s*$/', $lines[$i + 1])
            ) {
                $tableLines = [$line, $lines[$i + 1]];
                $i += 2;
                while ($i < $count && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                    $tableLines[] = $lines[$i];
                    $i++;
                }
                $out[] = $this->renderTable($tableLines);
                continue;
            }

            // Unordered or ordered list
            if (preg_match('/^(\s*)([*+-]|\d+\.)\s+(.*)$/', $line)) {
                [$listHtml, $nextIdx] = $this->parseList($lines, $i);
                $out[] = $listHtml;
                $i = $nextIdx;
                continue;
            }

            // Paragraph
            $paraLines = [];
            while ($i < $count) {
                $cur = $lines[$i];
                if (
                    trim($cur) === '' ||
                    preg_match('/^(`{3,}|~{3,})/', $cur) ||
                    preg_match('/^:::note(?:\s+(info|warn|alert))?\s*$/i', trim($cur)) ||
                    preg_match('/^\s*<details(\s+open)?\s*>/i', $cur) ||
                    preg_match('/^\s*<(?:dl|table)\b[^>]*>/i', $cur) ||
                    preg_match('/^\s*<!--/', $cur) ||
                    preg_match('/^#{1,6}\s+/', $cur) ||
                    preg_match('/^\s*>/', $cur) ||
                    preg_match('/^\s*(?:(?:\*\s*){3,}|(?:-\s*){3,}|(?:_\s*){3,})$/', $cur) ||
                    preg_match('/^(\s*)([*+-]|\d+\.)\s+/', $cur)
                ) {
                    break;
                }
                // Table starting on next line
                if (
                    $i + 1 < $count &&
                    str_contains($cur, '|') &&
                    preg_match('/^\s*\|?\s*:?-{3,}:?\s*(?:\|\s*:?-{3,}:?\s*)+\|?\s*$/', $lines[$i + 1])
                ) {
                    break;
                }
                // Setext heading check
                if (count($paraLines) === 1 && preg_match('/^(=+|-+)\s*$/', $cur, $sm)) {
                    $level = $sm[1][0] === '=' ? 1 : 2;
                    $out[] = $this->renderHeading($level, trim($paraLines[0]));
                    $paraLines = [];
                    $i++;
                    break;
                }
                $paraLines[] = $cur;
                $i++;
            }

            if (!empty($paraLines)) {
                $renderedLines = [];
                foreach ($paraLines as $idx => $pl) {
                    $hasHardBreak = str_ends_with($pl, '  ');
                    $rendered = $this->parseInline(rtrim($pl));
                    $renderedLines[] = $rendered . ($hasHardBreak && $idx < count($paraLines) - 1 ? '<br>' : '');
                }
                $out[] = '<p>' . implode("\n", $renderedLines) . '</p>';
            }
        }

        return implode("\n", $out);
    }

    private function renderNoteBlock(string $type, array $noteLines): string
    {
        $icons = [
            'info' => 'ℹ',
            'warn' => '⚠',
            'alert' => '✕',
        ];
        $safeType = isset($icons[$type]) ? $type : 'info';
        $icon = $icons[$safeType];
        $inner = $this->parseBlocks($noteLines);
        return "<div class=\"qiita-note qiita-note-{$safeType}\">"
            . "<div class=\"qiita-note-icon\" aria-hidden=\"true\">{$icon}</div>"
            . "<div class=\"qiita-note-body\">\n{$inner}\n</div>"
            . "</div>";
    }

    private function renderDetailsBlock(bool $isOpen, array $detailsLines): string
    {
        $summary = '詳細';
        $bodyLines = [];
        $foundSummary = false;

        foreach ($detailsLines as $line) {
            if (!$foundSummary && preg_match('/<summary>(.*?)<\/summary>(.*)$/is', $line, $m)) {
                $summary = trim($m[1]);
                $foundSummary = true;
                if (trim($m[2]) !== '') {
                    $bodyLines[] = $m[2];
                }
                continue;
            }
            $bodyLines[] = $line;
        }

        $openAttr = $isOpen ? ' open' : '';
        $summaryHtml = $this->parseInline($summary);
        $bodyHtml = $this->parseBlocks($bodyLines);

        return "<details class=\"qiita-details\"{$openAttr}>"
            . "<summary>{$summaryHtml}</summary>"
            . "<div class=\"qiita-details-body\">\n{$bodyHtml}\n</div>"
            . "</details>";
    }

    private function renderSafeDefinitionList(string $raw): string
    {
        $items = [];
        if (preg_match_all('/<(dt|dd)\b[^>]*>(.*?)<\/\1>/is', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $tag = strtolower($m[1]);
                $content = $this->sanitizeSafeInlineHtml(trim($m[2]));
                $items[] = "<{$tag}>{$content}</{$tag}>";
            }
        }
        if (empty($items)) {
            return '<p>' . View::e($raw) . '</p>';
        }
        return "<dl class=\"qiita-dl\">\n" . implode("\n", $items) . "\n</dl>";
    }

    private function renderSafeHtmlTable(string $raw): string
    {
        $html = '<div class="table-wrap"><table>';
        if (preg_match('/<caption\b[^>]*>(.*?)<\/caption>/is', $raw, $cm)) {
            $html .= '<caption>' . $this->sanitizeSafeInlineHtml(trim($cm[1])) . '</caption>';
        }

        $renderRows = function (string $section): string {
            $out = '';
            if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $section, $rows)) {
                foreach ($rows[1] as $rowInner) {
                    $out .= '<tr>';
                    if (preg_match_all('/<(th|td)\b([^>]*)>(.*?)<\/\1>/is', $rowInner, $cells, PREG_SET_ORDER)) {
                        foreach ($cells as $cell) {
                            $tag = strtolower($cell[1]);
                            $attrs = $cell[2];
                            $safeAttrs = '';
                            if (preg_match('/\bcolspan\s*=\s*["\']?(\d+)["\']?/i', $attrs, $am)) {
                                $safeAttrs .= ' colspan="' . max(1, min(20, (int)$am[1])) . '"';
                            }
                            if (preg_match('/\browspan\s*=\s*["\']?(\d+)["\']?/i', $attrs, $am)) {
                                $safeAttrs .= ' rowspan="' . max(1, min(50, (int)$am[1])) . '"';
                            }
                            if (preg_match('/\balign\s*=\s*["\']?(left|center|right)["\']?/i', $attrs, $am)) {
                                $safeAttrs .= ' style="text-align:' . strtolower($am[1]) . '"';
                            }
                            $out .= "<{$tag}{$safeAttrs}>" . $this->sanitizeSafeInlineHtml(trim($cell[3])) . "</{$tag}>";
                        }
                    }
                    $out .= '</tr>';
                }
            }
            return $out;
        };

        $hasSections = false;
        if (preg_match('/<thead\b[^>]*>(.*?)<\/thead>/is', $raw, $m)) {
            $html .= '<thead>' . $renderRows($m[1]) . '</thead>';
            $hasSections = true;
        }
        if (preg_match('/<tbody\b[^>]*>(.*?)<\/tbody>/is', $raw, $m)) {
            $html .= '<tbody>' . $renderRows($m[1]) . '</tbody>';
            $hasSections = true;
        }
        if (preg_match('/<tfoot\b[^>]*>(.*?)<\/tfoot>/is', $raw, $m)) {
            $html .= '<tfoot>' . $renderRows($m[1]) . '</tfoot>';
            $hasSections = true;
        }
        if (!$hasSections) {
            $rowsHtml = $renderRows($raw);
            if ($rowsHtml === '') {
                return '<p>' . View::e($raw) . '</p>';
            }
            $html .= '<tbody>' . $rowsHtml . '</tbody>';
        }

        $html .= '</table></div>';
        return $html;
    }

    private function sanitizeSafeInlineHtml(string $html): string
    {
        // Convert safe inline HTML tags into temporary tokens before running Markdown inline parser
        $tokens = [];
        $stash = static function (string $safe) use (&$tokens): string {
            $k = '@@SHTML' . count($tokens) . '@@';
            $tokens[$k] = $safe;
            return $k;
        };

        $html = preg_replace_callback('/<br\s*\/?>/i', static fn(): string => $stash('<br>'), $html) ?? $html;
        $html = preg_replace_callback('/<(strong|b|em|i|code|del|s|sub|sup|kbd)>(.*?)<\/\1>/is', function (array $m) use ($stash): string {
            $tag = strtolower($m[1]);
            $map = ['b' => 'strong', 'i' => 'em', 's' => 'del'];
            $tag = $map[$tag] ?? $tag;
            $inner = $this->parseInline($m[2]);
            return $stash("<{$tag}>{$inner}</{$tag}>");
        }, $html) ?? $html;

        $rendered = $this->parseInline($html);
        return !empty($tokens) ? strtr($rendered, $tokens) : $rendered;
    }

    private function renderHeading(int $level, string $raw): string
    {
        $plainText = trim(strip_tags($this->parseInline($raw)));
        $baseId = preg_replace('/[^\p{L}\p{N}\-_]+/u', '-', mb_strtolower($plainText, 'UTF-8')) ?? 'heading';
        $baseId = trim($baseId, '-');
        if ($baseId === '') {
            $baseId = 'heading';
        }

        if (isset($this->headingIds[$baseId])) {
            $this->headingIds[$baseId]++;
            $id = $baseId . '-' . $this->headingIds[$baseId];
        } else {
            $this->headingIds[$baseId] = 0;
            $id = $baseId;
        }

        $this->headings[] = [
            'level' => $level,
            'id' => $id,
            'text' => $plainText,
        ];

        $escapedId = View::e($id);
        $inner = $this->parseInline($raw);
        return "<h{$level} id=\"{$escapedId}\"><a class=\"heading-anchor\" href=\"#{$escapedId}\" aria-hidden=\"true\">#</a>{$inner}</h{$level}>";
    }

    private function renderCodeBlock(string $code, string $info): string
    {
        $lang = '';
        $filename = '';
        if ($info !== '') {
            if (str_contains($info, ':')) {
                [$lang, $filename] = explode(':', $info, 2);
                $lang = trim($lang);
                $filename = trim($filename);
            } else {
                $lang = trim(explode(' ', $info)[0]);
            }
        }

        $lowerLang = strtolower($lang);
        if ($lowerLang === 'mermaid') {
            $escapedCode = View::e($code);
            return "<div class=\"mermaid-block\"><pre class=\"mermaid\">{$escapedCode}</pre></div>";
        }

        if ($lowerLang === 'math') {
            $escapedCode = View::e($code);
            return "<div class=\"math-block\"><pre class=\"math-code\">{$escapedCode}</pre></div>";
        }

        $highlighted = $this->highlightCode($code, $lowerLang);
        $langAttr = $lang !== '' ? ' class="language-' . View::e($lang) . '"' : '';
        $wrapperClass = 'code-frame highlighter-rouge' . ($filename !== '' ? ' has-filename' : '');

        $headerHtml = '';
        if ($filename !== '') {
            $headerHtml = '<div class="code-filename">' . View::e($filename) . '</div>';
        }
        $copyBtn = '<button type="button" class="code-copy-btn js-copy-code no-print" title="コードをコピー">コピー</button>';

        return "<div class=\"{$wrapperClass}\">{$headerHtml}{$copyBtn}"
            . "<pre class=\"highlight\"><code{$langAttr}>{$highlighted}</code></pre></div>";
    }

    /**
     * Pure-PHP lightweight Qiita-style syntax highlighter (supports diff & diff_<lang>).
     */
    private function highlightCode(string $code, string $lang): string
    {
        if ($lang === 'diff' || str_starts_with($lang, 'diff_')) {
            $subLang = str_starts_with($lang, 'diff_') ? substr($lang, 5) : '';
            $lines = explode("\n", $code);
            $out = [];
            foreach ($lines as $line) {
                $cls = '';
                $prefix = '';
                $body = $line;
                if (str_starts_with($line, '+++') || str_starts_with($line, '---')) {
                    $cls = 'code-diff-meta';
                } elseif (str_starts_with($line, '@@')) {
                    $cls = 'code-diff-hunk';
                } elseif (str_starts_with($line, '+')) {
                    $cls = 'code-diff-add';
                    $prefix = '+';
                    $body = substr($line, 1);
                } elseif (str_starts_with($line, '-')) {
                    $cls = 'code-diff-del';
                    $prefix = '-';
                    $body = substr($line, 1);
                }
                if ($prefix !== '' && $subLang !== '') {
                    $rendered = View::e($prefix) . $this->highlightGeneric($body, $subLang);
                } else {
                    $rendered = $subLang !== '' && $cls === ''
                        ? $this->highlightGeneric($line, $subLang)
                        : View::e($line);
                }
                $out[] = $cls !== ''
                    ? "<span class=\"code-diff-line {$cls}\">{$rendered}</span>"
                    : "<span class=\"code-diff-line\">{$rendered}</span>";
            }
            return implode("\n", $out);
        }

        if ($lang === '' || in_array($lang, ['text', 'txt', 'plain', 'md', 'markdown'], true)) {
            return View::e($code);
        }

        return $this->highlightGeneric($code, $lang);
    }

    private function highlightGeneric(string $code, string $lang): string
    {
        $escaped = View::e($code);
        $tokens = [];
        $stash = static function (string $span) use (&$tokens): string {
            $key = "\x02HL" . count($tokens) . "\x03";
            $tokens[$key] = $span;
            return $key;
        };

        // 1. Comments (/* ... */, // ..., # ..., -- ... for sql)
        $escaped = preg_replace_callback('/\/\*.*?\*\//s', static fn(array $m): string => $stash('<span class="hl-comment">' . $m[0] . '</span>'), $escaped) ?? $escaped;
        $escaped = preg_replace_callback('/(?<![:\/])\/\/[^\n]*/', static fn(array $m): string => $stash('<span class="hl-comment">' . $m[0] . '</span>'), $escaped) ?? $escaped;
        if (in_array($lang, ['ruby', 'rb', 'python', 'py', 'bash', 'sh', 'zsh', 'shell', 'yaml', 'yml', 'php', 'perl', 'ini', 'toml', 'dockerfile'], true)) {
            $escaped = preg_replace_callback('/(^|[\s;])(#[^\n]*)/m', static fn(array $m): string => $m[1] . $stash('<span class="hl-comment">' . $m[2] . '</span>'), $escaped) ?? $escaped;
        }
        if ($lang === 'sql') {
            $escaped = preg_replace_callback('/--[^\n]*/', static fn(array $m): string => $stash('<span class="hl-comment">' . $m[0] . '</span>'), $escaped) ?? $escaped;
        }

        // 2. Quoted strings (&quot;...&quot; and &#039;...&#039;)
        $escaped = preg_replace_callback(
            '/&quot;(?:\\\\.|[^&]|&(?!quot;))*?&quot;|&#039;(?:\\\\.|[^&]|&(?!#039;))*?&#039;/',
            static fn(array $m): string => $stash('<span class="hl-string">' . $m[0] . '</span>'),
            $escaped
        ) ?? $escaped;

        // 3. Keywords
        $keywords = match ($lang) {
            'sql' => 'SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CREATE|TABLE|INDEX|DROP|ALTER|JOIN|LEFT|RIGHT|INNER|OUTER|ON|GROUP|BY|ORDER|ASC|DESC|LIMIT|OFFSET|AND|OR|NOT|NULL|AS|DISTINCT|COUNT|SUM|AVG|MAX|MIN|PRIMARY|KEY|FOREIGN|REFERENCES|BEGIN|COMMIT|ROLLBACK',
            'css', 'scss' => 'display|position|color|background|border|margin|padding|font|width|height|flex|grid|important|media|keyframes',
            default => 'function|return|class|interface|trait|extends|implements|public|private|protected|static|final|const|let|var|if|else|elseif|elsif|elif|endif|switch|case|default|break|continue|for|foreach|while|do|try|catch|finally|throw|new|import|export|from|use|namespace|require|include|def|end|module|puts|print|async|await|yield|true|false|null|nil|None|True|False|self|this|super|echo|match|fn|struct|enum|impl|pub|package|func|defer|go|chan|select',
        };
        $flags = $lang === 'sql' ? 'i' : '';
        $escaped = preg_replace_callback(
            '/\b(' . $keywords . ')\b/' . $flags,
            static fn(array $m): string => $stash('<span class="hl-keyword">' . $m[1] . '</span>'),
            $escaped
        ) ?? $escaped;

        // 4. Numbers
        $escaped = preg_replace_callback(
            '/\b(0x[0-9a-fA-F]+|\d+(?:\.\d+)?)\b/',
            static fn(array $m): string => '<span class="hl-number">' . $m[1] . '</span>',
            $escaped
        ) ?? $escaped;

        return !empty($tokens) ? strtr($escaped, $tokens) : $escaped;
    }

    private function renderTable(array $tableLines): string
    {
        $splitRow = static function (string $row): array {
            $row = trim($row);
            $row = trim($row, '|');
            $cells = preg_split('/(?<!\\\\)\|/', $row) ?: [];
            return array_map(static fn(string $c): string => str_replace('\|', '|', trim($c)), $cells);
        };

        $headers = $splitRow($tableLines[0]);
        $alignRaw = $splitRow($tableLines[1]);
        $aligns = [];
        foreach ($alignRaw as $col) {
            $left = str_starts_with($col, ':');
            $right = str_ends_with($col, ':');
            if ($left && $right) {
                $aligns[] = 'center';
            } elseif ($right) {
                $aligns[] = 'right';
            } elseif ($left) {
                $aligns[] = 'left';
            } else {
                $aligns[] = '';
            }
        }

        $html = "<div class=\"table-wrap\"><table><thead><tr>";
        foreach ($headers as $idx => $h) {
            $style = !empty($aligns[$idx]) ? ' style="text-align:' . $aligns[$idx] . '"' : '';
            $html .= "<th{$style}>" . $this->parseInline($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        for ($r = 2; $r < count($tableLines); $r++) {
            $cells = $splitRow($tableLines[$r]);
            $html .= '<tr>';
            $colCount = max(count($headers), count($cells));
            for ($c = 0; $c < $colCount; $c++) {
                $style = !empty($aligns[$c]) ? ' style="text-align:' . $aligns[$c] . '"' : '';
                $html .= "<td{$style}>" . $this->parseInline($cells[$c] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    /**
     * @return array{0:string, 1:int}
     */
    private function parseList(array $lines, int $startIdx): array
    {
        $count = count($lines);
        preg_match('/^(\s*)([*+-]|\d+\.)\s+(.*)$/', $lines[$startIdx], $firstMatch);
        $baseIndent = strlen(str_replace("\t", '    ', $firstMatch[1]));
        $isOrdered = preg_match('/^\d+\.$/', $firstMatch[2]) === 1;
        $tag = $isOrdered ? 'ol' : 'ul';

        $items = [];
        $i = $startIdx;

        while ($i < $count) {
            $line = $lines[$i];
            if (trim($line) === '') {
                $j = $i + 1;
                while ($j < $count && trim($lines[$j]) === '') {
                    $j++;
                }
                if ($j < $count && preg_match('/^(\s*)([*+-]|\d+\.)\s+/', $lines[$j], $nm)) {
                    $nextIndent = strlen(str_replace("\t", '    ', $nm[1]));
                    $nextOrdered = preg_match('/^\d+\.$/', $nm[2]) === 1;
                    if ($nextIndent === $baseIndent && $nextOrdered === $isOrdered) {
                        $i = $j;
                        continue;
                    }
                }
                break;
            }

            if (!preg_match('/^(\s*)([*+-]|\d+\.)\s+(.*)$/', $line, $m)) {
                break;
            }

            $indent = strlen(str_replace("\t", '    ', $m[1]));
            $ordered = preg_match('/^\d+\.$/', $m[2]) === 1;

            if ($indent < $baseIndent || ($indent === $baseIndent && $ordered !== $isOrdered)) {
                break;
            }

            if ($indent > $baseIndent) {
                [$subHtml, $nextIdx] = $this->parseList($lines, $i);
                if (!empty($items)) {
                    $lastIdx = count($items) - 1;
                    $items[$lastIdx]['sub'] .= "\n" . $subHtml;
                }
                $i = $nextIdx;
                continue;
            }

            $itemText = $m[3];
            $isTask = false;
            $checked = false;
            if (preg_match('/^\[([ xX])\]\s+(.*)$/', $itemText, $tm)) {
                $isTask = true;
                $checked = strtolower($tm[1]) === 'x';
                $itemText = $tm[2];
            }

            $items[] = [
                'text' => $itemText,
                'task' => $isTask,
                'checked' => $checked,
                'sub' => '',
            ];
            $i++;
        }

        $html = "<{$tag}>\n";
        foreach ($items as $item) {
            if ($item['task']) {
                $chk = $item['checked'] ? ' checked' : '';
                $html .= '<li class="task-list-item"><input type="checkbox" class="task-list-item-checkbox" disabled' . $chk . '>'
                    . $this->parseInline($item['text']) . $item['sub'] . "</li>\n";
            } else {
                $html .= '<li>' . $this->parseInline($item['text']) . $item['sub'] . "</li>\n";
            }
        }
        $html .= "</{$tag}>";

        return [$html, $i];
    }

    private function parseInline(string $text): string
    {
        $placeholders = [];
        $stash = static function (string $html) use (&$placeholders): string {
            $token = '@@INL' . count($placeholders) . '@@';
            $placeholders[$token] = $html;
            return $token;
        };

        // 1. Strip inline HTML comments <!-- ... -->
        $text = preg_replace('/<!--.*?-->/s', '', $text) ?? $text;

        // 2. Inline math: $`...`$ (Qiita / GitHub style)
        $text = preg_replace_callback('/\$`([^`]+)`\$/', static function (array $m) use ($stash): string {
            return $stash('<code class="math-inline">' . View::e(trim($m[1])) . '</code>');
        }, $text) ?? $text;

        // 3. Multi-backtick inline code spans (supports `` `code` `` and ``` ``code`` ```) + CSS <color> preview chips
        $text = preg_replace_callback('/(`+)(?!`)(.+?)(?<!`)\1(?!`)/', function (array $m) use ($stash): string {
            $code = $m[2];
            // CommonMark rule: strip one leading & trailing space if both present and not all spaces
            if (strlen($code) >= 2 && $code[0] === ' ' && $code[strlen($code) - 1] === ' ' && trim($code) !== '') {
                $code = substr($code, 1, -1);
            }
            $escaped = View::e($code);
            $colorChip = $this->renderColorChipIfValid($code);
            return $stash('<code>' . $escaped . $colorChip . '</code>');
        }, $text) ?? $text;

        // 4. Backslash escapes (\#, \., \*, \_, \:, \\, etc.)
        $text = preg_replace_callback('/\\\\([\\\\`*_{}\[\]()#+\-.!~|:<>])/', static function (array $m) use ($stash): string {
            return $stash(View::e($m[1]));
        }, $text) ?? $text;

        // 5. Safe inline HTML tags (<img width=...>, <br>, <kbd>, <sub>, <sup>)
        $text = preg_replace_callback('/<br\s*\/?>/i', static fn(): string => $stash('<br>'), $text) ?? $text;
        $text = preg_replace_callback('/<img\b([^>]+?)\/?>/i', function (array $m) use ($stash): string {
            $attrs = $m[1];
            if (!preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $attrs, $sm)) {
                return $m[0];
            }
            $src = $this->sanitizeUrl($sm[1] !== '' ? $sm[1] : ($sm[2] ?? ''));
            if ($src === '') {
                return $m[0];
            }
            $alt = '';
            if (preg_match('/\balt\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrs, $am)) {
                $alt = $am[1] !== '' ? $am[1] : ($am[2] ?? '');
            }
            $extra = '';
            if (preg_match('/\bwidth\s*=\s*["\']?(\d{1,4})(px|%)?["\']?/i', $attrs, $wm)) {
                $unit = $wm[2] ?? '';
                $extra .= ' width="' . $wm[1] . View::e($unit) . '"';
            }
            if (preg_match('/\bheight\s*=\s*["\']?(\d{1,4})(px|%)?["\']?/i', $attrs, $hm)) {
                $unit = $hm[2] ?? '';
                $extra .= ' height="' . $hm[1] . View::e($unit) . '"';
            }
            return $stash('<img src="' . View::e($src) . '" alt="' . View::e($alt) . '"' . $extra . ' loading="lazy">');
        }, $text) ?? $text;

        $text = preg_replace_callback('/<(kbd|sub|sup)>(.*?)<\/\1>/i', static function (array $m) use ($stash): string {
            $tag = strtolower($m[1]);
            return $stash("<{$tag}>" . View::e($m[2]) . "</{$tag}>");
        }, $text) ?? $text;

        // 6. Escape remaining raw HTML so arbitrary tags/scripts cannot execute
        $text = View::e($text);

        // 7. Images: ![alt](url "title")
        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
            function (array $m) use ($stash): string {
                $alt = $m[1];
                $url = $this->sanitizeUrl(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
                if ($url === '') {
                    return $m[0];
                }
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $m[3] . '"' : '';
                return $stash('<img src="' . View::e($url) . '" alt="' . $alt . '"' . $title . ' loading="lazy">');
            },
            $text
        ) ?? $text;

        // 8. Inline links: [label](url "title")
        $text = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
            function (array $m) use ($stash): string {
                $label = $m[1];
                $rawUrl = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                $url = $this->sanitizeUrl($rawUrl);
                if ($url === '') {
                    return $label;
                }
                $href = $this->formatLinkUrl($url);
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $m[3] . '"' : '';
                $extAttrs = $this->isExternalUrl($url) ? ' target="_blank" rel="noopener noreferrer"' : '';
                return $stash('<a href="' . View::e($href) . '"' . $title . $extAttrs . '>' . $label . '</a>');
            },
            $text
        ) ?? $text;

        // 9. Footnote references: [^id]
        if (!empty($this->footnoteDefs)) {
            $text = preg_replace_callback(
                '/\[\^([^\]]+)\]/',
                function (array $m) use ($stash): string {
                    $fnId = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
                    if (!isset($this->footnoteDefs[$fnId])) {
                        return $m[0];
                    }
                    if (!isset($this->footnoteOrder[$fnId])) {
                        $this->footnoteOrder[$fnId] = count($this->footnoteOrder) + 1;
                    }
                    $num = $this->footnoteOrder[$fnId];
                    return $stash(
                        "<sup id=\"fnref-{$num}\" class=\"footnote-ref\">"
                        . "<a href=\"#fn-{$num}\">[{$num}]</a></sup>"
                    );
                },
                $text
            ) ?? $text;
        }

        // 10. Reference-style links: [label][id] and shortcut [id]
        if (!empty($this->refLinks)) {
            $text = preg_replace_callback(
                '/\[([^\]]+)\]\[([^\]]*)\]/',
                function (array $m) use ($stash): string {
                    $label = $m[1];
                    $key = mb_strtolower(trim(html_entity_decode($m[2] !== '' ? $m[2] : $label, ENT_QUOTES, 'UTF-8')), 'UTF-8');
                    if (!isset($this->refLinks[$key])) {
                        return $m[0];
                    }
                    $ref = $this->refLinks[$key];
                    $href = $this->formatLinkUrl($ref['url']);
                    $title = $ref['title'] !== '' ? ' title="' . View::e($ref['title']) . '"' : '';
                    $extAttrs = $this->isExternalUrl($ref['url']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                    return $stash('<a href="' . View::e($href) . '"' . $title . $extAttrs . '>' . $label . '</a>');
                },
                $text
            ) ?? $text;

            $text = preg_replace_callback(
                '/\[([^\^\]]+)\](?!\()/',
                function (array $m) use ($stash): string {
                    $label = $m[1];
                    $key = mb_strtolower(trim(html_entity_decode($label, ENT_QUOTES, 'UTF-8')), 'UTF-8');
                    if (!isset($this->refLinks[$key])) {
                        return $m[0];
                    }
                    $ref = $this->refLinks[$key];
                    $href = $this->formatLinkUrl($ref['url']);
                    $title = $ref['title'] !== '' ? ' title="' . View::e($ref['title']) . '"' : '';
                    $extAttrs = $this->isExternalUrl($ref['url']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                    return $stash('<a href="' . View::e($href) . '"' . $title . $extAttrs . '>' . $label . '</a>');
                },
                $text
            ) ?? $text;
        }

        // 11. Bare URLs
        $text = preg_replace_callback(
            '/(?<![="\'])(https?:\/\/[^\s<>"\']+)/',
            function (array $m) use ($stash): string {
                $rawUrl = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                $trailing = '';
                while (preg_match('/[.,;:!?)]$/', $rawUrl, $tm)) {
                    $trailing = $tm[0] . $trailing;
                    $rawUrl = substr($rawUrl, 0, -1);
                }
                $href = $this->formatLinkUrl($rawUrl);
                return $stash(
                    '<a href="' . View::e($href) . '" target="_blank" rel="noopener noreferrer">'
                    . View::e($rawUrl) . '</a>'
                ) . View::e($trailing);
            },
            $text
        ) ?? $text;

        // 12. Emoji shortcodes (:smile:, :kissing_closed_eyes:, etc.)
        $text = preg_replace_callback('/:([a-z0-9_+-]+):/i', static function (array $m): string {
            $key = strtolower($m[1]);
            return self::EMOJI_MAP[$key] ?? $m[0];
        }, $text) ?? $text;

        // 13. Strikethrough ~~text~~
        $text = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $text) ?? $text;

        // 14. Bold **text** or __text__
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<![A-Za-z0-9_])__(.+?)__(?![A-Za-z0-9_])/', '<strong>$1</strong>', $text) ?? $text;

        // 15. Italic *text* or _text_
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/(?<![A-Za-z0-9_])_(?!_)(.+?)(?<!_)_(?![A-Za-z0-9_])/', '<em>$1</em>', $text) ?? $text;

        // 16. Restore protected tokens (twice in case of nested inline tokens)
        if (!empty($placeholders)) {
            $text = strtr($text, $placeholders);
            $text = strtr($text, $placeholders);
        }

        return $text;
    }

    /**
     * Render Qiita-style color chip if inline code value is a valid CSS <color>.
     */
    private function renderColorChipIfValid(string $code): string
    {
        $c = trim($code);
        $valid = preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $c) === 1
            || preg_match('/^rgba?\(\s*\d{1,3}%?\s*,\s*\d{1,3}%?\s*,\s*\d{1,3}%?(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/i', $c) === 1
            || preg_match('/^hsla?\(\s*\d{1,3}(?:deg)?\s*,\s*\d{1,3}%\s*,\s*\d{1,3}%(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/i', $c) === 1;

        if (!$valid) {
            return '';
        }
        return '<span class="color-chip" style="background-color:' . View::e($c) . '" aria-hidden="true"></span>';
    }

    private function renderFootnotesSection(): string
    {
        $items = [];
        foreach ($this->footnoteOrder as $fnId => $num) {
            $raw = $this->footnoteDefs[$fnId] ?? '';
            $rendered = $this->parseInline($raw);
            $items[] = "<li id=\"fn-{$num}\">{$rendered} "
                . "<a href=\"#fnref-{$num}\" class=\"footnote-backref\" title=\"本文へ戻る\">↩</a></li>";
        }
        return "<section class=\"footnotes\">\n<hr>\n<ol>\n" . implode("\n", $items) . "\n</ol>\n</section>";
    }

    private function sanitizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '/') || str_starts_with($url, '#') || str_starts_with($url, './') || str_starts_with($url, '../')) {
            return $url;
        }
        $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?: ''));
        if (in_array($scheme, ['http', 'https', 'mailto'], true)) {
            return $url;
        }
        return '';
    }

    private function isExternalUrl(string $url): bool
    {
        if (!preg_match('/^https?:\/\//i', $url)) {
            return false;
        }
        $root = (string)Config::get('root_url', '');
        if ($root !== '' && str_starts_with($url, $root)) {
            return false;
        }
        return true;
    }

    private function formatLinkUrl(string $url): string
    {
        if ($this->useRedirector && $this->isExternalUrl($url)) {
            return Config::url('/redirect') . '?url=' . rawurlencode($url);
        }
        return $url;
    }

    private function buildToc(): string
    {
        if (empty($this->headings)) {
            return '';
        }
        $html = "<ul class=\"toc-list\">\n";
        foreach ($this->headings as $h) {
            $indentClass = 'toc-level-' . $h['level'];
            $html .= '<li class="' . $indentClass . '"><a href="#' . View::e($h['id']) . '">'
                . View::e($h['text']) . "</a></li>\n";
        }
        $html .= '</ul>';
        return $html;
    }
}
