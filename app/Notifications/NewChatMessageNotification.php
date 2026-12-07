<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewChatMessageNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Conversation $conversation,
        private readonly User $sender,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'chat_message',
            'conversation_id' => $this->conversation->id,
            'product_name' => $this->conversation->product?->name ?? 'produk',
            'sender_name' => $this->sender->name,
            'message' => 'Pesan baru dari '.$this->sender->name.'.',
        ];
    }
}
