<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner of the account, who may not be the one who changed the password.
 */
class PasswordChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $revokedApiTokens = 0)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Sua senha do Super Gestão foi alterada')
            ->greeting("Olá, {$notifiable->name}!")
            ->line('A senha da sua conta acabou de ser trocada. Os outros aparelhos em que você tinha entrado foram desconectados.')
            ->line('Não foi você? Crie outra senha agora.')
            ->action('Criar outra senha', route('password.request'));

        if ($this->revokedApiTokens > 0) {
            return $mail->line($this->revokedApiTokens === 1
                ? 'O token de API que você tinha emitido foi revogado junto com a senha: a integração que o usava para até receber um novo, em Equipe, Tokens de API.'
                : "Os {$this->revokedApiTokens} tokens de API que você tinha emitido foram revogados junto com a senha: as integrações que os usavam param até receberem novos, em Equipe, Tokens de API.");
        }

        return $notifiable->role->canManageTeam()
            ? $mail->line('Os tokens de API da empresa continuam valendo. Se não foi você, confira também os que estão em Equipe, Tokens de API.')
            : $mail;
    }
}
