# Fase 3 · Leads de Social en CRM

En una empresa gestionada, abre Social desde el Hub y entra a **Leads de
Social** desde Borradores. Registra el lead y usa **Enviar a CRM**. Social
muestra el resultado y conserva el registro para reintentar. **Abrir lead
en CRM** pasa por el Hub para seleccionar el equipo correcto en la sesión.

- LAUDAAPI comprueba el vínculo y los permisos de la persona en ambos
  servicios para la misma empresa central. El destino es el equipo de CRM
  vinculado por Business Identity. El formulario recibe datos del lead y
  la ruta deriva la empresa de la sesión autorizada.
- CRM verifica el comprobante y su membresía local. El UUID de origen y el
  equipo identifican el lead. Una repetición devuelve el registro existente
  y conserva el estado y las ediciones hechas en CRM. Un lead eliminado en
  CRM devuelve un conflicto identificado como `deleted_in_crm` en una nueva recepción.
- Los leads de las cuentas autónomas de Social siguen usando su conexión
  configurada, y las solicitudes gestionadas se guardan con el origen
  `sociallaudaapi_business`.

## Contrato de la interfaz gestionada

La interfaz de Claude de Borradores y Leads se integró desde `a719073` en
`sociallaudaapi`. La lista de Leads y la respuesta JSON de envío exponen
`crm_status`. La página usa el código para mostrar el estado.

| `crm_status` | Estado en Social |
| --- | --- |
| `pending` | El lead se guardó en Social y puede enviarse |
| `sent` | El envío está confirmado y `crm_url` abre la ficha vía el Hub |
| `unavailable` | Falló la conexión o CRM está ocupado. Se puede reintentar |
| `needs_link` | Falta un vínculo vigente con CRM. `connect_url` abre Conexiones para esa empresa |
| `rejected` | El destino rechazó la solicitud. La persona puede revisar permisos y reintentar |
| `deleted_in_crm` | CRM identifica la eliminación al recibir el mismo lead nuevamente. Social muestra qué hacer y oculta el botón de reintento |

`hub_url` regresa a `/app`. Los enlaces a Conexiones se forman con el
identificador de empresa central validado en la sesión. La validación del alta
del lead se muestra en español. Los errores históricos se siguen interpretando
en backend. El estado de eliminación se registra al recibir la respuesta
de CRM en un envío, por ejemplo cuando se perdió el acuse anterior.

## Verificación y activación

Ejecutar `LAUDA_SOCIAL_CRM_PILOT=1 python3 tests/Fixtures/BusinessIdentity/crm_pilot.py`
con ambos receptores, POS y LAUDAAPI en el espacio de trabajo. El verificador
usa HTTPS de loopback y bases descartables. Incluye dos empresas, una entrega
por equipo, rechazo de un lead fuera de la empresa seleccionada, pérdida del
acuse, indisponibilidad, rechazo de acceso, vínculo revocado y recuperado,
eliminación del lead sin duplicarlo y el destino de apertura desde el Hub.

La prueba HTTP de Social, LAUDAAPI, CRM y POS pasó en local. Pasaron 69
pruebas unitarias de Business Identity con 334 comprobaciones. Chromium
verificó a 390 y 1365 px que «Abrir en CRM» abre la ficha correcta aunque la
sesión parta de otro equipo. En ambos tamaños se comprobó el estado
«Eliminado en CRM» sin botón de reintento. Social y CRM se compilaron en
copias descartables y la prueba usó SQLite.
La recepción en un equipo sin configuración previa usa los valores
predeterminados de CRM.

La activación operativa requiere aplicar en Social las migraciones de leads y
de `crm_status`, compilar los recursos de Social y CRM, y habilitar las mismas empresas piloto en Social y en CRM. La persona que
envía debe haber vinculado ambas cuentas para esa empresa. La entrega se
inicia por lead en la vista gestionada.
