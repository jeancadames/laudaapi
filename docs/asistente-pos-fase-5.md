# Fase 5 · Asistente y consulta de disponibilidad en POS

El Hub abre Asistente para una empresa piloto autorizada. La persona entra
con su cuenta de Asistente y el acceso utiliza la empresa vinculada y una
sucursal activa a la que esa cuenta pertenece.

El canal piloto de ventas de WhatsApp admite **stock CÓDIGO** y **asesor**.
El primer comando comprueba disponibilidad en la sucursal del número que
recibió el mensaje. POS devuelve disponibilidad, agotado o estado sin
confirmar. El segundo comando deja una solicitud en la bandeja para que una
persona con permiso la tome. El Asistente deja de responder de forma
automática mientras el traspaso está activo.

La configuración vincula el número de Meta con una sucursal de Asistente y
esa sucursal con POS. El Hub verifica los vínculos activos de la empresa y
de la cuenta que opera el canal antes de expedir un comprobante para un SKU y
una sucursal. POS verifica la vigencia, el permiso de inventario, la pertenencia
de la sucursal y el uso único del comprobante. La consulta considera almacenes
activos disponibles para venta y visibles para vendedores. Los retiros de
acceso impiden emitir nuevos comprobantes y el portal revalida la sesión
gestionada al acceder a sus rutas operativas.

## Preparación

1. En LAUDAAPI, registra el servicio externo activo `asistente` con slug
   `asistente` y habilita el acceso comercial de Asistente y POS para la
   empresa piloto. Configura `LAUDA_BUSINESS_ASISTENTE_URL`,
   `LAUDA_BUSINESS_ASISTENTE_SECRET` y `LAUDA_BUSINESS_ASISTENTE_PILOT_COMPANIES`.
2. En Asistente, aplica las migraciones de Business Identity y configura
   `LAUDA_BUSINESS_IDENTITY_ENABLED`, `LAUDA_BUSINESS_ISSUER` y
   `LAUDA_BUSINESS_SECRET`. La persona propietaria de la empresa de
   Asistente debe completar su vínculo en ambos productos.
3. En la integración POS de Asistente, guarda la empresa y sucursal de POS
   correspondientes. Configura la cuenta de WhatsApp de Ventas con su número
   de Meta y la sucursal de Asistente. El canal necesita una cuenta activa
   con el `phone_number_id` exacto.
4. Prueba con un SKU activo y luego pide un asesor. La disponibilidad
   revierte a revisión humana cuando POS rechaza la consulta.

## Verificación reproducible

Ejecutar `PYTHONDONTWRITEBYTECODE=1 python3 tests/Fixtures/BusinessIdentity/assistant_pilot.py`
desde LAUDAAPI. La prueba levanta LAUDAAPI, Asistente y POS en HTTPS de
loopback con datos descartables y sustituye el transporte saliente de Meta.
En las copias de dos migraciones históricas de Asistente se adapta la consulta
de índices a SQLite. La activación en Meta y en el entorno operativo requiere
las credenciales y números del piloto.

El recorrido pasó con HTTPS y los tres receptores. Se comprobó un único
efecto para un webhook repetido, que un operador toma el traspaso en la
bandeja, el rechazo de un número desconocido y de una sucursal ajena,
y el bloqueo de la consulta al retirar el acceso comercial de POS. La
revocación del vínculo de Asistente bloqueó también una sesión abierta.
Pasaron 48 pruebas de identidad en LAUDAAPI y la comprobación de tipos
de Asistente.
