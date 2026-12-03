<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Daily alert to owners and managers. Carries plain values (like TeamInvitation):
 * the queue worker has no tenant in context to re-hydrate scoped models.
 */
class ReorderSuggestionsReady extends Notification implements ShouldQueue
{
    use Queueable;

    /** Lines listed in the e-mail; the rest is on the replenishment screen. */
    public const PREVIEW_LINES = 10;

    /**
     * @param  list<string>  $lines  "MATRIZ · CX-40 Caixa 40x30: saldo 30, mínimo 50, sugerido 170"
     */
    public function __construct(
        public readonly string $companyName,
        public readonly int $total,
        public readonly array $lines,
        public readonly string $url,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("{$this->total} ".($this->total === 1 ? 'item precisa' : 'itens precisam')." de reposição — {$this->companyName}")
            ->greeting('Olá!')
            ->line("Estes produtos estão abaixo do estoque mínimo em {$this->companyName}, já descontado o que está a caminho em pedidos abertos:");

        foreach ($this->lines as $line) {
            $message->line("- {$line}");
        }

        if ($this->total > count($this->lines)) {
            $message->line('… e mais '.($this->total - count($this->lines)).'.');
        }

        return $message
            ->action('Ver reposição e gerar pedidos', $this->url)
            ->line('Os pedidos são criados como rascunho: revise antes de enviar ao fornecedor.');
    }
}
