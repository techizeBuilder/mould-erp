<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One WhatsApp message, received or sent. */
class WaMessage extends Model
{
    public const MEDIA_TYPES = ['image', 'document', 'audio', 'video', 'sticker'];

    /** Order of outgoing statuses: a late "delivered" must not overwrite "read". */
    public const STATUS_RANK = ['sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

    protected $fillable = [
        'wa_contact_id', 'direction', 'wamid', 'type', 'body', 'media_id', 'media_path', 'media_mime', 'file_name',
        'template_name', 'reply_to', 'status', 'error', 'sent_by', 'message_at',
    ];

    protected function casts(): array
    {
        return ['message_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WaContact::class, 'wa_contact_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isIncoming(): bool
    {
        return $this->direction === 'in';
    }

    public function hasMedia(): bool
    {
        return in_array($this->type, self::MEDIA_TYPES, true) && ($this->media_id || $this->media_path);
    }

    /** Short text for the chat list. */
    public function preview(): string
    {
        $label = match ($this->type) {
            'image' => '📷 Photo', 'video' => '🎥 Video', 'audio' => '🎤 Audio', 'document' => '📄 '.($this->file_name ?: 'Document'),
            'sticker' => 'Sticker', 'location' => '📍 Location', 'template' => '📋 '.($this->template_name ?? 'Template'), default => '',
        };
        $text = trim(($label && $this->body ? $label.': ' : $label).($this->body ?? ''));

        return mb_strimwidth($text !== '' ? $text : 'Message', 0, 180, '…');
    }
}
