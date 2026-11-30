<?php

namespace App\Services\Dashboard;

use App\Models\DashboardLayout;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Susunan widget dashboard per pengguna. Bawaannya mengikuti peran (config/dashboard.php → roles);
 * pengguna bisa memilih dan mengurutkan sendiri widget yang boleh ia lihat, lalu mengembalikannya.
 */
class DashboardLayoutService
{
    /**
     * Widget yang boleh dilihat pengguna, urut seperti di config.
     *
     * @return Collection<string, array{key: string, label: string, description: string, group: string, size: string}>
     */
    public function available(User $user): Collection
    {
        return collect(config('dashboard.widgets'))
            ->filter(fn (array $widget) => $widget['permission'] === null || $user->canAny($widget['permission']))
            ->map(fn (array $widget, string $key) => ['key' => $key] + array_intersect_key($widget, array_flip(['label', 'description', 'group', 'size'])));
    }

    /** @return list<string> susunan bawaan peran (widget yang tidak boleh dilihat dilewati) */
    public function defaultFor(User $user): array
    {
        $available = $this->available($user);
        $preset = null;
        foreach ($user->getRoleNames() as $role) {
            $preset ??= config("dashboard.roles.{$role}");
        }

        if ($preset === null) {
            return $available->keys()->all();
        }

        return array_values(array_filter($preset, fn (string $key) => $available->has($key)));
    }

    /** @return list<string> widget yang tampil untuk pengguna ini, urut tampil */
    public function layout(User $user): array
    {
        $saved = DashboardLayout::query()->where('user_id', $user->getKey())->value('widgets');

        if (! is_array($saved)) {
            return $this->defaultFor($user);
        }

        // Hak akses bisa berubah sesudah disimpan: widget yang tidak boleh dilihat lagi dilewati.
        $available = $this->available($user);

        return array_values(array_filter($saved, fn ($key) => is_string($key) && $available->has($key)));
    }

    public function isCustomized(User $user): bool
    {
        return DashboardLayout::query()->where('user_id', $user->getKey())->exists();
    }

    /** @param list<string> $keys widget yang dipilih, urut tampil */
    public function save(User $user, array $keys): void
    {
        $available = $this->available($user);
        $keys = array_values(array_unique($keys));
        $unknown = array_diff($keys, $available->keys()->all());

        if ($unknown !== []) {
            throw ValidationException::withMessages(['widgets' => 'Ada widget yang tidak dikenal atau tidak boleh Anda lihat.']);
        }

        DashboardLayout::query()->updateOrCreate(['user_id' => $user->getKey()], ['widgets' => $keys]);
    }

    public function reset(User $user): void
    {
        DashboardLayout::query()->where('user_id', $user->getKey())->delete();
    }
}
