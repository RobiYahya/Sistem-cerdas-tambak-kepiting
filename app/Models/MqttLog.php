<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MqttLog extends Model
{
    protected $table = 'mqtt_logs';

    protected $fillable = [
        'jerigen_id',
        'topic',
        'direction',
        'qos',
        'payload',
        'mode',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    public function jerigen(): BelongsTo
    {
        return $this->belongsTo(Jerigen::class, 'jerigen_id');
    }
}
