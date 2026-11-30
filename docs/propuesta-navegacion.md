# Propuesta de navegación: sitio público, portal y herramientas

Encargo de `docs/diseno-portal-cliente.md`. Base `185537d`, 28 nov 2026. Reglas
visuales vigentes en `docs/diseno-portal-cliente.md` (§ Recorrido dentro del
portal y § Sitio público).

**Estado:**

- Sitio público (portada y `/servicios`): **implementado** (`3071667`, `2b100ca`).
- Recorrido del cliente dentro de `/app`: **implementado** en esta rama (fase 2).
  Parte de los cambios de frontend que Codex tenía sin commit en la copia
  principal, adoptados tal cual en `b14c5fd`.
- Integrado en la copia principal el 29 nov, con el backend de Diagnóstico y la
  redirección de `/erp`. La compilación Vite y la verificación de tipos de los
  archivos integrados pasaron. Chromium comprobó el envío real del diagnóstico,
  el catálogo, el inicio de sesión, la empresa activa y `/erp` → `/app` a 390 y
  1365 px. Las pruebas usaron SQLite descartable y correo en memoria.
- Pendientes de backend: tabla «Para Codex».

## Dirección

- **Sitio público (hecho):** encabezado y pie comunes (Soluciones · Diagnóstico
  LAUDA 360 · Contacto · Iniciar sesión · Solicitar demo), con menú en móvil.
  Con sesión, «Ir a mi portal» lleva a `/app`.
- **`/servicios` (hecho)** como catálogo por áreas. Enlace directo
  `/servicios/{clave}`. El índice conserva los enlaces anteriores `/servicios#clave`.
- **Portal `/app` (hecho):** un solo marco para el portal y las herramientas
  `/erp/*`. Mismo menú lateral en todas las pantallas, empresa activa siempre a
  la vista, migas desde «Inicio» y nada del menú ni de los nombres del antiguo
  LaudaERP. Las URL `/erp/*` se conservan; el estado DGII solo en Certificación
  y Facturación electrónica.
- **Aplicaciones (hecho):** «Activa · Abrir», «Por conectar · Conectar» (quien
  administra) o «Revisar conexión» (acceso de usuario). Quien entra con acceso
  de usuario ve a quién pedir acceso y cómo escribir a Soporte.
- **Soporte:** el menú de ambos roles abre `/app/soporte`. Los miembros activos con correo verificado pueden consultar los tickets de su empresa aunque estén sin plan.
- **Sin permiso y error:** entró en vigor el contrato C7. El portal muestra una página con su marco y una salida cuando falla el acceso, falta un recurso o hay un conflicto de empresa.

## Fase 2: qué quedó implementado

| Pieza | Archivos |
| --- | --- |
| Marco común para `/erp/*`: menú del portal, barra con empresa, insignia DGII solo en `/erp/services/certificacion-emisor` y `/erp/services/api-facturacion` | `layouts/app/ErpSidebarLayout.vue`, `layouts/app/AppSidebarLayout.vue` (hueco `header-actions`), `components/erp/DgiiTokenBadge.vue` (código movido sin cambios) |
| Empresa activa en la barra cuando el menú está oculto (móvil) o contraído; en móvil, migas reducidas a «‹ nivel anterior» | `components/AppSidebarHeader.vue` |
| Tarjeta de empresa: «Entras con acceso de usuario» para quien no administra | `components/AppSidebar.vue` |
| Estado y acción de cada aplicación; frase única sobre la cuadrícula; rojo solo para quien puede conectar | `lib/portalApps.ts`, `pages/App/Home.vue`, `pages/App/Hub.vue` |
| «¿Te falta una aplicación o un permiso?» para acceso de usuario | `pages/App/Home.vue` |
| Soporte en el menú para ambos roles | `config/navigationByRole.ts`, `lib/portalApps.ts` (`SUPPORT_PATH`) |
| `/app/soporte` concentra el flujo. Las URL anteriores de consulta redirigen y los formularios abiertos siguen enviando | `routes/portal_support.php`, `pages/Subscriber/Support/{Index,Show}.vue` |
| Textos: CRM sin «ecosistema LaudaERP»; pestañas de Certificación en dos filas en móvil | `pages/LaudaERP/CRM/Index.vue`, `pages/LaudaERP/CertificacionEmisor/Index.vue` |

