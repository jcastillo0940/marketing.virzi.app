<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Cancelar suscripción</title></head>
<body style="margin:0;background:#f5f5f4;color:#1c1917;font-family:Arial,sans-serif"><main style="max-width:520px;margin:12vh auto;padding:32px;background:white;border-top:5px solid #b91c1c">
<h1>Preferencias de correo</h1>
@if ($alreadyUnsubscribed)<p>Esta dirección ya está dada de baja.</p>@else
<p>¿Quieres dejar de recibir newsletters? La baja se aplicará a todos los envíos comerciales.</p>
<form method="post" action="{{ route('unsubscribe.store', $token) }}">@csrf<button type="submit" style="background:#b91c1c;color:white;padding:12px 18px;border:0;border-radius:4px">Cancelar suscripción</button></form>
@endif
</main></body></html>
