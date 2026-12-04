# Rediseño de los paneles: superadmin y portal del cliente

3 de diciembre de 2026 · rama `claude/diseno-paneles` · **dirección aprobada el 4 de diciembre de 2026**. El dueño del producto autorizó extenderla al resto de pantallas sin pedir aprobación de diseño en cada una.

Continúa [`diseno-portal-cliente.md`](diseno-portal-cliente.md) y sustituye lo que ese documento dice del menú lateral y del panel de administración.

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
| Catálogo y tarifas | `pages/Admin/BusinessCatalog/Index.vue`, `components/admin/OfferPriceGrid.vue` |
| Servicios | `pages/Admin/Services/Index.vue` |
| Fichas y formularios | `components/panel/EditCard.vue`, estilos `.panel-form` en `resources/css/app.css` |

El marco se aplica a todas las pantallas a la vez: las que aún no se rehacen ya tienen el menú por áreas, las pestañas y la barra inferior.

## Fichas que se leen antes de editarse

Catálogo y tarifas y Servicios eran mosaicos de tarjetas con el formulario siempre abierto. Ahora siguen un mismo patrón (4 de diciembre de 2026):

- **Ficha de lectura** (`EditCard`): nombre, estado y lo esencial en palabras («RD$1,500.00 al mes», «por cada 500 documentos»). Los campos aparecen al pulsar «Editar» y se cierran con «Cerrar».
- **Campos** con `.panel-form`: etiqueta arriba, control de 44 px, una frase de ayuda debajo cuando hace falta. La etiqueta sigue envolviendo su control, así su nombre accesible no cambia.
- **Tablas para lo que se compara**: niveles de capacidad, precios por nivel y rangos de usuarios. En el teléfono cada fila se apila con sus etiquetas.
- **Opciones marcables como pastillas** para elegir productos u ofertas.
- **Sin precio se dice con palabras** («Precio pendiente», «No se ofrece»), nunca con un cero.

### Catálogo y tarifas

- **Resumen**, la sección inicial: precios por oferta y nivel, lo que incluye cada nivel, adicionales, implementación y condiciones. En un borrador muestra «Antes de publicar», con lo que falta según las reglas de publicación de `BusinessCatalogRules`.
- **Estado de la versión en una frase** (Borrador, Vigente, Programada, Publicada, Retirada) con sus acciones al lado.
- **Secciones en un menú lateral** agrupado: Lo que se vende, Reglas y Herramientas. En el teléfono es una tira que se desplaza. Los nombres de las secciones no cambiaron.
- **Versión publicada**: solo fichas de lectura y un aviso de cómo editarla.
- **Cambios sin guardar** siempre a la vista, en un aviso flotante con «Guardar ahora».
- **Errores del servidor** con el lugar dicho en los nombres de la pantalla: «Descuentos › Promoción de lanzamiento › Empieza: Falta la fecha.».
- El cotizador conserva los nombres que usa `tests/Fixtures/BusinessQuotes/transition.mjs`: botón «Cotizador», etiquetas «Buscar empresa», «Empresa…» e «Implementación…», botones «Buscar», «Calcular cotización» y «Emitir cotización con estas condiciones», y los ids `transition-target` y `transition-confirmed`.

### Servicios

- Cada opción muestra estado, forma de cobro en español (Precio fijo, Por usuario, Por rangos de usuarios, Por consumo) y su precio en la moneda de la opción.
- La pastilla «Cambios sin guardar» marca la ficha que se editó. «Deshacer cambios» sustituye a «Reiniciar».
- Filtros a la vista con conteo; alta de opción en un formulario con errores junto a cada campo.
- Se conservan los textos que exigen `ServiceBundleAdminContractTest` y `ServicePricingTierContractTest` («Bundle comercial», «+ Componente», «+ Regla», «Reglas comerciales», «Rangos de usuarios», «No configurado»).

## Portal del cliente (tanda 1)

Las pantallas del cliente ya usaban el marco del portal. Ahora comparten también listas, estados, botones y formularios con los paneles (4 de diciembre de 2026):

