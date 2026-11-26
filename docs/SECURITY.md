# Seguridad

- El registro público y el acceso mediante passkeys están desactivados. Fortify limita intentos y cifra secretos TOTP y códigos de recuperación. Administradores y aprobadores deben confirmar TOTP para entrar al panel.
- Laravel valida CSRF y usa cookies HttpOnly con SameSite Lax. En producción debe activarse Secure y servirse exclusivamente por HTTPS.
- La auditoría registra inicios de sesión y creación administrativa con ID y fecha. Retención, actor de cambios adicionales y segregación de privilegios a nivel de base de datos quedan pendientes.
- La aplicación solo habilita SMTP local hacia Mailpit en el puerto 1025. Los adaptadores de proveedores externos se incorporarán con los controles del motor de envío.
- Mantén `.env`, claves y datos personales fuera de Git. Usa exclusivamente datos sintéticos en desarrollo y pruebas.
