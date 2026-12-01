<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Confirmar suscripción</title></head>
<body style="font:16px/1.5 system-ui,sans-serif;max-width:36rem;margin:10vh auto;padding:2rem;color:#20242a">
    <h1>Confirma tu dirección</h1>
    <p>Al confirmar, activaremos únicamente los boletines solicitados en el formulario.</p>
    <form method="post" action="{{ route('subscribe.confirm', $token) }}">@csrf<button type="submit">Confirmar suscripción</button></form>
</body></html>
