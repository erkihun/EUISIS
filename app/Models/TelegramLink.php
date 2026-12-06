<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's Telegram chat with the system's bot (ADR 0060).
 *
 * @property int $id
 * @property int $user_id
 * @property string $chat_id
 * @property string $chat_id_hash
 * @property string|null $telegram_username
 * @property string|null $telegram_name
 * @property bool $notices_enabled
 * @property \Illuminate\Support\Carbon $linked_at
 * @property \Illuminate\Support\Carbon|null $last_notified_at
 */
class TelegramLink extends Model
{
    protected $fillable = [
        'user_id', 'chat_id', 'chat_id_hash', 'telegram_username', 'telegram_name',
        'notices_enabled', 'linked_at', 'last_notified_at',
    ];

    protected $hidden = ['chat_id', 'chat_id_hash'];

    protected function casts(): array
    {
        return [
            'chat_id' => 'encrypted',
            'notices_enabled' => 'boolean',
            'linked_at' => 'datetime',
            'last_notified_at' => 'datetime',
        ];
    }

    public static function hashChatId(string|int $chatId): string
    {
        return hash('sha256', 'telegram-chat:'.$chatId);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
