<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Nelayan extends Model
{
    protected $table = 'nelayan';

    protected $fillable = [
        'user_id',
        'nama',
        'no_hp',
        'telegram_chat_id',
        'lokasi',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jerigens(): HasMany
    {
        return $this->hasMany(Jerigen::class, 'nelayan_id');
    }
}
