# Rediseño de los paneles: superadmin y portal del cliente

3 de diciembre de 2026 · rama `claude/diseno-paneles` · **propuesta de dirección, pendiente de aprobación**.

Continúa [`diseno-portal-cliente.md`](diseno-portal-cliente.md). Cuando se apruebe, sustituye lo que ese documento dice del menú lateral y del panel de administración.

## Para quién y para qué

Personas que usan poco la tecnología: quien administra una empresa cliente, su equipo y el personal de LAUDA que atiende a esos clientes. Entran para resolver algo concreto —abrir una aplicación, pagar una factura, confirmar un pago, responder una solicitud— y se van.

El éxito se mide así: al entrar saben qué tienen que hacer hoy, encuentran cualquier página en dos toques y no leen ninguna palabra que no entiendan.

## Diagnóstico

Recorrido en el entorno sintético (escritorio 1365 px y móvil 390 px). Capturas en `/home/laudaerp/laravel/capturas/paneles-2026-12-03/antes-con-datos/`.

| Problema | Dónde | Efecto |
|---|---|---|
| Menú de unas 27 entradas con desplazamiento, todas con el mismo icono de carpeta en «Servicios» | Superadmin | Encontrar una página exige leer la lista completa. |
| Menú de 13 entradas en cinco grupos; «Inicio» y «Panel de control» muestran casi lo mismo | Cliente | Dos entradas para una misma tarea; no se sabe cuál usar. |
| En móvil el menú se abre con un icono de 16 px en la esquina | Ambos | La navegación queda escondida para quien menos la busca. |
| El inicio solo informa de LAUDA 360 y repite los mismos números en dos bloques | Superadmin | No dice si hay comprobantes, solicitudes o mensajes esperando. |
| Listas como mosaico de tarjetas; en Suscriptores cada tarjeta es un formulario abierto con `slug`, proveedor, modo e «ID de cliente» | Superadmin | No se puede comparar ni recorrer; un toque equivocado cambia datos. |
| Títulos con el código en lugar del cliente («AZUL-830117265»), montos como `19116.00 DOP`, textos en inglés («Invoice», «CONTROL CENTER», «workflows») | Superadmin | Hay que traducir mentalmente cada fila. |
| Letra de 12–13 px y etiquetas grises claras | Ambos | Cuesta leer, sobre todo en el teléfono. |
| El aviso amarillo de Inicio explica dos estados entre comillas | Cliente | Pide entender la jerga antes de actuar. |

## Dirección

**Una cosa a la vez, en palabras de todos los días.** Se conserva la identidad de LAUDA (menú oscuro, rojo `#F53003`, Instrument Sans, tarjetas blancas sobre `#F7F7F5`). Cambia la forma de orientarse y de leer.

### 1. El menú muestra áreas; las pestañas muestran páginas

- El menú lateral tiene pocas entradas —las áreas— con letra de 15 px y zona de toque de 44 px. El área abierta lleva fondo, barra roja y texto blanco.
- Cada área reparte sus páginas en **pestañas**, siempre en el mismo sitio: debajo de la barra superior. Solo aparecen si el área tiene más de una página.
- En el teléfono, una **barra inferior** lleva las cuatro áreas de uso diario y «Menú», que abre el menú completo. Es el mismo modelo que en escritorio: área y luego pestaña.
- Qué páginas ve cada persona lo sigue decidiendo `AppSidebar.vue` (rol, permisos y funciones activas). `lib/panelAreas.ts` solo agrupa lo que ya llegó. Una página nueva sin área aparece en «Más»: nunca se pierde.

| Superadmin (8 áreas) | Pestañas |
|---|---|
| Inicio | — |
| Clientes | Empresas · Suscriptores · Suscripciones |
| Cobros | Pagos · Facturas |
| Solicitudes | De activación · De contacto |
| LAUDA 360 | Diagnósticos · Implementación · Transformación · Datos y BI · Branding |
| Catálogo | Tarifas · Implementaciones |
| Servicios | Una por categoría |
| Sistema | Auditoría · Errores |

