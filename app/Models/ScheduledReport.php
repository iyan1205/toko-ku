<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan terjadwal milik seorang pengguna (lihat App\Services\Reports\ScheduledReportService).
 *
 * @property array<string, mixed>|null $filters
 * @property list<string> $recipients
 * @property list<int>|null $branch_ids
 */
class ScheduledReport extends Model
{
    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const FREQUENCIES = ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'];

    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $fillable = [
        'name', 'report', 'filters', 'period', 'frequency', 'day_of_week', 'day_of_month', 'send_time',
        'format', 'recipients', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'recipients' => 'array',
            'branch_ids' => 'array',
            'is_active' => 'boolean',
            'day_of_week' => 'integer',
            'day_of_month' => 'integer',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Aktif dan sudah waktunya dikirim. */
    public function scopeDue(Builder $query, \DateTimeInterface $now): Builder
    {
        return $query->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $now);
    }

    /** "Setiap hari pukul 07:00", "Setiap Senin pukul 07:00", "Setiap tanggal 1 pukul 07:00". */
    public function scheduleLabel(): string
    {
        return match ($this->frequency) {
            'weekly' => 'Setiap '.(self::DAYS[$this->day_of_week] ?? '-'),
            'monthly' => 'Setiap tanggal '.$this->day_of_month,
            default => 'Setiap hari',
        }.' pukul '.$this->send_time;
    }
}
