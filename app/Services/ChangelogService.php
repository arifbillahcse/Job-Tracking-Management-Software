<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;

/**
 * "What's new" (v1.66.0, temporary; client: "show the changelog on the portal so the buyer knows the details; we remove it after 30
 * days, before going to production"). CHANGELOG.md is read and shown to administrators (settings.manage) until the date in the
 * setting whats_new_until (empty = off). Lines meant for whoever runs the server (Upgrade commands, migrations) are left out.
 *
 * The file is turned into HTML by a deliberately small renderer for the subset the changelog uses (## headings, "* " lists two
 * levels deep, paragraphs, **bold** and `code`). Every piece of text is escaped first, so nothing in the file can add markup.
 */
final class ChangelogService
{
    public const SETTING = 'whats_new_until';

    /** The last day the page is shown (Y-m-d), or '' when it is switched off. */
    public static function until(): string
    {
        $defaults = (array) Config::get('settings', []);
        return trim((string) (SettingsService::get(self::SETTING) ?? ($defaults[self::SETTING] ?? '')));
    }

    public static function enabled(): bool
    {
        $until = self::until();
        return $until !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) === 1 && Clock::today() <= $until;
    }

    /** Shown to this user right now: switched on, not past its date, and the user may manage settings. */
    public static function visible(): bool
    {
        return Auth::check() && Auth::can('settings.manage') && self::enabled();
    }

    /**
     * @return array<int,array{version:string,title:string,html:string}> newest first, as in the file
     */
    public static function versions(?string $file = null): array
    {
        $file ??= BASE_PATH . '/CHANGELOG.md';
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        $out = [];
        $current = null;
        $body = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (preg_match('/^##\s+(\S+)\s*(?:-\s*(.*))?$/', $line, $m) === 1) {
                if ($current !== null) {
                    $out[] = $current + ['html' => self::render($body)];
                }
                $current = ['version' => $m[1], 'title' => trim($m[2] ?? '')];
                $body = [];
                continue;
            }
            if ($current !== null) {
                $body[] = $line;
            }
        }
        if ($current !== null) {
            $out[] = $current + ['html' => self::render($body)];
        }
        return $out;
    }

    /** A list item meant for whoever upgrades the server, not for the people using the app. */
    public static function isTechnical(string $item): bool
    {
        $plain = trim(str_replace('**', '', self::withoutUpgrade($item)));
        return $plain === '' || preg_match('/^(No migration\b|Upgrade\b|Migrations?\s+\d|A migration\b)/i', $plain) === 1;
    }

    /** An item that ends with the server upgrade steps ("... **Upgrade:** git pull ...") loses that part. */
    public static function withoutUpgrade(string $item): string
    {
        return rtrim((string) preg_replace('/\s*\*\*Upgrade:?\*\*:?.*$/s', '', $item));
    }

    /** @param array<int,string> $lines */
    public static function render(array $lines): string
    {
        $html = '';
        $depth = 0;      // open <ul> levels
        $skipBelow = -1; // while >= 0, list items deeper than this level belong to a hidden item
        $para = [];
        $flush = static function () use (&$para, &$html): void {
            if ($para !== []) {
                $html .= '<p>' . self::inline(implode(' ', $para)) . '</p>';
                $para = [];
            }
        };
        foreach ($lines as $line) {
            if (preg_match('/^( *)[*-] +(.*)$/', $line, $m) === 1) {
                $flush();
                $level = intdiv(strlen($m[1]), 2) + 1;
                if ($skipBelow >= 0 && $level > $skipBelow) {
                    continue;
                }
                $skipBelow = -1;
                if (self::isTechnical($m[2])) {
                    $skipBelow = $level;
                    continue;
                }
                while ($depth < $level) {
                    $html .= '<ul>';
                    $depth++;
                }
                while ($depth > $level) {
                    $html .= '</li></ul>';
                    $depth--;
                }
                if (str_ends_with($html, '</li>') === false && str_ends_with($html, '<ul>') === false) {
                    $html .= '</li>';
                }
                $html .= '<li>' . self::inline(self::withoutUpgrade($m[2]));
                continue;
            }
            $skipBelow = -1;
            if (trim($line) === '') {
                $flush();
                continue;
            }
            while ($depth > 0) {
                $html .= '</li></ul>';
                $depth--;
            }
            $para[] = trim($line);
        }
        $flush();
        while ($depth > 0) {
            $html .= '</li></ul>';
            $depth--;
        }
        return $html;
    }

    /** Escape, then **bold** and `code`. */
    private static function inline(string $text): string
    {
        $parts = preg_split('/(`[^`]*`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $out = '';
        foreach ($parts as $part) {
            if (strlen($part) >= 2 && $part[0] === '`' && str_ends_with($part, '`')) {
                $out .= '<code>' . htmlspecialchars(substr($part, 1, -1), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code>';
                continue;
            }
            $safe = htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $out .= (string) preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $safe);
        }
        return $out;
    }
}
