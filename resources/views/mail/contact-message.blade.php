{{-- Plain Blade, not the Markdown mail layout: what a visitor types must not become links or formatting. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $contact->reason->label() }} pelo site</title>
</head>
<body style="font-family: Arial, sans-serif; color: #222; line-height: 1.5;">
    <p>Nova mensagem pelo formulário de contato do site, em {{ \App\Support\LocalTime::dateTime($contact->created_at) }}.</p>
    <p>
        <strong>Motivo:</strong> {{ $contact->reason->label() }}<br>
        <strong>Nome:</strong> {{ $contact->name }}<br>
        <strong>E-mail:</strong> {{ $contact->email }}<br>
        <strong>Telefone:</strong> {{ $contact->phone }}
    </p>
    <p style="white-space: pre-line; border-left: 3px solid #999; padding-left: 12px;">{{ $contact->message }}</p>
    <p>Responda a este e-mail para falar direto com {{ $contact->name }}. O site promete resposta em até 48 horas.</p>
</body>
</html>
