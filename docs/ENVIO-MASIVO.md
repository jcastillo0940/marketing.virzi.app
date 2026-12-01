# Envío masivo a clientes

Guía para enviar una campaña a la base de clientes de Super Carnes (≈ 8.700 contactos) repartida en unas 21 horas, sin superar los límites del servidor de correo.

## Cómo está preparado

| Pieza | Estado |
|---|---|
| Lista | «Clientes Super Carnes» (id 2), todavía **sin suscripciones** |
| Etiquetas | `Último pedido 2020` … `Último pedido 2024` según el pedido más reciente; `Correo con dominio inválido` (91 contactos con dominios como `gmail.con`) |
| Sucursales | 9 sucursales con sus clientes vinculados; el reporte desglosa por tienda |
| Segmentos | Ola 1 (2023–2024, 2.221) · Ola 2 (2022, 1.585) · Ola 3 (2021, 3.347) · Ola 4 (2020, 1.590) · Todos (8.743). Todos excluyen dominios inválidos |
| Cuotas | 7 correos/minuto en total, 5/minuto por dominio, 9.000/día, 6.500/día por dominio, 1 a la vez |
| Frecuencia | Máximo 1 newsletter por persona al día y 3 por semana |

No hace falta cron ni `sleep`: el scheduler (`sc-marketing-scheduler`) revisa cada minuto y las cuotas pausan y reanudan los envíos solas.

A 7 por minuto, 8.743 correos tardan unas 21 horas. Gmail (≈ 6.000) va a 5 por minuto.

## Antes de enviar (bloqueante)

1. **Consentimiento.** La app no envía a nadie sin suscripción. Registra el consentimiento solo con una base real (casilla en el checkout, términos aceptados, aprobación legal documentada) y anota esa evidencia:

   ```sh
   cd /var/www/marketing.virzi.app
   sudo -u www-data php8.4 artisan audience:record-consent 2 --all \
     --source="Checkout supercarnes.com" \
     --evidence="Descripción verificable: qué aceptó el cliente, dónde y cuándo; quién lo aprobó" \
     --notice="tyc-2023" --actor=jeremy.castillo@supercarnes.com --dry-run
   ```

   Quita `--dry-run` para registrar. Con `--tag="Último pedido 2023" --tag="Último pedido 2024"` limitas a una ola. El comando omite bajas y supresiones y no duplica registros.

2. **Límite del hosting.** Confirma con el proveedor de `mail.virzi.app` cuántos correos por hora permite la cuenta `noreply@virzi.app`. Las cuotas actuales suponen al menos **420/hora**. Si el límite es menor, baja `NEWSLETTER_QUOTA_PER_MINUTE` (límite por hora ÷ 60, redondeado hacia abajo).

3. **DMARC.** Publica en el DNS de `virzi.app`:

   ```
   _dmarc.virzi.app  TXT  "v=DMARC1; p=none; rua=mailto:noreply@virzi.app"
   ```

4. **Prueba final.** Envía el diseño definitivo solo a correos internos y revísalo en Gmail y Outlook (móvil y escritorio).

## Envío

Recomendado: por olas, empezando por los clientes más recientes. Ellos reconocen la marca y generan menos quejas, lo que protege la reputación del dominio para las olas siguientes.

1. En **Newsletters**, abre la campaña, elige el segmento de la ola, activa *Medir aperturas* y *Medir clics*, guarda, revisa que la revisión previa esté en verde y aprueba y envía.
2. Revisa **Reportes** al cabo de unas horas. Para la siguiente ola, crea una copia del newsletter con el segmento siguiente.
3. Señales para pausar (botón *Pausar* del envío): bajas por encima del 0,5 %, muchos correos en estado «desconocido» o avisos del hosting.

Para hacerlo todo en 24 horas, usa el segmento **Clientes · Todos**. Las cuotas ya están ajustadas para eso.

## Si algo sale mal

- **Pausar o cancelar:** desde el detalle del newsletter o con `POST /newsletter-runs/{id}/pause` o `/cancel`.
- **Detener todo envío de inmediato:** pon `EMAIL_LIVE_SEND_ENABLED=false` en `.env` y ejecuta:

  ```sh
  sudo -u www-data php8.4 artisan optimize
  sudo systemctl restart sc-marketing-mail-worker
  ```

- **Volver a cuotas conservadoras:** `NEWSLETTER_QUOTA_PER_MINUTE=60`, `NEWSLETTER_QUOTA_PER_DAY=100`, `NEWSLETTER_DOMAIN_QUOTA_PER_MINUTE=20`, `NEWSLETTER_DOMAIN_QUOTA_PER_DAY=50`, y luego `artisan optimize` y reiniciar los workers.

## Límites conocidos

- Con SMTP del hosting no hay avisos de rebote ni de queja; el reporte los muestra como no disponibles.
- Las aperturas son estimadas: Apple Mail y algunos antivirus cargan la imagen de seguimiento solos.
- Los enlaces de las canastas apuntan a la tienda Albrook de supercarnes.com.
