# Diseño del portal del cliente (autoservicio)

Decisiones compartidas para las pantallas que ve el cliente en LAUDA: Inicio,
Panel de control, Conexiones Business, Armar y Administrar mi paquete,
Cotizaciones, Activación, Renovación, Datos de la empresa y Usuarios.

## Objetivo

Que el cliente se oriente solo: ver qué tiene, abrirlo, agregar lo que le falta
y pagar, sin lenguaje interno ni saltos a «otro sitio».

## Estructura

- **Todo dentro del menú lateral.** Conexiones Business también: con sesión de
  cliente usa `AppLayout`; sin sesión, o en una aplicación receptora, conserva
  su marco propio.
- **Encabezado común** (`components/portal/PortalPage.vue`): empresa · título ·
  una frase · acciones a la derecha (debajo en móvil). Ancho `max-w-6xl`, fondo
  `#F7F7F5`. Opciones: `back` (enlace «Volver a…» en pantallas de detalle),
  `width="narrow"` (`max-w-3xl`, un solo paso como Administrar mi paquete) y sin
  `title` cuando la pantalla dibuja su propio encabezado (Armar mi paquete y Tu
  compra, que mueven el foco al título entre pasos; usan la misma tipografía).
- **Listas** (Cotizaciones, Usuarios): una sola tarjeta `rounded-2xl` con filas
  divididas, estado como pastilla de color y acción a la derecha (a todo el
  ancho en móvil). Formularios cortos arriba, a todo el ancho; nada de un
  formulario angosto junto a una lista larga.
- **Secciones** (`PortalSection.vue`): título, conteo y una frase de ayuda.
- **Tarjeta de aplicación** (`AppTile.vue`): sigla, nombre, estado, descripción y
  acciones al pie. Misma forma en Inicio, Panel y Conexiones. Cuadrícula
  1 / 2 / 3 columnas (`sm:grid-cols-2 lg:grid-cols-3`); nunca dos columnas de
  alturas distintas.
- **Menú lateral por tarea:** (sin título) Inicio, Panel de control, Conexiones ·
  Mi paquete · Pagos · Mi empresa · LAUDA 360.
  Desde el 4 dic 2026 el menú muestra áreas con pestañas; ver
  [`diseno-paneles.md`](diseno-paneles.md).

## Color y estados

- Rojo solo para la acción principal de autoservicio (Armar / Agregar a mi
  paquete / Conectar). Negro para «Abrir». Blanco con borde para lo secundario
  (`components/portal/buttons.ts`).
- Verde = activa o conectada · ámbar = pendiente o confirmación · gris = sin
  conectar o disponible.

## Tipografía y espacio

- Título 24–28 px seminegrita; secciones 18 px; texto de apoyo `slate-600`
  (no `slate-400/500` sobre blanco, por contraste).
- Tarjetas `rounded-2xl`, sombra mínima; nada de `rounded-[2rem]` ni paneles
  oscuros decorativos.

## Lenguaje

Sin términos internos frente al cliente: nada de «tenant», «snapshots»,
«entitlements», «App Store», «Owner», «App Hub», números de ID ni zonas horarias
en código (`lib/timezoneLabel.ts` → «hora de Santo Domingo»). Tampoco avisos de
planes futuros («en la siguiente etapa…»). País y horario de la empresa se
eligen de una lista por nombre; el valor guardado conserva su formato.