| Cliente que administra (7 áreas) | Pestañas |
|---|---|
| Inicio | — |
| Aplicaciones | Mis aplicaciones · Conexiones |
| Mi paquete | Suscripción · Servicios · Uso · Armar mi paquete · Cotizaciones |
| Pagos | Facturas · Pagos · Métodos de pago |
| Mi empresa | Datos · Usuarios · Seguridad |
| LAUDA 360 | Diagnóstico · Transformación · Branding · Datos y BI |
| Ayuda (al pie) | — |

Quien entra con acceso de usuario ve Inicio, Conexiones y Ayuda.

Barra inferior: superadmin, Inicio · Clientes · Cobros · Solicitudes · Menú; cliente, Inicio · Paquete · Pagos · Empresa · Menú.

### 2. El inicio responde «¿qué tengo que hacer hoy?»

- Saludo con el nombre y una sección **Pendientes**: una frase y un botón por cada cosa. Sin pendientes, «Todo al día».
- Superadmin: comprobantes por revisar, solicitudes de activación, diagnósticos por gestionar o revisar, mensajes sin leer, facturas vencidas y errores de hoy. Debajo, un **Resumen** de tres cuadros (clientes activos, por cobrar, cobrado en el mes) y el recorrido de LAUDA 360.
- Cliente: compra en curso, aplicaciones por conectar (una sola línea que las nombra) y RNC sin registrar. Todo sale de datos que Inicio ya recibe.
- El rojo queda para lo que tiene a alguien esperando (un comprobante, una compra); el resto usa el botón negro.

### 3. Las listas son filas, no mosaicos

- Una tarjeta con una fila por elemento (`DataList` y `DataRow`). A la izquierda, qué es y una línea de detalle; a la derecha, lo que se compara: fecha, monto y estado. Toda la fila abre el detalle.
- El título es la persona o la empresa, nunca un código. El código va en la línea de detalle.
- Los filtros están a la vista como botones con su conteo (`FilterPills`), no en un menú que hay que abrir.
- Paginación con palabras: «Página 1 de 3», Anterior y Siguiente.

### 4. Estados, montos y tamaños

- Estado en una palabra con icono y color (`StatusPill`): verde listo, ámbar en espera, rojo requiere atención, azul informativo, gris sin novedad. El icono acompaña al color.
- Montos y fechas con `lib/portalFormat.ts` en los dos paneles («RD$19,116.00», «2 dic 2026»). Los totales nunca mezclan monedas.
- Texto principal de 16 px, de apoyo de 14 px en `slate-600`; nada por debajo de 13 px. Botones de 44 px de alto y 15 px de letra (`components/panel/ui.ts`).
- Sin etiquetas en mayúsculas espaciadas dentro del contenido.

### 5. Lenguaje

Sigue lo acordado para el portal y se extiende al superadmin: español en todo, sin «slug», «workflow», «journey», «tenant», «Sub#4» ni notas de construcción («F4B es una bandeja…»). Las claves técnicas que el administrador sí necesita (eventos de auditoría, referencias) van en el detalle, no en el título.

## Qué se rehízo en esta fase

| Pieza | Archivos |
|---|---|
| Marco común | `components/AppSidebar.vue`, `layouts/app/AppSidebarLayout.vue`, `components/AppSidebarHeader.vue`, `lib/panelAreas.ts`, `composables/usePanelNavigation.ts`, `components/panel/{NavAreas,SectionTabs,BottomNav}.vue` |
| Piezas de pantalla | `components/panel/{AttentionList,DataList,DataRow,StatusPill,StatTile,FilterPills,Pager,EmptyState}.vue`, `components/panel/ui.ts` |
| Inicio de superadmin | `pages/Admin/Dashboard.vue` |
| Pagos de superadmin | `pages/Admin/Payments/Index.vue` |
| Inicio del cliente | `pages/App/Home.vue` |
| Facturas del cliente | `pages/Subscriber/Invoices/Index.vue` |

El marco se aplica a todas las pantallas a la vez: las que aún no se rehacen ya tienen el menú por áreas, las pestañas y la barra inferior.

