<?php

namespace App\Support;

/**
 * Helpers around config/modules.php.
 */
class Modules
{
    /** Sidebar / permission-matrix headings for grouped modules. */
    public const GROUPS = [
        'masters' => ['label' => 'Masters', 'icon' => 'database'],
        'sales' => ['label' => 'Sales & CRM', 'icon' => 'cart'],
        'orders' => ['label' => 'Order Management', 'icon' => 'document'],
        'accounts' => ['label' => 'Accounts', 'icon' => 'calculator'],
        'documents' => ['label' => 'Bills & Documents', 'icon' => 'document'],
        'hr' => ['label' => 'HR & Payroll', 'icon' => 'users'],
    ];

    /**
     * Sidebar sections, top to bottom, in the order the business works: win the customer, make the goods,
     * keep the books, pay the people, then the setup screens. An item is a module key, or "group:<key>" for
     * an expandable group. A module not placed here still shows, under "More", so new modules never vanish.
     */
    public const NAV = [
        'Sales' => ['group:sales', 'group:orders', 'pos', 'whatsapp_chat'],
        'Factory' => ['production', 'quality', 'packaging', 'inventory', 'purchase', 'gate_pass'],
        'Finance' => ['group:accounts', 'group:documents', 'bill_upload'],
        'People' => ['group:hr'],
        'Setup' => ['group:masters', 'reports'],
    ];

    /**
     * The modules a user can see, laid out as sidebar sections.
     *
     * @return array<string, array<int, array{type: 'group'|'module', key: string, group?: array, modules?: array, module?: array}>>
     */
    public static function sections(array $visible): array
    {
        $grouped = static::grouped($visible);
        $placed = [];
        $sections = [];

        foreach (self::NAV as $label => $items) {
            foreach ($items as $item) {
                if (str_starts_with($item, 'group:')) {
                    $key = substr($item, 6);
                    $placed["group:$key"] = true;
                    if (! empty($grouped[$key])) {
                        $sections[$label][] = ['type' => 'group', 'key' => $key, 'group' => self::GROUPS[$key], 'modules' => $grouped[$key]];
                    }
                } else {
                    $placed[$item] = true;
                    if (isset($visible[$item])) {
                        $sections[$label][] = ['type' => 'module', 'key' => $item, 'module' => $visible[$item]];
                    }
                }
            }
        }

        foreach ($grouped as $groupKey => $modules) {
            if ($groupKey !== '' && ! isset($placed["group:$groupKey"])) {
                $sections['More'][] = ['type' => 'group', 'key' => $groupKey, 'group' => self::GROUPS[$groupKey] ?? ['label' => ucfirst($groupKey), 'icon' => 'cube'], 'modules' => $modules];
            }
        }
        foreach ($grouped[''] ?? [] as $key => $module) {
            if (! isset($placed[$key])) {
                $sections['More'][] = ['type' => 'module', 'key' => $key, 'module' => $module];
            }
        }

        return $sections;
    }

    /** A count shown next to a module in the sidebar (e.g. unread WhatsApp chats), or 0. */
    public static function badge(string $key): int
    {
        return match ($key) {
            'whatsapp_chat' => WhatsAppChat::unreadTotal(),
            default => 0,
        };
    }

    public static function url(string $key): string
    {
        $route = config("modules.$key.route");

        return $route ? route($route) : route('modules.show', $key);
    }

    /** The module the current request belongs to, for highlighting the sidebar. */
    public static function isActive(string $key): bool
    {
        $route = config("modules.$key.route");

        return $route
            ? request()->routeIs(preg_replace('/\.index$/', '.*', $route))
            : request()->is('modules/'.$key);
    }

    /**
     * Split modules into [groupKey => modules] with ungrouped ones under '',
     * keeping config order.
     */
    public static function grouped(array $modules): array
    {
        $grouped = [];
        foreach ($modules as $key => $module) {
            $grouped[$module['group'] ?? ''][$key] = $module;
        }

        return $grouped;
    }
}
