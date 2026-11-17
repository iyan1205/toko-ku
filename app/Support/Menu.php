<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Menu sidebar dari config/menu.php (grup -> menu -> submenu).
 *
 * Sebuah item tampil bila: statusnya bukan hidden, pengguna punya salah satu izinnya,
 * dan (untuk item enabled) route-nya terdaftar. Menu induk tampil bila minimal satu
 * submenunya tampil. Item coming_soon diarahkan ke halaman "Segera Hadir".
 */
final class Menu
{
    /**
     * Hasil per request: izin pengguna dan pohon menunya (sidebar + pintasan dashboard memakai yang sama).
     * Pengecekan izin satu per satu lewat Gate ~0,3 ms × ±100 item; dengan himpunan nama izin cukup sekali.
     *
     * @var \WeakMap<Request, array<string, mixed>>|null
     */
    private static ?\WeakMap $memo = null;

    public const ENABLED = 'enabled';

    public const COMING_SOON = 'coming_soon';

    public const HIDDEN = 'hidden';

    /**
     * Menu yang boleh dilihat pengguna, lengkap dengan url, status efektif, dan penanda aktif.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public static function tree(?User $user): array
    {
        return self::remember($user, 'tree', fn () => self::build($user));
    }

    /** @return list<array{label: string, items: list<array<string, mixed>>}> */
    private static function build(?User $user): array
    {
        $names = $user !== null ? self::permissionNames($user) : [];
        $groups = [];

        foreach (config('menu', []) as $group) {
            $items = [];

            foreach ($group['items'] ?? [] as $item) {
                if ($resolved = self::resolve($item, $user, $names, self::ENABLED)) {
                    $items[] = $resolved;
                }
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * Semua halaman aktif (enabled) yang boleh dibuka pengguna, sebagai daftar datar
     * dengan ikon menu induknya. Dipakai untuk pintasan di dashboard.
     *
     * @return Collection<int, array{key: string, label: string, url: string, icon: ?string, parent: ?string}>
     */
    public static function links(?User $user): Collection
    {
        return collect(self::tree($user))
            ->flatMap(fn (array $group) => $group['items'])
            ->flatMap(fn (array $item) => isset($item['children'])
                ? collect($item['children'])->map(fn (array $child) => [...$child, 'icon' => $item['icon'] ?? null, 'parent' => $item['label']])
                : [[...$item, 'parent' => null]])
            ->where('status', self::ENABLED)
            ->map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'url' => $item['url'],
                'icon' => $item['icon'] ?? null,
                'parent' => $item['parent'],
            ])
            ->values();
    }

    /**
     * Menu yang sedang aktif di hasil tree(): item (halaman) dan induknya, untuk breadcrumb
     * dan deskripsi halaman. Null bila halaman saat ini tidak ada di menu.
     *
     * @param  list<array{label: string, items: list<array<string, mixed>>}>  $tree
     * @return array{item: array<string, mixed>, parent: ?array<string, mixed>}|null
     */
    public static function current(array $tree): ?array
    {
        foreach ($tree as $group) {
            foreach ($group['items'] as $item) {
                foreach ($item['children'] ?? [] as $child) {
                    if ($child['is_active']) {
                        return ['item' => $child, 'parent' => $item];
                    }
                }

                if (! isset($item['children']) && $item['is_active']) {
                    return ['item' => $item, 'parent' => null];
                }
            }
        }

        return null;
    }

    /**
     * Cari item berdasarkan key di config (tanpa memeriksa izin), beserta induk dan status efektifnya.
     *
     * @return array{item: array<string, mixed>, parent: ?array<string, mixed>, status: string}|null
     */
    public static function find(string $key): ?array
    {
        foreach (config('menu', []) as $group) {
            foreach ($group['items'] ?? [] as $item) {
                if (($item['key'] ?? null) === $key) {
                    return ['item' => $item, 'parent' => null, 'status' => $item['status'] ?? self::ENABLED];
                }

                foreach ($item['children'] ?? [] as $child) {
                    if (($child['key'] ?? null) === $key) {
                        $parentStatus = $item['status'] ?? self::ENABLED;

                        return [
                            'item' => $child,
                            'parent' => $item,
                            'status' => $parentStatus === self::ENABLED ? ($child['status'] ?? self::ENABLED) : $parentStatus,
                        ];
                    }
                }
            }
        }

        return null;
    }

    /** @param  string|list<string>|null  $permission  null = semua pengguna login; array = salah satu cukup */
    public static function allows(string|array|null $permission, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($permission === null) {
            return true;
        }

        return self::permits($permission, self::permissionNames($user));
    }

    /**
     * @param  string|list<string>|null  $permission
     * @param  array<string, true>|null  $names  null = Super Admin
     */
    private static function permits(string|array|null $permission, ?array $names): bool
    {
        return $permission === null || $names === null || array_intersect_key(array_flip((array) $permission), $names) !== [];
    }

    /**
     * Nama izin pengguna sebagai kunci array (null = Super Admin, semua boleh; sama dengan Gate::before).
     *
     * @return array<string, true>|null
     */
    private static function permissionNames(User $user): ?array
    {
        return self::remember($user, 'permissions', function () use ($user) {
            if ($user->isSuperAdmin()) {
                return null;
            }

            // Sama dengan getAllPermissions(), tetapi hanya nama (tanpa memuat ratusan model Permission).
            $tables = config('permission.table_names');
            $viaRoles = DB::table($tables['permissions'].' as p')
                ->join($tables['role_has_permissions'].' as rp', 'rp.'.(config('permission.column_names.permission_pivot_key') ?? 'permission_id'), '=', 'p.id')
                ->whereIn('rp.'.(config('permission.column_names.role_pivot_key') ?? 'role_id'), $user->roles->modelKeys() ?: [0])
                ->pluck('p.name');

            return array_fill_keys([...$viaRoles->all(), ...$user->permissions->pluck('name')->all()], true);
        });
    }

    /**
     * Simpan hasil untuk request ini. Kunci memuat identitas relasi roles/permissions pengguna, jadi
     * perubahan peran (yang memuat ulang relasinya) langsung terbaca. Perintah console di luar
     * pengujian (queue worker berjalan lama dengan satu Request) tidak memakai simpanan ini.
     */
    private static function remember(?User $user, string $what, \Closure $compute): mixed
    {
        if ($user === null || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return $compute();
        }

        $request = request();
        $key = $what.':'.$user->getKey().':'.spl_object_id($user->roles).':'.spl_object_id($user->permissions);
        self::$memo ??= new \WeakMap;
        $bag = self::$memo[$request] ?? [];

        if (! array_key_exists($key, $bag)) {
            $bag[$key] = $compute();
            self::$memo[$request] = $bag;
        }

        return $bag[$key];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, true>|null  $names  izin pengguna (null = Super Admin)
     * @return array<string, mixed>|null
     */
    private static function resolve(array $item, ?User $user, ?array $names, string $parentStatus): ?array
    {
        $status = $parentStatus === self::ENABLED ? ($item['status'] ?? self::ENABLED) : $parentStatus;

        if ($status === self::HIDDEN || $user === null || ! self::permits($item['permission'] ?? null, $names)) {
            return null;
        }

        if (isset($item['children'])) {
            $children = array_values(array_filter(array_map(
                fn (array $child) => self::resolve($child, $user, $names, $status),
                $item['children'],
            )));

            if ($children === []) {
                return null;
            }

            $allComingSoon = collect($children)->every(fn (array $child) => $child['status'] === self::COMING_SOON);

            return [
                ...$item,
                'children' => $children,
                'status' => $allComingSoon ? self::COMING_SOON : self::ENABLED,
                'url' => null,
                'is_active' => collect($children)->contains('is_active', true),
            ];
        }

        if ($status === self::COMING_SOON) {
            return [
                ...$item,
                'status' => $status,
                'url' => route('coming-soon', $item['key']),
                'is_active' => request()->routeIs('coming-soon') && request()->route('key') === $item['key'],
            ];
        }

        if (! Route::has($item['route'] ?? '')) {
            return null;
        }

        return [
            ...$item,
            'status' => $status,
            'url' => route($item['route']),
            'is_active' => request()->routeIs(...(array) ($item['active'] ?? $item['route'])),
            'is_index' => request()->routeIs($item['route']),
        ];
    }
}
