<?php

namespace App\Models;

use App\Jobs\SendWhatsAppNotification;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WhatsAppDelivery extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_deliveries';

    protected $guarded = ['id'];

    protected $hidden = ['message', 'phone'];

    protected $casts = [
        'attempts' => 'integer',
        'last_attempt_at' => 'datetime',
        'accepted_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function henkaten()
    {
        return $this->belongsTo(Henkaten::class);
    }

    public static function enqueue(Henkaten $incident, string $kind, string $message, string $phone): self
    {
        $delivery = static::create([
            'henkaten_id' => $incident->id, 'kind' => $kind,
            'message' => $message, 'phone' => $phone, 'status' => 'queued',
        ]);
        SendWhatsAppNotification::dispatch($message, $phone, $delivery->id)->afterCommit();

        return $delivery;
    }
}
