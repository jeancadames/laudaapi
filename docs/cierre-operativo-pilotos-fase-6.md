# Fase 6 · Cierre operativo de los pilotos LAUDA

Este procedimiento cubre el traslado de los recorridos comprobados en local a un entorno piloto y su suspensión por empresa. Los cuatro productos de referencia (POS, eCF, Cumplimiento y ByS) conservan sus recorridos operativos. La configuración, el despliegue y la apertura de cada piloto se registran cuando ocurren en su propio entorno.

## Activación y aceptación

1. Identifica la empresa central, las empresas o sucursales receptoras y las personas que vincularán las cuentas. Confirma el derecho comercial de cada producto y conserva el alcance sin cobro de Social. Si se habilita cobro en otro piloto, confirma la facturación y valida la contratación correspondiente antes de usarlo con clientes.
2. Publica las versiones compatibles de LAUDAAPI y de los receptores en el entorno piloto. Comprueba el estado de sus migraciones y la configuración HTTPS de Business Identity. Cada receptor usa su propia clave por ambiente. Comprueba la configuración del destino antes de añadir la empresa a su lista de pilotos.
3. Desde `/app`, completa el vínculo con la cuenta propietaria y luego con una cuenta operativa. Abre la aplicación, verifica la empresa activa y ejecuta el recorrido mínimo de abajo con un registro de prueba. Repite la operación desde una cuenta sin permiso y comprueba el bloqueo.
4. Registra entorno, versión, empresa, rol, referencia de prueba, resultado y fecha. La aceptación en un entorno piloto se acredita con evidencia de ese entorno.

| Piloto | Preparación y prueba de aceptación | Suspensión y recuperación |
| --- | --- | --- |
| **Social** | Configura el par en LAUDAAPI y ejecuta las migraciones de empresas, membresías y borradores en Social. Habilita solo las empresas piloto y abre Social desde el Hub. Crea un borrador con un miembro autorizado y comprueba que una empresa ajena no pueda abrirlo. [Contrato y configuración](social-fase-0-contrato-piloto.md) | Retira la empresa de la lista piloto para suspender el espacio gestionado y verifica la sesión abierta. Si esa empresa debe perder toda apertura desde el Hub, retira también su derecho Social, ya que fuera del piloto puede aplicar la entrada anterior. Restablece la autorización para recuperar el acceso al mismo borrador. |
| **CRM y POS** | Vincula el equipo de CRM a la empresa central. Confirma su correspondencia con una dirección de propuestas verificada en POS y con la sucursal prevista. Crea una propuesta desde una oportunidad de prueba y verifica el retorno del evento al equipo correcto. [Configuración de CRM y POS](crm-fase-2-piloto.md) | Retira a la empresa del piloto CRM para frenar nuevas aperturas y consulta la oportunidad para saber si POS ya recibió la solicitud. Conserva el borrador, el evento y sus referencias para reconciliar lo que ya salió. Restablece la empresa y reintenta desde la misma oportunidad cuando corresponda. |
| **Social → CRM** | Completa ambos vínculos para la misma empresa. Registra un lead de prueba en Social, envíalo y abre el CRM desde la confirmación. [Contrato de entrega](social-crm-fase-3.md) | Suspende el destino gestionado retirando a la empresa del piloto CRM o revocando su vínculo si se requiere una nueva vinculación. Conserva el lead y la referencia de origen. Una vez restablecido el destino, pulsa **Reintentar** sobre ese mismo lead. Si CRM ya lo recibió, devuelve el registro existente. |
| **Tesorería ↔ ByS** | La prueba nativa en MySQL quedó aplazada. Para aceptar este piloto, completa esa prueba y prepara la conexión de transferencia de la empresa. Verifica recepción, aprobación, confirmaciones parciales y devolución comparando el saldo de ByS. [Configuración y verificador](tesoreria-bys-fase-4.md) | Retira a la empresa del piloto Tesorería para frenar nuevos envíos. Mantén la conexión de consulta y acuse disponible para conciliar las obligaciones ya recibidas. Conserva la reserva y concilia en ambas aplicaciones antes de devolver esa obligación al flujo manual. |
| **Asistente ↔ POS** | Activa un número de prueba en Meta y vincúlalo a la sucursal de Asistente que corresponde a la de POS. Verifica `stock CÓDIGO` y que un operador pueda tomar una conversación tras `asesor`. [Configuración del canal](asistente-pos-fase-5.md) | Retira a la empresa del piloto Asistente o revoca el vínculo si hará falta volver a conectarla. Comprueba que su sesión gestionada quede bloqueada y que un mensaje nuevo deje de consultar POS. Restablece la autorización y prueba con un mensaje nuevo desde el número permitido. |

## Diagnóstico y reintento de entregas