## Plan para extenderlo

| Tanda | Pantallas | Esfuerzo sugerido |
|---|---|---|
| 1 · Cliente | Pagos, Métodos de pago, Suscripción, Servicios, Uso, Datos, Usuarios, Seguridad, Soporte y «Mis aplicaciones» (hoy Panel de control). Ya usan el marco del portal: es aplicar filas, estados y botones. | Alto |
| 2 · Superadmin, listas y detalles | Facturas, Empresas, Suscripciones, Solicitudes de activación, Contactos, Auditoría, Errores y sus detalles. | Alto |
| 3 · Superadmin, edición | Suscriptores (de tarjeta-formulario a fila con edición aparte), Servicios y Catálogo y tarifas. | Alto |
| 4 · LAUDA 360 | Diagnósticos, Transformación y Branding: encabezados, lenguaje y listas. Las dos pantallas gigantes (`ImplementationRequests/Show.vue` y `DataTransformationBi.vue`) solo en encabezado y textos visibles. | Medio |
| 5 · Cierre | Migas coherentes («Inicio»), insignias de pendientes en el menú y revisión completa en móvil. | Medio |

## Para Codex

1. **Puente en `AdminDashboardController`.** Se añadió la prop `overview` (`attention` y `summary`): conteos y sumas de lectura, agrupadas por moneda. Adoptar, ajustar o reemplazar. Sin ella, Inicio muestra solo lo de LAUDA 360.
2. **Prueba de navegador `tests/Fixtures/BusinessQuotes/navigation.mjs`.** Espera cada página como enlace del menú lateral y abre el menú móvil con `[data-sidebar="trigger"]`. Con las áreas, el contrato pasa a ser: cada página configurada se alcanza desde su área o sus pestañas; en móvil el menú se abre con el botón «Abrir el menú completo». No se actualizó ni se ejecutó en esta fase.
3. **Factura por pagar en el Inicio del cliente.** Hoy Inicio no recibe facturas. Para mostrarla en Pendientes hace falta monto, vencimiento y enlace de pago. `TenantAppHubOperationalHomeContractTest` prohíbe en `Home.vue` los textos «Facturas pendientes» y «Cuentas por pagar»: conviene acordar la redacción.
4. **Total adeudado en Facturas del cliente.** «Tienes N facturas por pagar» solo se muestra cuando la lista cabe en una página y no hay filtros, porque con paginación el total quedaría corto. Un total del servidor lo haría siempre exacto.
5. **Insignias en el menú.** Conteos compartidos y baratos (comprobantes, solicitudes, mensajes) permitirían marcar el área que tiene pendientes.
6. **`BusinessTransferReview.vue`.** Se conserva tal cual dentro de la nueva pantalla de Pagos; su formulario aún usa letra y botones anteriores.

## Verificación

- Entorno sintético con SQLite y datos de prueba: `/home/laudaerp/laravel/capturas/paneles-2026-12-03/arnes/` (`env.sh`, `migrate.php`, `seed.php`, `seed-extra.php`, `seed-proofs.php`, `serve.sh`, `shots.mjs`, `estados.mjs`).
- Capturas abiertas en 1365 × 900 y 390 × 844 de las cuatro pantallas, del menú móvil, de las pestañas largas (Servicios, 10 categorías), del modo oscuro y de una persona con acceso de usuario. Sin desbordamiento horizontal ni errores de consola. Carpeta `despues/`.
- Recorrido comprobado en móvil: Menú → LAUDA 360 → pestañas; barra inferior → Empresa → Usuarios.
- `vue-tsc` sin errores en los archivos tocados, ESLint limpio, Prettier en los archivos nuevos y en los que ya lo cumplían, Pint en el controlador.
- Pruebas de contrato que leen archivos de interfaz: 197 archivos, 159 pasan y 38 fallan. Las 38 fallan igual en una copia sin cambios de `ffcf7f5`: no hay regresiones.
- No comprobado: la prueba de navegador del punto 2, las pruebas de funcionalidad con base de datos y las pantallas de `/erp` y de compra más allá de que cargan con el nuevo marco.
