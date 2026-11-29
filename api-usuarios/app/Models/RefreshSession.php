<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RefreshSession extends Model
{
    use HasUuids;

    protected $table = 'sesiones_refresh';

    public $timestamps = false;

    protected $fillable = [
        'familia_id',
        'usuario_id',
        'token_hash',
        'expira_en',
        'usado_en',
        'revocado_en',
        'creado_en',
    ];

    protected $hidden = [
        'token_hash',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    protected function casts(): array
    {
        return [
            'expira_en' => 'immutable_datetime',
            'usado_en' => 'immutable_datetime',
            'revocado_en' => 'immutable_datetime',
            'creado_en' => 'immutable_datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