| Lo que se observa | Qué comprobar y cómo recuperar |
| --- | --- |
| El Hub pide vincular o devuelve acceso denegado | Comprueba empresa activa, derecho comercial, lista piloto cuando aplique y vínculo vigente en ambos lados. Si pasó tiempo o se reinició la vinculación, abre de nuevo desde el Hub para emitir un comprobante nuevo. |
| Una operación comercial o emisión fiscal quedó sin respuesta | Consulta la referencia original en el emisor y el receptor. Ejecuta `php artisan business:commercial-reconcile --company=<id local> --dry-run` en el receptor correspondiente. Para emisiones POS en eCF, usa `php artisan business:pos-emissions-reconcile --company=<id local eCF> --dry-run`. Confirma el estado antes de conciliar. Reutiliza la referencia original y coteja que se mantengan un documento y un consumo. |
| Una propuesta de CRM vuelve con error o queda sin confirmación | Busca la oportunidad y la solicitud en POS por la referencia asociada. Comprueba que la dirección configurada pertenece a la sucursal esperada y que POS alcanzó a emitir el evento. Reintenta desde la misma oportunidad y coteja que quede un borrador y una actividad. |
| Social muestra un lead pendiente o un rechazo | Comprueba vínculo, empresa y acceso en ambos productos. Conserva el lead de Social y usa su opción de reintento. Si el lead fue eliminado en CRM, concilia esa decisión antes de registrar otro. |
| ByS muestra pendiente o el saldo difiere | Busca la recepción y el último evento en Tesorería. Compara el efecto, la secuencia y el saldo ByS. Usa `php artisan bys:sync-treasury --company=<id local ByS>` para recuperar el evento o el acuse. Registra la secuencia que quedó pendiente si el receptor la rechaza. |
| Un mensaje de WhatsApp no consulta inventario | Comprueba el número de Meta, la sucursal activa, la correspondencia con POS y el acceso de la cuenta vinculada. Comprueba si hay un traspaso abierto y quién lo tiene asignado. Después de restablecer el canal o el derecho, prueba con un mensaje nuevo y registra el ID de Meta y el resultado. |

Al volver a una versión anterior, suspende primero las admisiones del piloto afectado y reconcilia los registros que ya recibieron las otras aplicaciones. Conserva las tablas, los vínculos y las referencias de operaciones ya creadas. Usa el procedimiento de despliegue del servicio para restaurar su versión y comprueba el flujo estable antes de reabrir el piloto.

## Verificación local reproducible

En LAUDAAPI, ejecuta las pruebas de regresión y los recorridos por HTTPS de loopback con datos descartables.

```bash
php vendor/bin/pest --compact tests/Unit/BusinessIdentity
php vendor/bin/pest --compact tests/Feature/BusinessCommercial/PosFiscalHandoffRecoveryTest.php
php vendor/bin/pest --compact tests/Feature/BusinessCommercial/BysFiscalHandoffTest.php
php vendor/bin/pest --compact tests/Feature/BusinessCommercial/ComplianceCommercialReferencesTest.php
php vendor/bin/pest --compact tests/Feature/BusinessCommercial/DirectFiscalEmissionTest.php \
  --filter 'direct_api_validates_without_consuming'
php vendor/bin/pest --compact tests/Feature/BusinessCommercial/CommercialOutboxTest.php \
  --filter 'lost_reservation_and_commit_responses|command_is_read_only|shared_outbox_and_migrations'

PYTHONDONTWRITEBYTECODE=1 python3 tests/Fixtures/BusinessIdentity/social_pilot.py
PYTHONDONTWRITEBYTECODE=1 LAUDA_SOCIAL_CRM_PILOT=1 python3 tests/Fixtures/BusinessIdentity/crm_pilot.py
PYTHONDONTWRITEBYTECODE=1 python3 tests/Fixtures/TreasuryIntegration/run.py
PYTHONDONTWRITEBYTECODE=1 python3 tests/Fixtures/BusinessIdentity/assistant_pilot.py
```

En cada receptor, ejecuta la regresión de identidad y acceso.

| Receptor | Comando desde la raíz del repositorio |
| --- | --- |
| POS | `php vendor/bin/pest --compact tests/Unit/BusinessIdentityTest.php` |
| eCF | `php vendor/bin/pest --compact tests/Unit/BusinessIdentityTest.php` |
| Cumplimiento | `FISCAL_ISOLATED_TESTS=1 php vendor/bin/pest --compact tests/Feature/BusinessIdentityTest.php` |
| ByS | `php vendor/bin/pest --compact tests/Feature/BusinessIdentityTest.php tests/Feature/Bys/CommercialAccessTest.php` |

## Resultados

| Regresión de receptor | Casos aprobados | Aserciones |
| --- | ---: | ---: |
| POS | 7 | 17 |
| eCF | 5 | 9 |
| Cumplimiento | 8 | 11 |
| ByS | 51 | 376 |
| LAUDAAPI, identidad y recorridos comerciales focalizados | 93 | 752 |
| **Total** | **164** | **1165** |

Los cuatro verificadores por HTTPS pasaron. Social aisló dos empresas y bloqueó sesiones revocadas. CRM y POS conservaron un solo borrador al repetir la solicitud, y Social → CRM recuperó el mismo lead tras perder el acuse. Tesorería y ByS conciliaron dos parciales y dos devoluciones en SQLite. Asistente y POS comprobaron el número y la sucursal, el traspaso y la revocación con la sesión abierta.

En la regresión POS → eCF se recuperaron respuestas perdidas con la misma referencia de emisión. La prueba de entrega comercial comprobó que `--dry-run` conserva los registros y que el reintento tras reiniciar conserva un solo efecto. El total de LAUDAAPI incluye los 69 casos de identidad, 6 de recuperación fiscal POS, 5 del flujo fiscal ByS, 8 de referencias de Cumplimiento, 2 de emisión directa y 3 de la cola comercial. Una corrida ampliada de 140 casos se detuvo tras completar y registrar los casos focalizados por separado. El total solo incluye corridas con salida correcta y resumen final.

Queda por activar en el entorno propio de cada piloto. La verificación nativa de Tesorería ↔ ByS en MySQL sigue aplazada y Asistente requiere la prueba con el número Meta del piloto.
