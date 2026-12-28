<?php
declare(strict_types=1);

/*
 * A deliberately small, safe Markdown subset for public pages.
 *
 * Supported: paragraphs, #/##/###/#### headings, **bold**, *italic*, _italic_,
 * `inline code`, [links](url), - and 1. lists, > quotes, --- rules and
 * ``` fenced code blocks. Raw HTML is always escaped, never passed through.
 */

function ctg_md_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ctg_md_safe_url(string $url): bool
{
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) || preg_match('/\s/', $url)) {
        return false;
    }
    if (preg_match('~^https?://~i', $url)) {
        return (bool)filter_var($url, FILTER_VALIDATE_URL);
    }
    if (preg_match('~^mailto:~i', $url)) {
        return (bool)preg_match('~^mailto:[^@\s]+@[^@\s]+$~i', $url);
    }
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
        return false; // no javascript:, data:, vbscript:, file: ...
    }
    if (strpos($url, '//') === 0) {
        return false;
    }
    return (bool)preg_match('~^(/|#|\?|[a-z0-9._-]+\.php)~i', $url);
}

function ctg_md_inline(string $text): string
{
    $text = ctg_md_escape($text);
    $tokens = [];
    $stash = static function (string $html) use (&$tokens): string {
        $key = "\x01" . count($tokens) . "\x01";
        $tokens[$key] = $html;
        return $key;
    };

    // Inline code first so nothing inside it gets formatted.
    $text = preg_replace_callback('/`([^`]+)`/', static function (array $m) use ($stash): string {
        return $stash('<code>' . $m[1] . '</code>');
    }, $text) ?? $text;

    // Links: [label](url).
    $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m) use ($stash): string {
        $hrefRaw = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!ctg_md_safe_url($hrefRaw)) {
            return $m[0];
        }
        $href = ctg_md_escape($hrefRaw);
        $external = (bool)preg_match('~^https?://~i', $hrefRaw);
        $attrs = $external ? ' target="_blank" rel="noopener nofollow"' : '';
        return $stash('<a href="' . $href . '"' . $attrs . '>' . $m[1] . '</a>');
    }, $text) ?? $text;

    $text = preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/u', '<del>$1</del>', $text) ?? $text;
    $text = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $text) ?? $text;
    $text = preg_replace('/(?<![\w*])\*(?=\S)([^*]+?)(?<=\S)\*(?![\w*])/u', '<em>$1</em>', $text) ?? $text;
    $text = preg_replace('/(?<![\w_])_(?=\S)([^_]+?)(?<=\S)_(?![\w_])/u', '<em>$1</em>', $text) ?? $text;

    return strtr($text, $tokens);
}

function ctg_markdown(string $source): string
{
    $source = str_replace(["\r\n", "\r"], "\n", $source);
    $source = preg_replace('/^\xEF\xBB\xBF/', '', $source) ?? $source;
    $lines = explode("\n", $source);
    $count = count($lines);
    $html = [];
    $i = 0;

    $isBlockStart = static function (string $line): bool {
        return (bool)preg_match('/^\s*(#{1,4}\s|[-*+]\s|\d+[.)]\s|>\s?|```|---+\s*$|\*\*\*+\s*$)/', $line);
    };

    while ($i < $count) {
        $line = $lines[$i];

        // Blank line.
        if (trim($line) === '') {
            $i++;
            continue;
        }

        // Fenced code block.
        if (preg_match('/^\s*```/', $line)) {
            $code = [];
            $i++;
            while ($i < $count && !preg_match('/^\s*```\s*$/', $lines[$i])) {
                $code[] = $lines[$i];
                $i++;
            }
            $i++; // closing fence (or end of input)
            $html[] = '<pre><code>' . ctg_md_escape(implode("\n", $code)) . '</code></pre>';
            continue;
        }

        // Horizontal rule.
        if (preg_match('/^\s*(?:---+|\*\*\*+)\s*$/', $line)) {
            $html[] = '<hr>';
            $i++;
            continue;
        }

        // Heading.
        if (preg_match('/^\s*(#{1,4})\s+(.+?)\s*#*\s*$/', $line, $m)) {
            // # and ## both render as h2 (the page title is the only h1).
            $hashes = strlen($m[1]);
            $level = $hashes <= 2 ? 2 : ($hashes === 3 ? 3 : 4);
            $html[] = '<h' . $level . '>' . ctg_md_inline($m[2]) . '</h' . $level . '>';
            $i++;
            continue;
        }

        // Blockquote.
        if (preg_match('/^\s*>\s?(.*)$/', $line)) {
            $quote = [];
            while ($i < $count && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $m)) {
                $quote[] = $m[1];
                $i++;
            }
            $html[] = '<blockquote><p>' . ctg_md_inline(implode(' ', array_map('trim', $quote))) . '</p></blockquote>';
            continue;
        }

        // Unordered list.
        if (preg_match('/^\s*[-*+]\s+(.*)$/', $line)) {
            $items = [];
            while ($i < $count && preg_match('/^\s*[-*+]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = '<li>' . ctg_md_inline($m[1]) . '</li>';
                $i++;
            }
            $html[] = '<ul>' . implode('', $items) . '</ul>';
            continue;
        }

        // Ordered list.
        if (preg_match('/^\s*\d+[.)]\s+(.*)$/', $line)) {
            $items = [];
            while ($i < $count && preg_match('/^\s*\d+[.)]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = '<li>' . ctg_md_inline($m[1]) . '</li>';
                $i++;
            }
            $html[] = '<ol>' . implode('', $items) . '</ol>';
            continue;
        }

        // Paragraph: gather text lines until a blank line or another block.
        $paragraph = [];
        while ($i < $count && trim($lines[$i]) !== '' && !$isBlockStart($lines[$i])) {
            $paragraph[] = trim($lines[$i]);
            $i++;
        }
        if ($paragraph) {
            $html[] = '<p>' . ctg_md_inline(implode(' ', $paragraph)) . '</p>';
        } else {
            // A line that looked like a block but did not match above: treat as text.
            $html[] = '<p>' . ctg_md_inline(trim($line)) . '</p>';
            $i++;
        }
    }

    return implode("\n", $html);
}