`components/ErpSidebar.vue` (menú del antiguo LaudaERP) queda sin uso; se
conserva para no chocar con el cambio sin commit de Codex y puede retirarse
después de integrar.

## Fase 2: qué se probó

Servidor real del worktree con SQLite sintético (`php -S` y Vite; `GET_LOCK` y
`FIELD` emulados). Identidad Business activa con receptores sintéticos y
Chromium con todo host externo bloqueado. Personas:

| Persona | Caso | Empresa |
| --- | --- | --- |
| Ana Rivera | Administradora con plan (Social, POS, e-CF, BYS, Cumplimiento y herramientas internas); POS conectado | Comercial Rivera |
| Luis Pérez | Usuario con acceso limitado (`member`) en la misma empresa; ninguna conexión propia | Comercial Rivera |
| Marta Gómez | Administradora de empresa sin plan | Panadería Sol |
| Carla Díaz | Dueña de dos empresas (dos suscriptores) | Grupo Díaz |

Resultado: **42/42 comprobaciones** en 390 y 1365 px, sin errores de consola ni
desbordes. Las comprobaciones:

- Portada → «Iniciar sesión» → `/app`; portada con sesión → «Ir a mi portal» → `/app`.
- Cada persona ve **una sola empresa** en todo su recorrido (Inicio, Panel,
  Conexiones, CRM, Certificación, Soporte): Ana y Luis «Comercial Rivera», Marta
  «Panadería Sol», Carla siempre «Grupo Díaz · Ferretería».
- Ana: «Abrir POS» llega a `pos.laudaapi.com` por la identidad Business; «Abrir
  Social», a `social.laudaapi.com/launch`; «Conectar BYS» abre Conexiones de su empresa.
- Luis: ve «Revisar conexión» (ningún «Conectar» rojo) y cómo pedir acceso;
  Conexiones le explica su caso («Falta conectar tu cuenta»); su menú no enlaza a
  `/subscriber/*` ni a `/app/control`.
- Marta: Inicio sin aplicaciones con su salida; el Panel le ofrece las seis aplicaciones.
- Ana, Luis y Marta entran a Soporte desde el menú, envían una solicitud y la
  ven en la lista. Las de Ana y Luis son las mismas (misma empresa, dos rutas).

Capturas: `/home/laudaerp/laravel/capturas/portal-app-2026-11-28/`.

## Contrato de los formularios públicos (POST /contact, JSON)

| Formulario | Campos enviados | Respuesta que espera la pantalla | Estado |
| --- | --- | --- | --- |
| Diagnóstico LAUDA 360 (`/#diagnostico`) | `name`, `company`, `email`, `phone`, `message`, `terms`, `topic` = «Solicitud de acceso al Diagnóstico LAUDA 360», `metadata{source: laudaapi.com, request_type: digital_diagnosis_access_request, intake_type: digital_transformation_360, company_size, main_challenge, diagnosis_access: apphub_native}`. **Sin `assistance_level`** | 200 `{success, message}` → confirmación; 422 `{errors}` → error junto a cada campo; 419 → reintento | **Funciona con el cambio de Codex (C1)**, validado el 28 nov |
| Demo / consulta (`#contacto`) | `name`, `email`, `company`, `phone`, `message`, `terms`, `topic` = «Solicitud de demo · POS» o «Consulta general[ · X]», `metadata{source, request_type: demo_request \| general_contact, solution_interest}` | Igual | **Funciona** |

## Para Codex

Cada pendiente indica qué falta, cómo reproducirlo con los datos sintéticos de
arriba y qué parte del recorrido bloquea.