Pantallas compartidas con administración (Activación, Renovación) usan
`current.admin` para el texto: el cliente no ve números internos («Contrato
#1»), notas técnicas ni instrucciones dirigidas a administración.

## Interacción

- Confirmaciones junto a lo que afectan (quitar acceso aparece dentro de la
  tarjeta de la aplicación y recibe el foco; desactivar a una persona, en su
  fila). Nunca `window.confirm`. Una confirmación pertenece a su objeto: si
  cambia la empresa elegida, se cancela.
- «Agregar a mi paquete» lleva la aplicación marcada (`?agregar=`): con paquete
  activado abre Administrar mi paquete conservando lo contratado; sin paquete,
  Armar mi paquete.
- Buscador del Panel solo cuando hay más de 4 aplicaciones.
- Móvil: botones a todo el ancho en tarjetas; sin desplazamiento horizontal.

## Pantallas del cliente cubiertas

Inicio, Panel de control, Conexiones, Armar y Administrar mi paquete,
Cotizaciones (lista, detalle y facturación), Implementación, Activación,
Renovación, Facturas, Pagos, Métodos de pago, Mi suscripción, Mis servicios,
Catálogo, Uso, Datos de la empresa, Usuarios, Seguridad, Soporte y Activa tu
cuenta. Fechas y montos con `lib/portalFormat.ts` («24 nov 2026»,
«RD$3,500.00»), nunca en formato de base de datos. La entrada `/subscriber`
redirige al Inicio del portal en `/app`.

## Panel de administración (superadmin)

Desde el 4 dic 2026 usa el mismo marco y las mismas piezas que el portal; ver
[`diseno-paneles.md`](diseno-paneles.md), que sustituye las reglas siguientes en
las pantallas ya rehechas.

Herramienta de trabajo: conserva su estructura densa (tarjetas, filtros y
paginación). Reglas mínimas:

- Español en etiquetas, migas («Panel», no «Dashboard») y estados
  (`lib/adminLabels.ts`).
- Color de estado con `adminTone`: verde = pagada/activa, ámbar = pendiente,
  rojo solo para lo vencido; nunca el rojo de marca para un estado normal.
- Totales de dinero separados por moneda; nunca se suman pesos con dólares.
- Las claves técnicas (eventos de auditoría, «Orden #N») sí se muestran al
  administrador.

## Recorrido dentro del portal (/app)

El Portal del cliente empieza en `/app`. La antigua entrada `/erp` redirige al
portal. En las herramientas internas, el enlace de Inicio vuelve a `/app`.

Implementado el 28 nov 2026 (rama `claude/diseno-navegacion`).

- **Un solo marco.** Las pantallas de `/erp/*` (CRM, Certificación, Soporte…)
  usan el mismo menú lateral y la misma barra que `/app` (`ErpSidebarLayout`
  envuelve `AppSidebarLayout`). Migas siempre desde «Inicio». No se muestra el
  menú ni los nombres del antiguo LaudaERP (`ErpSidebar.vue` queda sin uso).
- **Menú igual en todas las pantallas.** Lo decide el rol, no la URL: no hay
  secciones que aparezcan solo dentro de `/erp`. Las herramientas internas que
  sigan vigentes deben entrar como tarjetas en Inicio con su `launch_url` (C5).
- **Empresa activa a la vista.** Tarjeta del menú (nombre; RNC solo a quien
  administra; «Entras con acceso de usuario» al resto) y, cuando el menú está
  oculto (móvil) o contraído, en la barra superior. En móvil las migas se
  reducen a «‹ nivel anterior».
- **Estado de cada aplicación** (`lib/portalApps.ts`, Inicio y Panel):
  «Activa · Abrir X» (negro) si `launch_url` abre la aplicación; «Por
  conectar» si `connect_url` existe o `launch_url` lleva a Conexiones. Quien
  administra ve «Conectar X» en rojo; el resto, «Revisar conexión» en blanco,
  porque quizá sea la empresa la que debe conectar primero. Una sola frase de
  ayuda sobre la cuadrícula, nunca repetida en cada tarjeta.
- **Pedir acceso.** Quien entra con acceso de usuario ve en Inicio «¿Te falta
  una aplicación o un permiso?» con la persona a quien pedirlo y «Escribir a
  Soporte».
- **Soporte para todos.** Entrada fija al pie del menú en cada rol. Una sola
  pantalla (`Subscriber/Support/*`) servida en `/subscriber/support`
  (administración) y `/erp/support` (resto); publica en la base de la URL
  actual (`supportBaseFor`).
- **DGII** solo en Certificación de emisor y Facturación electrónica
  (`components/erp/DgiiTokenBadge.vue`).

## Sitio público (portada y /servicios)

Implementado el 28 nov 2026 (rama `claude/diseno-navegacion`).

- **Marco común** `layouts/PublicLayout.vue`: encabezado (`components/public/PublicHeader.vue`),
  contenido, sección `#contacto` con el formulario de demo/consulta y pie
  (`PublicFooter.vue`). Siempre tema claro (`color-scheme: light`).
- **Encabezado:** Soluciones (`/servicios`) · Diagnóstico LAUDA 360 (`/#diagnostico`) ·
  Contacto (`#contacto`) · Iniciar sesión (`/login`) · **Solicitar demo** (rojo). Con
  sesión: «Ir a mi portal» → `/app`. Debajo de `lg`, botón de menú con panel
  (`aria-expanded`, Esc cierra y devuelve el foco); «Solicitar demo» sigue visible.
- **Soluciones:** fuente única `lib/publicSolutions.ts` (claves = `config/ecosystem_hub.php`).
  `solutionHref(clave)` lleva a `/servicios/{clave}`. El índice conserva sus
  anclas `/servicios#clave` y sus áreas. Laravel publica solo las claves de
  `config/public_solutions.php` y devuelve 404 para las demás.
- **Ficha de solución:** `GET /servicios/{clave}` renderiza `Marketplace/Index`
  con `selectedSolution: { key, visibility }`. La visibilidad `main` utiliza la
  ficha del área correspondiente con su acción de demo. `on_request` utiliza
  la ficha sectorial con la acción de consulta. La clave coincide con
  `publicSolutions.ts` y se conserva como solución seleccionada en el formulario.
  Verificado en Chromium a 390 y 1365 px con POS y Tesorería, incluidos
  el regreso al catálogo, el ancla histórica y el 404 de una clave desconocida.
- **Color:** mismo lenguaje que el portal (`components/public/publicUi.ts`): rojo
  para la acción principal, negro para entrar o avanzar, blanco con borde para lo
  secundario. Cada solución tiene un color propio solo como punto o fondo de icono.
- **Tipografía:** Instrument Sans; título de portada 40/60 px seminegrita, secciones
  24–30 px; texto de apoyo `slate-600`. Fondo `#F7F7F5` alternado con bandas blancas.
- **Formularios:** etiquetas visibles, obligatorios con `*`, validación en el cliente y
  errores del servidor junto a cada campo (`metadata.x` → `x`), foco al primer error,
  confirmación dentro de la tarjeta (no aviso flotante), reintento tras 419.
  Consentimiento sin marcar por defecto.
- **Sin cifras ni eventos simulados**, sin «App Hub», sin tarjetas giratorias.
- Las frases de LAUDA 360 que verifican las pruebas viven en la constante `copy` de
  `Welcome.vue` (Prettier no las parte allí).

## Encargo de diseño para Claude

1. **Portada y catálogo público.** Recorre [`/` y `/servicios`](../routes/web.php)
   desde móvil y escritorio. Propón una navegación pública coherente y decide qué
   información del catálogo interesa conservar en la portada. Define el destino
   de `/servicios` y el acceso a cada servicio desde un enlace directo. Mantén
   visibles los recorridos de inicio de sesión, contacto y solicitud del
   Diagnóstico LAUDA 360. El catálogo actual ofrece una solicitud de demo y la
   portada ofrece una solicitud de diagnóstico. Documenta el destino de ambas.
2. **Del portal al ERP interno.** Recorre `/app` y `/app/control` hasta las
   pantallas de [CRM, herramientas fiscales y soporte](../routes/erp.php) a las
   que puede acceder la empresa de prueba. Usa el menú lateral y el encabezado
   del portal como referencia. Propón cómo mostrar la empresa activa, identificar
   la herramienta abierta y volver al portal. Incluye una pantalla operativa y
   los estados sin permiso y de error recuperable. Revisa también el enlace a
   `Mis servicios`, que forma parte de la navegación del paquete.
3. **Entrega.** Comparte el mapa de navegación y la propuesta de diseño en
   escritorio y móvil. Señala qué cambios requieren rutas o datos del backend.
   Codex verifica esos contratos, el acceso por empresa y el uso de las rutas
   anteriores antes de cambiar sus destinos. Para ejecutar el recorrido visual,
   usa datos de prueba y los roles de administradora de empresa y usuaria con
   acceso limitado.