- **Botones**: `portalButton` reutiliza `panelButton`; las veinte pantallas que lo usan pasan a 44 px y 15 px sin tocarlas una por una.
- **Errores en español sencillo**: `lib/portalErrors.ts` convierte los mensajes de validación por defecto del servidor, que llegan en inglés («The name field is required.» pasa a «Falta este dato.»). Un mensaje que ya viene en español se muestra tal cual. Se aplica en Métodos de pago, Usuarios, Soporte y Seguridad.
- **Ayuda y error fuera de la etiqueta**: la etiqueta envuelve solo el nombre y el control; la ayuda y el error van debajo. Así el nombre accesible es exactamente el que se lee.
- **Avisos del servidor sin detalles técnicos**: `GlobalFlashToasts` conserva la frase inicial («No se pudo actualizar») y envía el resto a la consola. Vale para todos los paneles.

| Pantalla | Qué cambió |
|---|---|
| Mis aplicaciones (antes «Panel de control») | Título y migas dicen «Mis aplicaciones» para todos. La nota de conexión nombra las aplicaciones («Para abrir BYS solo falta conectar tu cuenta») en lugar de explicar etiquetas entre comillas. Estado con `StatusPill`. Herramientas fiscales como filas que se abren completas. `Hub.vue` conserva su estructura: Codex lo está editando. |
| Pagos | Filtros a la vista (Todos, Recibidos, En revisión), filas con título en palabras («Pago por transferencia»), monto y estado. |
| Detalle de pago | Estado con `StatusPill`. |
| Detalle de factura | Encabezado con una frase que dice cuánto falta y para cuándo. Si no hay enlace de pago, un aviso lleva a Soporte. Totales sobre fondo claro (el fondo oscuro no se imprimía), tipo de comprobante con nombre («Factura de crédito fiscal» en vez de «31») y, en el teléfono, una ficha por línea. Al imprimir sale solo el documento. |
| Métodos de pago | Lista de lectura con Editar y Eliminar; un solo formulario, arriba al crear y en su fila al editar. Tipo como opciones visibles, datos bancarios poco usados en un desplegable, «Mostrarlo a mis clientes» como casilla. Los errores del servidor ahora aparecen junto al campo y se borran al corregirlo. |
| Suscripción | Una frase de estado («Tu suscripción está activa»), datos solo si existen y «Incluye» como lista. |
| Mis servicios | Solicitadas, Por pagar, Activas y Canceladas en ese orden; filtros solo si hay más de un estado. «Cancelar» es un enlace discreto con confirmación en la misma fila. |
| Categoría de servicios | Filas con precio y estado; el botón aparece solo cuando se puede pedir o quitar. Un único aviso explica por qué no se puede pedir. |
| Uso | Períodos con nombre (Últimos 7 días, Últimos 30 días, Este mes, Otras fechas), totales con su unidad y tabla día por día. En el teléfono, una ficha por día. |
| Datos de la empresa | Campos de 44 px y 15 px, ayudas de 14 px, botón de guardar del ancho de su texto en escritorio. `CompanyProfileForm` conserva sus campos nativos y nombres. |
| Usuarios | Alta en un formulario que se abre con «Agregar a una persona»; cada persona es una fila con «Opciones» (rol, reenviar acceso, desactivar con confirmación). |
| Seguridad | Dos campos, «Mostrar lo que escribo» y una frase que dice qué pasa al guardar. |
| Soporte | Estados agrupados (Esperando respuesta, Respondida, Cerrada), filtros con conteo y formulario sin el campo «Tema». La respuesta se vacía al enviarla. |

## Plan para extenderlo

