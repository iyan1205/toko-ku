<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan favorit milik pengguna dari report builder.
 *
 * @property array<string, mixed> $definition
 */
class SavedReport extends Model
{
    protected $fillable = ['user_id', 'name', 'source', 'definition'];

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
