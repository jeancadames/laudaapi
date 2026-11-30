# CRM externo en el Hub

## Resultado local

La prueba HTTP entre LAUDAAPI, CRM y POS pasó con dos empresas y dos actores.
Verificó el vínculo de propietario y miembro, el aislamiento por equipo, la
creación de un solo borrador en POS al repetir la solicitud, el retorno del
evento de propuesta y la revocación con una sesión de CRM abierta. El evento
de POS se preparó en el entorno descartable. La prueba invocó el emisor real
del evento y la API receptora de CRM. Pasaron 38 pruebas focalizadas de
LAUDAAPI, la regresión HTTP de Social y la compilación de las vistas cambiadas.

## Alcance y datos

El CRM de `crmlaudaapi` es el destino de las nuevas oportunidades del piloto.
El CRM interno `erp_crm` conserva sus clientes y datos históricos. El piloto
vincula una empresa central con un equipo existente de CRM mediante Business
Identity. El propietario local autoriza el vínculo de equipo y los miembros
vinculan su cuenta después, con sus roles locales. Los datos y suscripciones
locales conservan su titularidad. LAUDAAPI concede el derecho de acceso al Hub
y CRM aplica además sus permisos y estado local.

La apertura fija el equipo en la sesión gestionada. El middleware comprueba
cada petición y aplica el equipo al usuario en memoria para esa petición.
La baja del acceso central o del vínculo bloquea el siguiente acceso. Para
cambiar a otro equipo gestionado se vuelve a abrir desde el Hub. Este flujo
usa una empresa gestionada activa por sesión de CRM. El catálogo conserva las
claves `crm` y `erp_crm` como servicios distintos.

## Propuestas con POS

El CRM transmite el equipo de una oportunidad gestionada. POS lo resuelve en
`CRMLAUDAAPI_PILOT_ADDRESSES`, un objeto JSON de IDs de equipos de CRM a IDs de
direcciones inbound verificadas de POS. La dirección determina la empresa y
sucursal de la propuesta. El flujo genera un borrador con los controles
nativos de POS. Cada evento de retorno conserva el equipo y la referencia de
origen y debe corresponder a un ID de propuesta que CRM ya registró para esa
oportunidad. Los reintentos conservan una sola solicitud y una sola actividad
por evento.

## Configuración y prueba

- LAUDAAPI usa `LAUDA_BUSINESS_CRM_PILOT_COMPANIES` con IDs de empresas
  separados por coma, `LAUDA_BUSINESS_CRM_URL` y
  `LAUDA_BUSINESS_CRM_SECRET`. El catálogo central debe tener activo
  `crm` y el derecho vigente para la empresa piloto.
- CRM usa `LAUDA_BUSINESS_IDENTITY_ENABLED`, `LAUDA_BUSINESS_ISSUER` y
  `LAUDA_BUSINESS_SECRET` con la clave del par. Aplica las migraciones del
  registro de identidad y conserva la autenticación local.
- El par CRM ↔ POS usa sus credenciales de integración y URLs existentes.
  Configura la correspondencia de equipos y direcciones en POS. Para
  suspender el acceso desde el Hub, retira la empresa de la lista piloto.
- `python3 tests/Fixtures/BusinessIdentity/crm_pilot.py` levanta los tres
  proyectos en HTTPS de loopback sobre datos descartables. El fixture de
  CRM comprueba que las tablas estén vacías antes de omitir un backfill
  histórico cuya sintaxis requiere MySQL. La activación operativa se hará
  con empresas confirmadas y configuración de cada ambiente.