| Tanda | Pantallas | Esfuerzo sugerido |
|---|---|---|
| 1 · Cliente (hecha) | Pagos, Métodos de pago, Suscripción, Servicios, Uso, Datos, Usuarios, Seguridad, Soporte, «Mis aplicaciones» y los detalles de factura, pago y categoría. | Alto |
| 2 · Superadmin, listas y detalles | Facturas, Empresas, Suscripciones, Solicitudes de activación, Contactos, Auditoría, Errores y sus detalles. | Alto |
| 3 · Superadmin, edición | Suscriptores (de tarjeta-formulario a fila con edición aparte). Catálogo y tarifas y Servicios ya están hechos. | Alto |
| 4 · LAUDA 360 | Diagnósticos, Transformación y Branding: encabezados, lenguaje y listas. Las dos pantallas gigantes (`ImplementationRequests/Show.vue` y `DataTransformationBi.vue`) solo en encabezado y textos visibles. | Medio |
| 5 · Cierre | Migas coherentes («Inicio»), insignias de pendientes en el menú y revisión completa en móvil. | Medio |

## Para Codex

1. **Puente en `AdminDashboardController`.** Se añadió la prop `overview` (`attention` y `summary`): conteos y sumas de lectura, agrupadas por moneda. Adoptar, ajustar o reemplazar. Sin ella, Inicio muestra solo lo de LAUDA 360.
2. **Prueba de navegador `tests/Fixtures/BusinessQuotes/navigation.mjs`.** Espera cada página como enlace del menú lateral y abre el menú móvil con `[data-sidebar="trigger"]`. Con las áreas, el contrato pasa a ser: cada página configurada se alcanza desde su área o sus pestañas; en móvil el menú se abre con el botón «Abrir el menú completo». No se actualizó ni se ejecutó en esta fase.
3. **Factura por pagar en el Inicio del cliente.** Hoy Inicio no recibe facturas. Para mostrarla en Pendientes hace falta monto, vencimiento y enlace de pago. `TenantAppHubOperationalHomeContractTest` prohíbe en `Home.vue` los textos «Facturas pendientes» y «Cuentas por pagar»: conviene acordar la redacción.
4. **Total adeudado en Facturas del cliente.** «Tienes N facturas por pagar» solo se muestra cuando la lista cabe en una página y no hay filtros, porque con paginación el total quedaría corto. Un total del servidor lo haría siempre exacto.
5. **Insignias en el menú.** Conteos compartidos y baratos (comprobantes, solicitudes, mensajes) permitirían marcar el área que tiene pendientes.
6. **`BusinessTransferReview.vue`.** Se conserva tal cual dentro de la nueva pantalla de Pagos; su formulario aún usa letra y botones anteriores.

7. **Listas vacías del catálogo.** `discounts` y `addons.*.capacity` llegan como `[]` cuando están vacías. La pantalla las trata como objeto para poder agregar el primer elemento; antes «Añadir» en Descuentos no hacía nada. Conviene que el servidor las envíe como objeto.
8. **Mensajes de `BusinessCatalogRules`.** La pantalla traduce la ruta («discounts.codigo.starts_at») y tres mensajes genéricos. Los demás se muestran tal cual; algunos son técnicos («Se requiere una colección.»).
9. **Servicios, correcciones de comportamiento.** Se arreglaron tres fallos de la pantalla anterior, para revisión:
   - El bloque del bundle mostraba el código literal («{ bundleSummary(row) }») por usar una sola llave.
   - `snapshotRow` guardaba `bundle` dentro de cada rango, así que «Reiniciar» no lo restauraba.
   - Una opción recién creada no aparecía hasta recargar; ahora se suma a la lista al llegar en `children`.
   - Las etiquetas decían «(USD)»; ahora muestran la moneda de la opción.
10. **«Bundle comercial».** Se dejó el término porque lo exige la prueba de contrato. Si se quiere otro nombre para el usuario («Paquete con descuento»), hay que cambiar la prueba.
11. **Mensajes de validación en inglés.** No existe `lang/es` y `APP_LOCALE` es `en`: toda validación responde en inglés. El portal traduce los más comunes en `lib/portalErrors.ts`; la solución de fondo es añadir las traducciones del servidor.
12. **Métodos de pago.**
    - Al fallar, el servidor adjunta el error de la base de datos al aviso («No se pudo actualizar: SQLSTATE…», con ruta y consulta). La interfaz ya no lo muestra, pero sigue viajando en la respuesta.
    - El índice único `(company_id, name)` cuenta los métodos eliminados: no se puede reutilizar el nombre de uno borrado.
    - `mode` (`test`/`live`) se exige también para transferencia o efectivo y por defecto es `test`. La pantalla lo pregunta como «¿Ya está listo para cobrar?».
