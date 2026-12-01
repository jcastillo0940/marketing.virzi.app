<!doctype html>
<html lang="es">
<body>
    <h1>Confirma tu suscripción</h1>
    <p>Recibimos una solicitud para suscribirte a {{ $formName }}.</p>
    <p>Confirma tu dirección para empezar a recibir estos mensajes.</p>
    <p><a href="{{ $confirmationUrl }}">Confirmar suscripción</a></p>
    <p>El enlace vence en 24 horas. Si no hiciste esta solicitud, puedes ignorar este correo.</p>
    @if ($preferencesUrl)<p><a href="{{ $preferencesUrl }}">Gestionar preferencias o solicitar baja</a></p>@endif
</body>
</html>
