<?php

namespace App\Portal\Support;

use App\Models\Setting;

/**
 * V5.2: Support Center configuration (WAFA Admin → Client portal → Support settings): ticket categories, the status
 * workflow and priorities. Defaults below apply until WAFA saves its own. Labels are bilingual; keys never change once
 * tickets use them (a category or status can be deactivated instead of deleted).
 */
class SupportDesk
{
    public const SETTINGS = 'portal_support';

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /** key => [en, ar, active] */
    public const DEFAULT_CATEGORIES = [
        'portal_access' => ['Portal access & accounts', 'الدخول إلى البوابة والحسابات', true],
        'data_reports' => ['Data & reports', 'البيانات والتقارير', true],
        'membership' => ['Membership & coverage', 'العضوية والتغطية', true],
        'claims_approvals' => ['Claims & approvals', 'المطالبات والموافقات', true],
        'documents' => ['Documents & certificates', 'المستندات والشهادات', true],
        'general' => ['General inquiry', 'استفسار عام', true],
    ];

    /** key => [en, ar, closed, client_action (awaiting the client)] — in workflow order. */
    public const DEFAULT_STATUSES = [
        'new' => ['New', 'جديدة', false, false],
        'open' => ['Open', 'مفتوحة', false, false],
        'in_progress' => ['In progress', 'قيد المعالجة', false, false],
        'awaiting_client' => ['Awaiting your reply', 'بانتظار ردك', false, true],
        'resolved' => ['Resolved', 'تم الحل', true, false],
        'closed' => ['Closed', 'مغلقة', true, false],
    ];

    public static function settings(): array
    {
        return Setting::group(self::SETTINGS);
    }

    /** @return array<string, array{en:string, ar:string, active:bool}> */
    public static function categories(bool $activeOnly = false): array
    {
        $rows = self::settings()['categories'] ?? null;
        $out = [];
        if (is_array($rows) && $rows) {
            foreach ($rows as $r) {
                $k = self::key($r['key'] ?? '');
                if ($k !== '') {
                    $out[$k] = ['en' => (string) ($r['en'] ?? $k), 'ar' => (string) (($r['ar'] ?? '') ?: ($r['en'] ?? $k)), 'active' => (bool) ($r['active'] ?? true)];
                }
            }
        } else {
            foreach (self::DEFAULT_CATEGORIES as $k => [$en, $ar, $active]) {
                $out[$k] = ['en' => $en, 'ar' => $ar, 'active' => $active];
            }
        }

        return $activeOnly ? array_filter($out, fn ($c) => $c['active']) : $out;
    }

    /** @return array<string, array{en:string, ar:string, closed:bool, client_action:bool}> */
    public static function statuses(): array
    {
        $def = fn ($k) => array_combine(['en', 'ar', 'closed', 'client_action'], self::DEFAULT_STATUSES[$k]);
        $rows = self::settings()['statuses'] ?? null;
        if (! is_array($rows) || ! $rows) {
            return array_map(fn ($k) => $def($k), array_combine(array_keys(self::DEFAULT_STATUSES), array_keys(self::DEFAULT_STATUSES)));
        }
        $out = [];
        foreach ($rows as $r) {
            $k = self::key($r['key'] ?? '');
            if ($k !== '') {
                $out[$k] = ['en' => (string) ($r['en'] ?? $k), 'ar' => (string) (($r['ar'] ?? '') ?: ($r['en'] ?? $k)),
                    'closed' => (bool) ($r['closed'] ?? false), 'client_action' => (bool) ($r['client_action'] ?? false)];
            }
        }

        // The opening status and a closed status always exist, whatever WAFA configures.
        return (isset($out['new']) ? [] : ['new' => $def('new')]) + $out + (isset($out['closed']) ? [] : ['closed' => $def('closed')]);
    }

    /** Whether clients may choose a priority when opening a ticket (else "normal"). */
    public static function clientPriority(): bool
    {
        return (bool) (self::settings()['client_priority'] ?? true);
    }

    public static function isClosed(string $status): bool
    {
        return (bool) (self::statuses()[$status]['closed'] ?? false);
    }

    /** The first status of the workflow that waits on the client (used by "request more information"). */
    public static function awaitingStatus(): string
    {
        foreach (self::statuses() as $k => $s) {
            if ($s['client_action'] && ! $s['closed']) {
                return $k;
            }
        }

        return 'open';
    }

    /** Status a ticket returns to when the client replies or it is reopened. */
    public static function activeStatus(): string
    {
        return isset(self::statuses()['open']) ? 'open' : 'new';
    }

    public static function statusLabel(string $status, ?string $locale = null): string
    {
        $s = self::statuses()[$status] ?? null;

        return $s ? $s[($locale ?? app()->getLocale()) === 'ar' ? 'ar' : 'en'] : $status;
    }

    public static function categoryLabel(string $category, ?string $locale = null): string
    {
        $c = self::categories()[$category] ?? null;

        return $c ? $c[($locale ?? app()->getLocale()) === 'ar' ? 'ar' : 'en'] : $category;
    }

    public static function key(string $v): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($v)), '_');
    }
}