| Ref. | Falta (ruta, dato o permiso) | Cómo reproducirlo | Qué bloquea |
| --- | --- | --- | --- |
| C1 | `metadata.assistance_level` opcional en la solicitud actual (`StoreContactRequest`) | Integrado y verificado en la copia principal | Envío aprobado en ambos tamaños |
| C5 | Inicio y Panel reciben las herramientas fiscales contratadas para la empresa y el rol vigentes | Abrir una herramienta desde Inicio y repetir después de cambiar de empresa | Interfaz y backend integrados y verificados en local |
| C7 | Pantalla de Claude integrada desde `ab484c6`. Conserva el marco del portal, el estado HTTP y las acciones según el motivo y el rol | Ver contrato y verificación de errores | — |
| C8 | `/erp` → `/app` | Integrado y verificado en la copia principal | La entrada anterior abre el portal |
| C10 | Implementado. Soporte único en `/app/soporte` para miembros activos con correo verificado, incluso sin plan | Entrar a `/erp/support` o `/subscriber/support`, crear una solicitud y consultar la conversación | — |
| C11 | Implementado. El usuario limitado sin plan recibe una explicación y puede ir a Soporte. Quien administra facturación conserva la salida a Mi suscripción | Entrar en `/erp/crm` con una cuenta sin plan | — |
| C17 | Resuelto. Una cuenta con membresía activa y sin empresa resoluble recibe un 409 en `/app`; una cuenta nueva conserva el onboarding | Desactivar la empresa del miembro y abrir `/onboarding` o `/app` | — |
| C18 | Resuelto. El 409 de empresa no disponible explica el motivo en lenguaje directo y permite ir a la portada | Abrir `/app` con una membresía activa y la empresa desactivada | — |
| C14 | Backend e interfaz integrados en Inicio y Panel de control | Claude reportó 34 comprobaciones en móvil y escritorio en `121e3e6` | Ver contrato C14 |
| C15 | Selector de empresa integrado en la tarjeta del menú (`f126273`) | Validado con el backend `688f0e4` a 390 y 1365 px | Probados el cambio en ambos sentidos, los roles y la recuperación del contexto de empresa en las pantallas del portal |
| C16 | Contexto de empresa unificado en el backend del portal | Inicio, Soporte y Facturación DGII usan la empresa seleccionada y su rol | Contrato y pruebas descritos abajo |
| C9 | La administración de certificación DGII requiere una membresía activa de propietario o administrador y acceso comercial vigente | Repetir un acceso por URL directa al pasar a miembro | Permisos verificados en local |
| C4 | Las 15 soluciones publicadas tienen ficha en `/servicios/{clave}`. El catálogo conserva las anclas | Abrir `/servicios/pos`, `/servicios/tesoreria` y una clave desconocida | Ruta pública y contrato local |
| C3 | Demo de POS y consulta de Tesorería llegan a Administración con su tipo y solución | Validado en Chromium a 390 y 1365 px. Búsqueda por nombre y correo, detalle y marcado como leído | Verificado en local |
| C12, C13 | Sin cambios respecto a la fase 1 (dominio de `/login`, soluciones bajo solicitud) | — | — |

## Archivos que Codex también cambió

- Adoptados sin cambios en `b14c5fd` (normalizados a LF): `App/Home.vue`,
  `App/Hub.vue`, `ErpSidebar.vue`, `CrmLayout.vue`, `LaudaERP/Support/*`,
  `LaudaERP/CertificacionEmisor/*`, `lib/businessIdentityHandoff.ts` y
  `tests/Unit/AppHub/TenantAppHubOperationalHomeContractTest.php`.
- Después cambiados por esta rama: `App/Home.vue` y `App/Hub.vue` (estados de
  aplicación), `LaudaERP/Support/{Index,Show}.vue` (reescritos para delegar en
  la pantalla del portal; conservar la versión de esta rama) y
  `LaudaERP/CertificacionEmisor/Index.vue` (solo la clase de las pestañas).

