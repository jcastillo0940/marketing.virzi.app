<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Preferencias de correo</title></head>
<body style="font:16px/1.5 system-ui,sans-serif;max-width:38rem;margin:8vh auto;padding:2rem;color:#20242a">
    <h1>Preferencias de correo</h1>
    <p>Selecciona los boletines que quieres conservar. Este enlace solo puede quitar suscripciones; usa el formulario público correspondiente para solicitar temas nuevos.</p>
    <form method="post" action="{{ route('preferences.update', $token) }}">
        @csrf
        <fieldset>
            <legend>Boletines activos</legend>
            @forelse ($subscriptions as $subscription)
                <label style="display:block;margin:1rem 0"><input type="checkbox" name="list_ids[]" value="{{ $subscription->id }}" checked> {{ $subscription->name }}</label>
            @empty
                <p>No hay suscripciones activas asociadas a este enlace.</p>
            @endforelse
        </fieldset>
        <button type="submit">Guardar preferencias</button>
    </form>
    <hr>
    <form method="post" action="{{ route('preferences.update', $token) }}" onsubmit="return confirm('¿Cancelar todos los boletines y registrar la baja global?')">
        @csrf<input type="hidden" name="unsubscribe_all" value="1">
        <button type="submit">Cancelar todos los correos</button>
    </form>
</body>
</html>