13. **Soporte.** El aviso dice «Ticket creado»; el portal habla de «solicitudes». `storeTicket` no guarda `category`, por eso se quitó el campo «Tema». `last_reply_at` se llena al crear la solicitud.
14. **Uso.** `by_service.unit_name` llega vacío; la unidad se toma de los registros del período.
15. **Suscripción.** El estado de los elementos de Business llega como frase («Incluido en Business», «Business: …»). La pantalla lo convierte en «Incluida» o «Por revisar».
16. **Textos fijados por pruebas.** «Ciclo de facturación» y «Ciclo independiente para esta solución» (Mis servicios), «Balance pendiente» y «Comprobante fiscal» (factura), y el nombre «Panel de control» en `navigationByRole.ts` siguen ahí porque los exigen las pruebas de contrato. La pantalla ya se titula «Mis aplicaciones».
17. **`Hub.vue`.** Solo cambian tres líneas (miga, título y título de la primera sección, ahora «Las que ya tienes»), lejos de los cambios sin confirmar del checkout principal. «Apps disponibles» queda como estaba para que se resuelva con el cambio a «Catálogo de aplicaciones».

## Verificación

- Entorno sintético con SQLite y datos de prueba: `/home/laudaerp/laravel/capturas/paneles-2026-12-03/arnes/` (`env.sh`, `migrate.php`, `seed.php`, `seed-extra.php`, `seed-proofs.php`, `serve.sh`, `shots.mjs`, `estados.mjs`).
- Capturas abiertas en 1365 × 900 y 390 × 844 de las cuatro pantallas, del menú móvil, de las pestañas largas (Servicios, 10 categorías), del modo oscuro y de una persona con acceso de usuario. Sin desbordamiento horizontal ni errores de consola. Carpeta `despues/`.
- Recorrido comprobado en móvil: Menú → LAUDA 360 → pestañas; barra inferior → Empresa → Usuarios.
- `vue-tsc` sin errores en los archivos tocados, ESLint limpio, Prettier en los archivos nuevos y en los que ya lo cumplían, Pint en el controlador.
- Pruebas de contrato que leen archivos de interfaz: 197 archivos, 159 pasan y 38 fallan. Las 38 fallan igual en una copia sin cambios de `ffcf7f5`: no hay regresiones.
- Catálogo y tarifas, flujo real en el entorno sintético (`arnes/catalogo-flujo.mjs`): editar un producto, agregar un descuento, ver el error del servidor sin fechas, guardar, publicar, comprobar que la versión vigente no ofrece edición, calcular una cotización con los selectores de la prueba de Codex y revisar el historial. Capturas de cada sección en escritorio y móvil (`catalogo/final/`).
- Servicios (`arnes/servicios.mjs`): editar precio, activar el bundle con dos componentes y una regla, guardar, crear una opción y verla aparecer, filtrar por estado.
- Tras estos cambios, las pruebas de contrato dan el mismo resultado: 159 pasan y las mismas 38 fallan.
- Portal del cliente (`arnes/cliente-flujo.mjs`, en 1365 y 390 px): crear un método de pago sin nombre y ver el error junto al campo, crearlo, editarlo y eliminarlo; abrir el alta y las opciones de un usuario; enviar una solicitud de soporte, abrirla y responder; cambiar de período en Uso; ver el error de confirmación en Seguridad; abrir y cerrar la confirmación de cancelar en Mis servicios. Sin errores de consola ni desbordamiento. Capturas de las quince pantallas en `tanda1/despues/`.
- Tras la tanda 1, las pruebas de contrato dan el mismo resultado: 159 pasan y las mismas 38 fallan.
- No comprobado: la prueba de navegador del punto 2, `transition.mjs` (solo se reprodujeron sus selectores del cotizador; emitir quedó deshabilitado porque la transición Business no está activa en el entorno sintético), las pruebas de funcionalidad con base de datos y las pantallas de `/erp` y de compra más allá de que cargan con el nuevo marco.