## Pruebas de contrato tocadas

- `tests/Unit/Landing/WelcomeTransformation360ContractTest.php` (fase 1): BI se
  lee de `resources/js/lib/publicSolutions.ts`.
- `tests/Unit/AppHub/PublicDiagnosisIntakeContractTest.php` (fase 1): busca
  `data-diagnosis-confirmation`.
- `tests/Unit/Subscriber/PortalSupportHttpTest.php` cubre las rutas antiguas, el acceso sin plan, el aislamiento entre empresas y el contrato de errores.

## Contrato de errores del portal (C7)

Los errores de navegación de clientes en `/app`, `/erp` y `/subscriber` se
renderizan con Inertia en `App/PortalError.vue`. La respuesta conserva el
estado HTTP. Las API y las respuestas Inertia con `X-Inertia-Location` siguen
su propio contrato.

| HTTP | `code` | Cuándo aparece |
| --- | --- | --- |
| 403 | `access_denied` | La cuenta carece del permiso requerido |
| 403 | `subscription_required` | La herramienta requiere plan activo y la persona carece de permiso para administrar la suscripción |
| 404 | `not_found` | Falta la página o el recurso está fuera de la empresa actual |
| 409 | `context_conflict` | El servidor requiere resolver la empresa o el contexto de acceso |

Las props son `status` (número), `code`, `title`, `message`, `home_url`,
`home_label` y `support_url` (URL o `null`). El enlace principal de regreso usa el
destino y la etiqueta que envía el servidor. Si la empresa está inactiva o
indeterminada, `/app` responde 409 y ofrece «Ir a la portada» (`/`), que funciona
con la sesión iniciada. Se omite el enlace de Soporte si no hay membresía en
una empresa activa. Una cuenta nueva sigue entrando a `/onboarding`.

La pantalla de Claude incluye un marco común, orientación según el rol y
accesos a Soporte, al Panel de control o a Mi suscripción cuando corresponde.
La verificación HTTP cubre el 409 sin redirección y la entrada de una cuenta
nueva al onboarding. Chromium verificó a 390 y 1365 px las salidas del
403 hacia Soporte, del 404 hacia el portal y del 409 hacia la portada, con
datos sintéticos. Claude reportó 12 comprobaciones de diseño en su rama.

## Contrato de conexión de aplicaciones del Hub (C14)

`App/Home.vue` y `App/Hub.vue` reciben por aplicación
`connection_state`, `connection_action`, `launch_url` y `connect_url` en
`groups[].solutions[]`. El servidor determina la acción según el vínculo
vigente de la empresa y la cuenta.

| `connection_state` | `connection_action` | Destino |
| --- | --- | --- |
| `ready` | `open` | `launch_url` abre la aplicación para esa empresa |
| `member_pending` | `connect_account` para ambos roles | `connect_url` abre Conexiones para vincular o terminar de confirmar la cuenta |
| `company_pending` | `connect_company` para propietario o administrador | `connect_url` abre Conexiones para vincular la empresa |
| `company_pending` | `ask_admin` para miembro | Indicar que debe pedir ayuda a quien administra. `connect_url` lleva a la vista de Conexiones para consultar el estado. El flujo impide vincular la empresa con ese rol |
| `not_required` | `open` si existe una apertura fuera de Business Identity, o `null` si falta acceso, disponibilidad o una ruta de apertura | Usar `launch_url` cuando exista |

Las acciones pendientes tienen `launch_url: null`. `connect_url` apunta a
`/business/identity?company={id}` para ambas clases de pendientes.
`entitled`, `integration_ready` y `state` siguen informando del acceso
comercial, la disponibilidad técnica y el estado del catálogo.

