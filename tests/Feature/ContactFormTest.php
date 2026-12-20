<?php

use App\Enums\ContactReason;
use App\Models\ContactMessage;
use App\Notifications\ContactMessageReceived;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    config(['mail.contact_inbox' => 'contato@supergestao.test']);
});

function validContact(array $overrides = []): array
{
    return array_merge([
        'name' => 'Maria Souza',
        'phone' => '(11) 98765-4321',
        'email' => 'maria@example.com',
        'reason' => ContactReason::Question->value,
        'message' => 'Gostaria de saber como funciona o controle de estoque por filial.',
    ], $overrides);
}

it('stores a valid contact message and confirms it', function () {
    $this->from(route('site.contato'))
        ->post(route('site.contato.store'), validContact())
        ->assertRedirect(route('site.contato'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $message = ContactMessage::sole();

    expect($message->name)->toBe('Maria Souza')
        ->and($message->reason)->toBe(ContactReason::Question)
        ->and($message->email)->toBe('maria@example.com');

    $this->get(route('site.contato'))->assertSee('Mensagem enviada!');
});

it('e-mails the message to the team inbox, ready to be answered', function () {
    $this->post(route('site.contato.store'), validContact([
        'reason' => ContactReason::Complaint->value,
        'message' => "Primeira linha\n[clique aqui](https://golpe.example) <b>negrito</b>",
    ]))->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(ContactMessageReceived::class, function (ContactMessageReceived $notification, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        expect($channels)->toBe(['mail'])
            ->and($notifiable->routeNotificationFor('mail'))->toBe('contato@supergestao.test')
            ->and($mail->subject)->toBe('Reclamação pelo site: Maria Souza')
            ->and($mail->replyTo)->toBe([['maria@example.com', 'Maria Souza']])
            ->and($html)->toContain('(11) 98765-4321', 'Primeira linha', '[clique aqui](https://golpe.example)', '&lt;b&gt;negrito&lt;/b&gt;');

        return true;
    });
});

it('keeps the message when no inbox is configured', function () {
    config(['mail.contact_inbox' => null]);

    $this->post(route('site.contato.store'), validContact())->assertSessionHasNoErrors()->assertSessionHas('status');

    Notification::assertNothingSent();
    expect(ContactMessage::count())->toBe(1);
});

it('normalizes the name and e-mail before saving', function () {
    $this->post(route('site.contato.store'), validContact([
        'name' => '  Maria Souza  ',
        'email' => ' Maria@Example.COM ',
    ]))->assertSessionHasNoErrors();

    expect(ContactMessage::sole())
        ->name->toBe('Maria Souza')
        ->email->toBe('maria@example.com');
});

it('accepts the contact form posted from the home page', function () {
    $this->from(route('site.index'))
        ->post(route('site.contato.store'), validContact(['reason' => ContactReason::Complaint->value]))
        ->assertRedirect(route('site.contato'));

    expect(ContactMessage::sole()->reason)->toBe(ContactReason::Complaint);
});

it('rejects an invalid contact message', function (array $overrides, string $field) {
    $this->from(route('site.contato'))
        ->post(route('site.contato.store'), validContact($overrides))
        ->assertRedirect(route('site.contato'))
        ->assertSessionHasErrors($field);

    expect(ContactMessage::count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'missing name' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 51)], 'name'],
    'missing phone' => [['phone' => ''], 'phone'],
    'phone with letters' => [['phone' => 'liga pra mim'], 'phone'],
    'invalid e-mail' => [['email' => 'maria@'], 'email'],
    'legacy numeric reason' => [['reason' => '1'], 'reason'],
    'unknown reason' => [['reason' => 'spam'], 'reason'],
    'message too short' => [['message' => 'oi'], 'message'],
    'message too long' => [['message' => str_repeat('a', 2001)], 'message'],
]);

it('shows validation errors in Portuguese and keeps the typed values', function () {
    $this->followingRedirects()
        ->from(route('site.contato'))
        ->post(route('site.contato.store'), validContact(['email' => 'maria@', 'name' => 'Maria Souza']))
        ->assertOk()
        ->assertSee('Informe um e-mail válido.')
        ->assertSee('value="Maria Souza"', escape: false);
});

it('throttles repeated submissions from the same visitor', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('site.contato.store'), validContact())->assertRedirect();
    }

    $this->post(route('site.contato.store'), validContact())->assertTooManyRequests();

    expect(ContactMessage::count())->toBe(5);
});
