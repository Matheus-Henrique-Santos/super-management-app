@props(['reasons', 'variant' => 'borda-preta'])

{{ $slot }}

@if (session('status'))
    <div class="alerta-sucesso" role="status">{{ session('status') }}</div>
@endif

<form action="{{ route('site.contato.store') }}" method="post" novalidate>
    @csrf

    <input @invalid('name') name="name" type="text" placeholder="Nome" value="{{ old('name') }}" maxlength="50" class="{{ $variant }}">
    @error('name') <span class="erro-campo" id="{{ \App\Support\FieldError::id('name') }}">{{ $message }}</span> @enderror

    <input @invalid('phone') name="phone" type="tel" placeholder="Telefone" value="{{ old('phone') }}" maxlength="20" class="{{ $variant }}">
    @error('phone') <span class="erro-campo" id="{{ \App\Support\FieldError::id('phone') }}">{{ $message }}</span> @enderror

    <input @invalid('email') name="email" type="email" placeholder="E-mail" value="{{ old('email') }}" maxlength="80" class="{{ $variant }}">
    @error('email') <span class="erro-campo" id="{{ \App\Support\FieldError::id('email') }}">{{ $message }}</span> @enderror

    <select @invalid('reason') name="reason" class="{{ $variant }}">
        <option value="">Qual o motivo do contato?</option>
        @foreach ($reasons as $reason)
            <option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ $reason->label() }}</option>
        @endforeach
    </select>
    @error('reason') <span class="erro-campo" id="{{ \App\Support\FieldError::id('reason') }}">{{ $message }}</span> @enderror

    <textarea @invalid('message') name="message" placeholder="Preencha aqui a sua mensagem" maxlength="2000" class="{{ $variant }}">{{ old('message') }}</textarea>
    @error('message') <span class="erro-campo" id="{{ \App\Support\FieldError::id('message') }}">{{ $message }}</span> @enderror

    <button type="submit" class="{{ $variant }}">ENVIAR</button>
</form>
