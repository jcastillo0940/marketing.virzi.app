<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $form->name }}</title>
    <style>
        body { margin: 0; background: #f4f5f7; color: #20242a; font: 16px/1.55 system-ui, sans-serif; }
        main { max-width: 34rem; margin: 8vh auto; padding: 2rem; background: white; border: 1px solid #dfe3e8; border-radius: 12px; }
        label { display: block; margin: 1rem 0 .35rem; font-weight: 600; }
        input[type=email] { box-sizing: border-box; width: 100%; padding: .75rem; border: 1px solid #aeb6c2; border-radius: 6px; font: inherit; }
        button { margin-top: 1rem; padding: .75rem 1rem; border: 0; border-radius: 6px; background: #9d1b32; color: white; font: inherit; font-weight: 600; cursor: pointer; }
        .notice { padding: 1rem; background: #f7f8fa; border-radius: 6px; }
        .honeypot { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
        .error { color: #a3132b; }
    </style>
</head>
<body>
<main>
    <h1>{{ $form->name }}</h1>
    <p>Elige los boletines que quieres recibir:</p>
    <ul>@foreach ($listNames as $listName)<li>{{ $listName }}</li>@endforeach</ul>
    <p class="notice">{{ $form->privacy_notice }}</p>
    <form method="post" action="{{ route('subscribe.submit', $form->slug) }}">
        @csrf
        <label for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" maxlength="254" autocomplete="email" required value="{{ old('email') }}">
        @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
        <label><input type="checkbox" name="consent" value="1" required {{ old('consent') ? 'checked' : '' }}> Doy mi consentimiento para recibir los boletines indicados.</label>
        @error('consent')<p class="error" role="alert">Confirma tu consentimiento para continuar.</p>@enderror
        <div class="honeypot" aria-hidden="true"><label for="website">No llenar</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
        <button type="submit">Suscribirme</button>
    </form>
    @if ($form->double_opt_in)<p>Te enviaremos un enlace para confirmar tu correo. No recibirás el boletín hasta confirmar.</p>@endif
</main>
</body>
</html>
