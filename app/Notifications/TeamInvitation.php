<?php

namespace App\Notifications;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Carries plain values instead of the Invitation model: the queue worker has no
 * tenant in context, so a tenant-scoped model could not be re-hydrated there.
 */
class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $acceptUrl,
        public readonly string $companyName,
        public readonly string $inviterName,
        public readonly string $roleLabel,
        public readonly CarbonImmutable $expiresAt,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Convite para a equipe {$this->companyName} no Super Gestão")
            ->greeting('Olá!')
            ->line("{$this->inviterName} convidou você para a equipe {$this->companyName} como {$this->roleLabel}.")
            ->action('Aceitar convite', $this->acceptUrl)
            ->line('O link vale até '.LocalTime::dateTime($this->expiresAt).' e só pode ser usado uma vez.')
            ->line('Se você não esperava este convite, ignore este e-mail.');
    }
}
