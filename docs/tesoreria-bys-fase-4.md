# Fase 4 · Tesorería y cuentas por pagar de ByS

LAUDAAPI abre Tesorería con Business Identity para las empresas habilitadas en el piloto. El vínculo usa el `user_id` empresarial de Tesorería y mantiene la cuenta de la persona por separado.

En ByS, **Tesorería** abre Cuentas por pagar para la empresa configurada. En la ficha de una factura con saldo en la moneda base, una persona con permiso de registrar pagos puede enviar la obligación por transferencia y consultar su estado. ByS conserva la referencia y el sobre cifrado para reintentar la misma entrega. **Actualizar estado** vuelve a consultar el estado conciliado en ByS.

Tesorería recibe la obligación y verifica en LAUDAAPI que la empresa de origen, el destino y la cuenta de la conexión están vinculados y habilitados. La revisión, aprobación, programación y confirmación ocurren en Tesorería. La sincronización de ByS consulta eventos cada cinco minutos y envía el acuse después de confirmar la transacción local. Una devolución revierte la parte afectada mediante el servicio de pagos de ByS y conserva la referencia y la fecha del evento. El registro original y los cambios quedan en el historial.

La CxP enviada queda reservada para Tesorería. Los pagos manuales, las aplicaciones de crédito y las anulaciones que competirían por ese saldo se rechazan. Si falla el transporte, se conserva la reserva porque la obligación podría haber llegado a Tesorería. La operación piloto conserva el importe y destino de origen. Las correcciones y el retorno a pago manual requieren un procedimiento de conciliación que confirme el estado de ambas aplicaciones.

## Preparación del piloto

1. En LAUDAAPI, registra el servicio activo `tesoreria` con slug `tesoreria`, tipo externo y acceso comercial para la empresa piloto. Configura `LAUDA_BUSINESS_TESORERIA_URL`, `LAUDA_BUSINESS_TESORERIA_SECRET` y `LAUDA_BUSINESS_TESORERIA_PILOT_COMPANIES`.
2. En Tesorería, aplica las migraciones de Business Identity y configura `LAUDA_BUSINESS_IDENTITY_ENABLED`, `LAUDA_BUSINESS_ISSUER` y `LAUDA_BUSINESS_SECRET` con los valores del receptor. Vincula en LAUDA las empresas de ByS y Tesorería a la misma empresa central. La persona que emite la credencial de integración de Tesorería debe tener su vínculo activo y acceso a ambos productos en LAUDA.
3. En Tesorería, crea una conexión de origen `bys` con referencia `LAUDA-BYS-<id local ByS>` y operación `transfer`. Emite una credencial con `receipts.write`, `events.read` y `events.ack`.
4. En ByS, aplica la migración de CxP y configura `BYS_TREASURY_ORIGIN` y `BYS_TREASURY_CONNECTIONS`. Esta última es un objeto JSON por ID de empresa local de ByS, cada uno con `central_company_id`, `reference` y `token`. Mantén el origen HTTPS y usa una conexión dedicada por empresa. La ejecución puntual es `php artisan bys:sync-treasury --company=<id local ByS>`.

## Verificación reproducible

Ejecutar `python3 tests/Fixtures/TreasuryIntegration/run.py` desde LAUDAAPI. La prueba levanta los tres repositorios con bases descartables y HTTPS de loopback. Simula una pérdida del acuse de eventos durante un pago real del entorno de pruebas, verifica el reintento y coteja los saldos en ByS.

El recorrido volvió a pasar en SQLite. Con una CxP de 100.00 DOP, los pagos de 40.00 y 60.00 dejaron saldos de 60.00 y 0.00. Las devoluciones de 10.00 y 30.00 dejaron saldos de 10.00 y 40.00. Al perder el primer acuse, el reintento conservó el saldo de 60.00 y un solo pago. También pasaron el bloqueo de una empresa ajena y la revocación en el Hub. Pasaron 275 pruebas focalizadas de LAUDAAPI, ByS y Tesorería. También pasaron las comprobaciones de tipos de ByS y Tesorería.

Para MySQL, ejecutar `python3 tests/Fixtures/TreasuryIntegration/run.py --mysql`
desde LAUDAAPI en una terminal con MySQL 8 y sockets UNIX habilitados. El
verificador inicia una instancia descartable en `/tmp` con la red desactivada,
crea esquemas MySQL aislados para ByS y Tesorería y limpia la instancia al terminar.
LAUDAAPI usa una base SQLite descartable para la prueba de identidad.
También admite `LAUDA_TREASURY_MYSQL_SOCKET` para reutilizar una instancia de
pruebas en `/tmp` con estas mismas condiciones.

La prueba en MySQL sigue pendiente. En el reintento con MySQL 8.0.46 instalado,
el entorno devolvió `EPERM` al crear el socket UNIX antes de iniciar la
instancia. La activación operativa sigue pendiente.
