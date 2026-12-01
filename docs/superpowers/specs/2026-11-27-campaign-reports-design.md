# Reportes de campañas — diseño

## Intención

Dar a Marketing, Aprobadores, Analistas y administradores una vista confiable del resultado de campañas. Los usuarios Sucursal solo verán entregas ligadas a sus sucursales autorizadas. La pantalla sirve para comparar campañas y entender qué datos existen antes de activar transporte productivo.

## Decisión de diseño

El reporte se construye con estados de entrega y eventos ya persistidos. Al aprobar una campaña se guardarán snapshots del género y las sucursales de cada destinatario, para que los filtros históricos no cambien al editar el contacto. Los conteos por sucursal pueden solaparse; el total general contará entregas únicas.

Filtros: fechas desde/hasta, campaña, segmento, sucursal y género declarado. Los filtros no devuelven PII y se preservan en la URL. La exportación CSV contiene agregados por campaña y sigue el mismo scope de servidor. “Aceptado” representa aceptación simulada en Mailpit local, no entrega a bandeja. Entrega confirmada, rebotes, quejas y costos serán N/D mientras no exista fuente de proveedor; CTR/open rate serán N/D si no hay denominador verificable de entrega.

## Enfoque visual

Se conserva el sistema visual administrativo existente: navegación lateral, acento rojo, tablas densas y estados explícitos. La página prioriza una banda compacta de filtros, una fila de métricas con denominador visible y una tabla comparativa de campañas. Sin dependencia de gráficos de pago o cifras de demostración; no se añade un gráfico que sugiera entregabilidad donde solo hay captura local.

## Fuera de alcance de este bloque

No se agregan eventos de proveedor, atribución comercial, costos, mapas de clics ni datos de sucursal/género no capturados en el snapshot. No se exportan direcciones ni otros datos personales. No se integra Magento ni se habilitan correos externos.

## Criterios de aceptación

- Autorización de reportes en backend; scope de sucursales aplicado también a consultas y exportación.
- Métricas calculadas con denominadores veraces; cero o fuente ausente se representa como N/D.
- Snapshots de segmentación inmutables durante el historial de la entrega.
- Filtros validados, no aceptan intervalos inválidos y permanecen en la URL.
- CSV agregado, protegido por la misma autorización y scope, sin PII.
- Pantalla responsive con vacío y explicaciones de cobertura local.