La matriz de pruebas cubre las nueve aplicaciones Business con propietario y
miembro, incluida la confirmación que falta y la revocación. Chromium comprobó
las props de Inicio y Panel de control con tres aplicaciones y ambos roles.
Claude puede usar este contrato para el ajuste visual y comprobar los mensajes
y botones en escritorio y móvil.

## Contrato del selector de empresa (C15 y C16)

El menú recibe `availableCompanies` con las empresas activas de la persona, ordenadas por nombre. Cada opción contiene `id`, `name` y el `role` de su membresía en ese suscriptor. La empresa mostrada se identifica con `activeCompany.id`. Las capacidades para operar provienen de `auth.user.tenant_access`.

Para cambiar, enviar `company_id` a `POST /app/empresa` con Inertia y el CSRF habitual. El servidor devuelve 303 hacia `/app`. Seguir la redirección y mostrar los datos que llegan en esa visita. La elección es por sesión, compartida entre las pestañas de esa sesión. Con una sola empresa basta mostrar su nombre.

La ruta exige una cuenta de suscriptor verificada, una membresía vigente y que el suscriptor y la empresa estén activos. Un identificador ajeno o inactivo devuelve 404. Si se revoca la selección, la siguiente operación devuelve 409. Al volver a Inicio, el servidor elige la empresa disponible con la membresía más reciente. Si se agotaron las opciones, la pantalla ofrece salir a la portada.

Las pruebas HTTP ejercitan el cambio en ambos sentidos en Inicio, Soporte y Facturación DGII, los permisos de administración, la separación de tickets, el rechazo de una selección ajena y la recuperación tras revocar el acceso.

Chromium validó el selector de `f126273` con el backend de `688f0e4` a 390 y 1365 px. Comprobó la empresa marcada, el cambio de rol, el cierre del menú móvil, el contexto de Inicio, Soporte y Facturación DGII, el rechazo de una empresa desactivada y la vista de una cuenta con una sola empresa.

## Herramientas fiscales en Inicio (C5 y C9)

Inicio y Panel reciben el grupo `herramientas_fiscales` en `groups` cuando la empresa y la persona tienen al menos una herramienta disponible. Cada entrada utiliza el contrato habitual de aplicaciones activas, con `integration: internal`, `connection_action: open`, una `description` provista por Laravel y la `launch_url` que se debe seguir. Una suscripción o partida activa o en prueba da acceso según la cobertura comercial vigente.

| Herramienta | Acceso comercial | Quién puede entrar |
| --- | --- | --- |
| Facturación electrónica | Suite de facturación o su módulo API. La suite tiene prioridad cuando se contrataron ambos | Membresía activa |
| Certificación de emisor DGII | Certificación de emisor o suite de facturación | Propietario o administrador |
| Calendario fiscal | Calendario fiscal | Membresía activa |
| Seguimiento de obligaciones fiscales | Cumplimiento fiscal interno | Membresía activa |

La restricción de certificación cubre la página y sus operaciones de certificados, endpoints, token, firma y pruebas de emisión. El servidor vuelve a comprobar los permisos al abrir el enlace o enviar una operación. El seguimiento de obligaciones pertenece al portal y la aplicación externa Cumplimiento conserva su propia entrada. El CRM externo es la entrada comercial del Hub. El CRM interno conserva el acceso por su ruta histórica para empresas con el servicio contratado.

La sección visual de `04572a9` pasó la prueba en Chromium a 390 y 1365 px con la misma cuenta como propietaria de una empresa y miembro de otra. Inicio mostró cuatro y tres herramientas respectivamente. Panel mostró las cuatro herramientas de la propietaria. Las descripciones coincidieron con el contrato, las herramientas abrieron en la empresa activa y las rutas directas de certificación dieron 403 para el rol miembro.

## Límites

- SQLite sintético: 68 de 80 migraciones aplicables; las 12 restantes son solo
  de MySQL y no tocan estas pantallas.
- Los sitios externos (POS, Social…) no se abrieron: se comprobó la redirección
  hasta su dominio con todo host externo bloqueado.
