<?php

namespace App\Models;

use App\Services\AttachmentTypes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'entry_id',
        'path',
        'original_name',
        'mime',
        'size',
        'kind',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function isImage(): bool
    {
        return $this->kind === 'image';
    }

    public function badge(): string
    {
        return AttachmentTypes::badge($this->original_name);
    }

    public function sizeLabel(): string
    {
        $bytes = (int) $this->size;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = 0;

        while (abs($bytes) >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        $value = $unit === 0 ? (string) (int) $bytes : number_format($bytes, 1, '.', '');

        return $value.' '.$units[$unit];
    }

    public function markdown(string $url): string
    {
        return $this->isImage()
            ? '!['.$this->original_name.']('.$url.')'
            : '['.$this->original_name.']('.$url.')';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
