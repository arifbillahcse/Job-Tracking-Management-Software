<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use Throwable;

/**
 * The Notice Board (v1.73.0, assumption CT1). Notices are shown on the dashboard to everyone who may see it; an Urgent notice is
 * also a banner at the top of every page until that person presses "Got it". People with notices.manage write, edit, archive and
 * restore them. A notice is live while it is not archived and its "Show until" date (if any) has not passed. Nothing is deleted.
 */
final class NoticeService
{
    public const PRIORITIES = ['info' => 'Info', 'important' => 'Important', 'urgent' => 'Urgent'];
    public const TITLE_MAX = 150;
    public const MESSAGE_MAX = 2000;
    public const VIEWS = ['live' => 'Live', 'expired' => 'Expired', 'archived' => 'Archived'];

    /** pinned first, then urgent, important, info; newest first */
    private const ORDER = "n.pinned DESC, CASE n.priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END ASC, n.created_at DESC, n.id DESC";
    private const SELECT = 'SELECT n.*, cu.name AS created_by_name, uu.name AS updated_by_name FROM notices n LEFT JOIN users cu ON cu.id = n.created_by LEFT JOIN users uu ON uu.id = n.updated_by';

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne(self::SELECT . ' WHERE n.id = ?', [$id]);
    }

    /** @return array<int,array<string,mixed>> the live notices, for the dashboard */
    public static function live(): array
    {
        return Database::fetchAll(self::SELECT . ' WHERE n.archived_at IS NULL AND (n.show_until IS NULL OR n.show_until >= ?) ORDER BY ' . self::ORDER, [Clock::today()]);
    }

    /** @return array<int,array<string,mixed>> one tab of the Notices page */
    public static function list(string $view): array
    {
        $today = Clock::today();
        [$where, $params] = match ($view) {
            'expired' => ['n.archived_at IS NULL AND n.show_until IS NOT NULL AND n.show_until < ?', [$today]],
            'archived' => ['n.archived_at IS NOT NULL', []],
            default => ['n.archived_at IS NULL AND (n.show_until IS NULL OR n.show_until >= ?)', [$today]],
        };
        return Database::fetchAll(self::SELECT . ' WHERE ' . $where . ' ORDER BY ' . self::ORDER . ' LIMIT 500', $params);
    }

    /** @return array<string,int> how many notices each tab has */
    public static function counts(): array
    {
        $today = Clock::today();
        return [
            'live' => (int) Database::fetchValue('SELECT COUNT(*) FROM notices WHERE archived_at IS NULL AND (show_until IS NULL OR show_until >= ?)', [$today]),
            'expired' => (int) Database::fetchValue('SELECT COUNT(*) FROM notices WHERE archived_at IS NULL AND show_until IS NOT NULL AND show_until < ?', [$today]),
            'archived' => (int) Database::fetchValue('SELECT COUNT(*) FROM notices WHERE archived_at IS NOT NULL'),
        ];
    }

    /**
     * Live urgent notices this person has not pressed "Got it" on: the banner on every page. Never breaks a page
     * (for example in the minutes between "git pull" and "php cli/migrate.php", before the table exists).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function bannerFor(?int $userId): array
    {
        if ($userId === null) {
            return [];
        }
        try {
            return Database::fetchAll(
                "SELECT n.id, n.title, n.message FROM notices n WHERE n.priority = 'urgent' AND n.archived_at IS NULL AND (n.show_until IS NULL OR n.show_until >= ?)
                 AND NOT EXISTS (SELECT 1 FROM notice_dismissals d WHERE d.notice_id = n.id AND d.user_id = ?) ORDER BY " . self::ORDER . ' LIMIT 5',
                [Clock::today(), $userId]
            );
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Create (id null) or update a notice.
     *
     * @param array<string,mixed> $input title, message, priority, show_until, pinned
     * @return array{ok:bool,errors:array<string,array<int,string>>,id?:int}
     */
    public static function save(?int $id, array $input): array
    {
        $before = $id === null ? null : self::find($id);
        if ($id !== null && $before === null) {
            return ['ok' => false, 'errors' => ['notice' => ['not_found']]];
        }
        [$values, $errors] = self::clean($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }
        $now = gmdate('Y-m-d H:i:s');
        if ($before === null) {
            $newId = Database::insert(
                'INSERT INTO notices (title, message, priority, pinned, show_until, created_by, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$values['title'], $values['message'], $values['priority'], $values['pinned'], $values['show_until'], Auth::id(), Auth::id(), $now, $now]
            );
            AuditService::record('notice_created', 'notice', $newId, null, $values);
            return ['ok' => true, 'errors' => [], 'id' => $newId];
        }
        $old = array_intersect_key($before, $values);
        if (self::same($old, $values)) {
            return ['ok' => true, 'errors' => [], 'id' => $id];
        }
        Database::execute(
            'UPDATE notices SET title = ?, message = ?, priority = ?, pinned = ?, show_until = ?, updated_by = ?, updated_at = ? WHERE id = ?',
            [$values['title'], $values['message'], $values['priority'], $values['pinned'], $values['show_until'], Auth::id(), $now, $id]
        );
        if ($values['priority'] === 'urgent' && ($before['priority'] !== 'urgent' || $values['title'] !== $before['title'] || $values['message'] !== ($before['message'] ?? null))) {
            // made urgent, or its words changed: show the banner to everyone again
            Database::execute('DELETE FROM notice_dismissals WHERE notice_id = ?', [$id]);
        }
        AuditService::record('notice_updated', 'notice', $id, $old, $values);
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    public static function archive(int $id): bool
    {
        $n = self::find($id);
        if ($n === null || $n['archived_at'] !== null) {
            return false;
        }
        Database::execute('UPDATE notices SET archived_at = ?, updated_by = ?, updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), Auth::id(), gmdate('Y-m-d H:i:s'), $id]);
        AuditService::record('notice_archived', 'notice', $id, ['title' => $n['title']], null);
        return true;
    }

    public static function restore(int $id): bool
    {
        $n = self::find($id);
        if ($n === null || $n['archived_at'] === null) {
            return false;
        }
        Database::execute('UPDATE notices SET archived_at = NULL, updated_by = ?, updated_at = ? WHERE id = ?', [Auth::id(), gmdate('Y-m-d H:i:s'), $id]);
        AuditService::record('notice_restored', 'notice', $id, null, ['title' => $n['title']]);
        return true;
    }

    /** "Got it" on an urgent banner: hides it for this person only. */
    public static function dismiss(int $id, int $userId): bool
    {
        $n = self::find($id);
        if ($n === null) {
            return false;
        }
        if (Database::fetchValue('SELECT 1 FROM notice_dismissals WHERE notice_id = ? AND user_id = ?', [$id, $userId]) === null) {
            Database::execute('INSERT INTO notice_dismissals (notice_id, user_id, dismissed_at) VALUES (?, ?, ?)', [$id, $userId, gmdate('Y-m-d H:i:s')]);
        }
        return true;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{0:array<string,mixed>,1:array<string,array<int,string>>}
     */
    private static function clean(array $input): array
    {
        $text = static fn (mixed $v): string => trim(str_replace(["\r\n", "\r"], "\n", (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_scalar($v) ? (string) $v : '')));
        $title = (string) preg_replace('/\s+/u', ' ', $text($input['title'] ?? ''));
        $message = $text($input['message'] ?? '');
        $priority = (string) ($input['priority'] ?? 'info');
        $until = trim((string) ($input['show_until'] ?? ''));
        $errors = [];
        if ($title === '') {
            $errors['title'][] = 'Title is required.';
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $errors['title'][] = 'Title may not be longer than ' . self::TITLE_MAX . ' characters.';
        }
        if (mb_strlen($message) > self::MESSAGE_MAX) {
            $errors['message'][] = 'Message may not be longer than ' . self::MESSAGE_MAX . ' characters.';
        }
        if (!isset(self::PRIORITIES[$priority])) {
            $errors['priority'][] = 'Choose Info, Important or Urgent.';
        }
        if ($until !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
            if ($d === false || $d->format('Y-m-d') !== $until) {
                $errors['show_until'][] = 'Show until must be a valid date.';
            }
        }
        return [[
            'title' => $title,
            'message' => $message === '' ? null : $message,
            'priority' => $priority,
            'pinned' => !empty($input['pinned']) ? 1 : 0,
            'show_until' => $until === '' ? null : $until,
        ], $errors];
    }

    /** @param array<string,mixed> $a  @param array<string,mixed> $b */
    private static function same(array $a, array $b): bool
    {
        foreach ($b as $k => $v) {
            if ((string) ($a[$k] ?? '') !== (string) ($v ?? '')) {
                return false;
            }
        }
        return true;
    }
}
