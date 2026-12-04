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

## Superadmin, listas y detalles (tanda 2)

Las listas del superadmin dejan los mosaicos de tarjetas y pasan al patrón ya aprobado en Pagos: una fila por registro, el estado en una palabra, filtros a la vista y toda la fila abre el detalle. Los detalles dejan de ser un volcado de campos y pasan a fichas que se leen (4 de diciembre de 2026).

Piezas nuevas, compartidas por todas estas pantallas:

- `composables/useServerFilters.ts`: los filtros que resuelve el servidor (vuelve a la página 1, espera a que se deje de escribir, no manda «all» ni vacíos) y `query()` para que el detalle regrese a la misma lista. Sustituye el mismo bloque repetido en siete pantallas.
- `components/panel/SearchField.vue`, `SelectField.vue` y `ListCount.vue`: búsqueda con etiqueta visible, filtro secundario y «11 facturas» / «Buscando…».
- `components/panel/FactList.vue`: ficha de solo lectura, un dato por línea; no muestra los datos vacíos.
- `lib/adminLabels.ts`: `adminPillTone` (el mismo criterio de color para `StatusPill`) y `endSentence` (evita «p. m..»).
- `lib/activationRequests.ts`, `lib/auditEvents.ts`, `lib/errorLevels.ts` y `lib/fiscalDocuments.ts`: los nombres en español de estados, hechos de auditoría, gravedades y tipos de comprobante. `fiscalDocuments` lo comparte ahora la factura del cliente.

| Pantalla | Qué cambió |
|---|---|
| Facturas | Totales por moneda en una tabla breve (Por cobrar, Cobrado, Facturado), filtros por estado con conteo, filas con cliente, número, fechas, monto y estado. Si hay un pago parcial dice cuánto falta. |
| Factura (detalle) | Una frase dice cómo está («Venció el 23 nov 2026. Faltan RD$9,794.00 por cobrar.»), tres cifras (total, cobrado, por cobrar), lo facturado como tabla (fichas en el teléfono), pagos recibidos como filas que abren el pago y los datos fiscales con el nombre del comprobante. Se fueron «Overdue», «Qty», «Unit», «Hosted invoice» y «Payment link». |
| Pago (detalle) | «Pago de RD$8,968.00», recibido o sin confirmar, datos con fecha legible, banco, cuenta y nota con su nombre, y la factura que paga como fila. Antes: «Payment #1», «Paid» en rojo, fechas ISO y un bloque JSON. |
| Empresas | Filas con razón social y RNC, «Sin datos fiscales» solo cuando faltan y búsqueda por nombre (el servidor ya la aceptaba). Se quitaron «Transacciones» y «Pendientes», que salían vacías porque el servidor no las envía. |
| Empresa: facturas y pagos, datos fiscales | **Pantallas nuevas.** El servidor ya las servía (`Admin/Company/Transactions/Index` y `Admin/Company/TaxProfile`), pero los archivos no existían: la tarjeta y sus dos botones terminaban en un error 500. |
| Suscripciones | Filas con cliente, fecha que importa (fin de la prueba o del periodo), precio «al mes» o «al año» y estado. Filtros en español («Pago atrasado», «Cada mes»). Las filas no se abren: los botones «Ver» y «Suscriptor» llevaban a rutas que no existen. |
| Solicitudes de activación | Filas con persona, empresa, lo que pidió, fecha y estado; «Enlace vencido» en rojo solo si sigue pendiente. Siete filtros con conteo en lugar de un menú. |
| Solicitud de activación (detalle) | El estado explicado en una frase, cómo contactarle, lo que pidió, su mensaje y el enlace. **Acciones nuevas en pantalla**, con las rutas que ya existían: «Enviar recordatorio» (solo si está aceptada; avisa si ya se envió uno en las últimas 12 horas) y «Descartar solicitud» con confirmación. |
| Solicitudes de contacto | «Sin leer» y «Leídas» con conteo, filas con empresa y asunto, «Marcar todas como leídas» donde el servidor lo permite. |
| Solicitud de contacto (detalle) | Primero el mensaje, luego cómo responderle; tamaño de empresa, reto y acompañamiento con su nombre. Lo demás queda plegado en «Datos técnicos». |
| Auditoría | Cada hecho en palabras («Forma de pago agregada» en lugar de `subscriber_payment_method_created`), quién y sobre qué, y «Falló» en rojo cuando el hecho es un intento fallido. Filtros «Qué pasó» y «Sobre qué» con los mismos nombres. |
| Registro de errores | Mensaje, pantalla, persona, última vez, cuántas veces y gravedad en español. En el detalle, dónde pasó, a quién y cuándo; contexto y rastro quedan plegados y con desplazamiento propio. «Copiar identificador» confirma que copió. |

## Superadmin, Suscriptores (tanda 3)

Suscriptores era la última pantalla con el formulario siempre abierto: seis tarjetas, nueve campos cada una, y «Guardar» en rojo en todas. Ahora es una lista que se lee, y los campos aparecen solo al pedirlos (4 de diciembre de 2026).

- **Una fila por suscriptor**: nombre, país y moneda por su nombre («República Dominicana · Peso dominicano (DOP)»), desde cuándo existe y el estado en una palabra. Filtros Todos, Activos e Inactivos a la vista, con su conteo, y búsqueda por nombre o identificador.
- **«Editar» abre los campos debajo de la fila, de uno en uno.** «Guardar cambios» se enciende solo cuando algo cambió. Con cambios sin guardar no se abre otro suscriptor: avisa y deja elegir entre guardar o cancelar.
- **País, moneda y zona horaria se eligen de una lista** con nombres; antes se escribían a mano como «DO», «DOP» y «America/Santo_Domingo». Un valor guardado que no esté en la lista se conserva como una opción más. Las listas viven en `lib/regionChoices.ts` y las comparte el formulario de Datos de la empresa del cliente.
- **Los errores del servidor salen junto al campo y en español** («Falta este dato», «Ya está en uso. Escribe otro»). Antes se mostraba solo el primero, en inglés, al pie de la tarjeta.
- **Los tres datos del proveedor de pagos quedan plegados** en «Proveedor de pagos (datos técnicos)». Si el error está ahí, el bloque se abre solo.
- **Activar y desactivar están dentro de la ficha**, con lo que implica dicho en una frase. Desactivar pide confirmación ahí mismo; activar no. El texto dice solo lo comprobado en la aplicación (ver el punto 23 de «Para Codex»).
- **Cada acción confirma lo que pasó** sobre la lista: «Se guardaron los cambios de Panadería Sol.», «Comercial Inactiva quedó inactivo.». El servidor no envía ningún aviso al guardar.
- Guardar ya no envía el estado: antes «Guardar» mandaba también `active`, así que una pantalla abierta desde antes podía deshacer el cambio de estado hecho por otra persona.
- El filtro por proveedor solo ofrecía «stripe» y ningún suscriptor creado por el sistema lleva proveedor. Ya no tiene control propio: si llega por la dirección (`?provider=stripe`) se respeta, se anuncia y se quita con «Ver todos».

## Superadmin, LAUDA 360 (tanda 4)

Las cinco pestañas de LAUDA 360 comparten ahora encabezado, migas («Inicio › pestaña») y el mismo trato de filas, cifras y estados que el resto del panel (4 de diciembre de 2026). La profundidad del cambio depende de cuánto fijan las pruebas de contrato de cada pantalla.

- **Diagnósticos** (lista, rehecha): filtros por estado a la vista con su conteo, búsqueda, conteo de resultados, una fila por solicitud (empresa, quién la pidió, tamaño y modalidad, fecha y estado) y paginación en español. Ámbar solo en «Pendiente», que es donde la empresa espera a LAUDA. Abrir una solicitud conserva el filtro para volver.
- **Implementación** (lista, rehecha): cuatro cifras, filtros por estado y por lo que se pidió, búsqueda, y una fila por solicitud con lo que pidió, quién la pidió, el intento cuando no es el primero, la fecha, quién la lleva en LAUDA y el estado. «Sin responsable» sale en ámbar solo si la solicitud sigue abierta. Se quitó «capability» y la nota «F4B es una bandeja de supervisión…»; lo que decía de cierto va en la descripción («abrirla no activa servicios ni inicia trabajos»).
- **Transformación** (lista, rehecha): cinco cifras y una fila por empresa con su etapa, el plan y la definición en palabras («Plan versión 2, presentado · Definición versión 1, lista»), lo que incluye el plan y un enlace a cada documento. Se quitaron «workflows», «journey», «Assessment #» y «Esta superficie termina en…».
- **Branding** (lista, rehecha): una fila por empresa con desde cuándo, cuántas áreas van evaluadas, cuántas requieren atención y el estado. La búsqueda aparece cuando hay más de ocho.
- **Datos y BI** (solo encabezado): encabezado, migas, cifras y estado vacío con las piezas del panel, y letra de 13 px como mínimo. El interior de cada fila queda como estaba: trece pruebas leen este archivo y fijan sus textos (ver el punto 28 de «Para Codex»).
- **Detalle de una solicitud de diagnóstico** (retoque): encabezado con el patrón del panel y vuelta a la lista con el filtro puesto; la mitad izquierda ya no queda en blanco cuando todavía no hay diagnóstico; el estado de la solicitud usa los mismos colores que la lista (antes «Pendiente» salía en verde); «Requiere información» se llama igual que en la lista; las tres etiquetas quedaron unidas a su campo; «Aprobar / habilitar diagnóstico» pasa a «Aprobar y dar acceso al diagnóstico»; letra de 13 px como mínimo. La disposición de dos columnas y varios títulos los fijan sus pruebas y no se tocaron.
- **Tarifas de implementación** (`/admin/transformation-360/commercial-settings`, rehecha): antes «Matriz comercial de implementación», con treinta campos sin etiqueta dentro de tablas que se desbordaban en el teléfono. Ahora cada fila lleva su nombre y sus dos campos con etiqueta, el error del servidor sale junto a la fila y lleva la vista hasta ella, «Guardar tarifas» se enciende solo con cambios, y cada modalidad dice cuántos datos le faltan. La pantalla dice lo que hoy es cierto: las tarifas solo quedan guardadas (ver el punto 26 de «Para Codex»). La versión de la tabla queda plegada en «Datos técnicos».

Pendiente dentro de LAUDA 360, por no poder abrirse con datos en el entorno sintético o por estar fijadas por pruebas: el informe ampliado, el roadmap, el plan, la definición y la ejecución de un diagnóstico, el detalle de una evaluación de Branding y el detalle de una solicitud de implementación. Solo recibirán las migas («Inicio») en la tanda 5.

## Plan para extenderlo

| Tanda | Pantallas | Esfuerzo sugerido |
|---|---|---|
| 1 · Cliente (hecha) | Pagos, Métodos de pago, Suscripción, Servicios, Uso, Datos, Usuarios, Seguridad, Soporte, «Mis aplicaciones» y los detalles de factura, pago y categoría. | Alto |
| 2 · Superadmin, listas y detalles (hecha) | Facturas, Empresas, Suscripciones, Solicitudes de activación, Contactos, Auditoría, Errores y sus detalles. | Alto |
| 3 · Superadmin, edición (hecha) | Suscriptores (de tarjeta-formulario a fila con edición aparte). Catálogo y tarifas y Servicios ya están hechos. | Alto |
| 4 · LAUDA 360 (hecha) | Listas de Diagnósticos, Implementación, Transformación y Branding rehechas; Tarifas de implementación rehecha; Datos y BI y el detalle de un diagnóstico, solo encabezado y retoques. Los demás detalles quedan como estaban. | Medio |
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

18. **Empresas.** `AdminCompanyController::transactions` no envía la moneda de cada factura ni de cada pago, ni la fecha, la forma o la referencia del pago. La pantalla muestra el monto sin moneda («2,537.00») para no afirmar una que no consta; ya lee `currency` si llega. La lista tampoco recibe `transactions`, por eso se quitaron esos dos datos.
19. **Suscripciones.** No hay ruta de detalle (`GET /admin/subscriptions/{id}`) ni de suscriptor (`GET /admin/subscribers/{id}`): los dos botones de cada tarjeta fallaban. Las filas quedan sin enlace hasta que exista una.
20. **Solicitudes de activación.**
    - `remind` y `discard` envuelven sus `abort(422, …)` en un `try/catch` que captura `\Throwable`: el motivo («Ya se envió un recordatorio recientemente») se pierde y el aviso dice solo «No se pudo…». La pantalla se adelanta con las mismas reglas (aceptada; 12 horas; no descartar en prueba ni cliente).
    - Una solicitud pendiente con el enlace vencido no tiene acción en el panel: el reenvío depende de `ActivationsAutoFollowUp`. La pantalla lo dice sin prometer nada.
    - «Vencida» (`expired`) cubre dos casos distintos, el enlace que caducó y la prueba que terminó; no se pueden distinguir desde la interfaz.
21. **Solicitudes de contacto.** Abrir una solicitud no la marca como leída; hay que pulsar el botón. `markAllAsRead` solo actúa con `status=unread`. Los avisos dicen «Marcados como leído: N».
22. **Auditoría y errores.** Los nombres de los hechos viven en `lib/auditEvents.ts`; un hecho nuevo se ve legible aunque no esté en la lista (`invoice_sent` saldría como «Invoice sent»), pero conviene añadirlo en español. Los filtros `user_id` e `ip` solo llegan por la dirección: se conservan y se anuncian, sin campo propio.

23. **Suscriptores: desactivar no cierra el portal.** Comprobado en el entorno sintético el 4 de diciembre de 2026: con el suscriptor inactivo, sus usuarios siguen entrando y ven Inicio, Mis aplicaciones, Facturas, Pagos, Métodos de pago, Suscripción, Servicios, Uso, Usuarios y Seguridad. Solo responden 403 Datos de la empresa y Soporte, y se rechaza contratar servicios y ver o aceptar cotizaciones. La pantalla lo dice tal cual. Si la intención es cerrar todo el portal, hace falta una comprobación común (y entonces cambia el texto de `Admin/Subscribers/Index.vue`).
24. **Suscriptores: datos que nadie lee o valida.** `provider`, `provider_mode` y `provider_customer_id` del suscriptor no los lee ningún código de `app/`; solo los escribe esta pantalla. `timezone` se valida como texto de hasta 64 caracteres, no como zona horaria real, y `country_code` y `currency` solo por longitud: la pantalla ya solo ofrece listas, pero el servidor aceptaría cualquier cosa. `update` responde `back()` sin aviso.
25. **Suscriptores: la moneda no se sincroniza.** Cambiar aquí la moneda no cambia la de sus empresas, y aceptar una cotización exige que las dos coincidan con la cotización (`BusinessQuoteAcceptanceService`, `BusinessCatalogService`). El formulario lo advierte; convendría validarlo en el servidor. También sería útil que la lista recibiera cuántas empresas y usuarios tiene cada suscriptor.
26. **Tarifas de implementación: nada las usa ni enlaza.** `TransformationImplementationCommercialEngine` es lo único que lee la matriz y ningún controlador ni ruta lo llama; `TransformationImplementationCommercialScenarioGenerationContractTest` exige que siga así («preserved for future external flow»). Ninguna pantalla ni menú enlaza a `/admin/transformation-360/commercial-settings`: solo se llega escribiendo la dirección. La pantalla lo dice («el panel todavía no calcula cotizaciones de implementación con ellas»). Cuando se conecte: cambiar ese texto en `CommercialSettings.vue`, darle una entrada (no desde `Transformation360/Index.vue`, cuya prueba la quiere sin capa comercial) y cambiar el aviso «Matriz comercial de Transformación 360 actualizada.» por «Se guardaron las tarifas de implementación.». El guardado valida de una fila en una (lanza al primer error) y el primer guardado crea las quince filas aunque vayan vacías.
27. **Diagnósticos: las notas internas no se pueden borrar.** En `AdminDiagnosisAccessRequestController` el estado se guarda con `'review_notes' => $data['review_notes'] ?? $workflow->review_notes`: un campo vacío llega como `null` y se conserva la nota anterior. Comprobado el 4 de diciembre de 2026: se vació la nota, se guardó y al recargar seguía ahí.
28. **LAUDA 360: textos y disposición fijados por pruebas.** Para pasar a filas y lenguaje llano estas pantallas hay que cambiar sus pruebas en el mismo cambio. En `DiagnosisRequests/Show.vue`: «Estado administrativo de la solicitud», «Inactivar solicitud», «Nuevas solicitudes del tenant» y la disposición (`max-w-[1600px]`, dos columnas con la lista de avance a la izquierda; `DiagnosisAdminLayoutUxContractTest`). En `Transformation360/DataBi.vue`: «Empresas con BI en Plan 360», «Solicitudes activas», «Definiciones listas», «Empresas cuyo Plan 360 incluye esta capacidad.», «Ver solicitud BI», «Ver Diagnóstico 360», «Ver Plan 360», «Esperando solicitud del cliente» y «Oportunidades de mejora mediante BI». Dentro de cada fila de Datos y BI siguen «batches», «runs», «staging» y «Dataset utilizable», ya plegados en «Ver detalles».
29. **LAUDA 360: lo que las listas necesitan del servidor.** Implementación, Transformación y Branding envían la lista completa, sin paginar; Transformación y Branding tampoco filtran en el servidor. La lista de Transformación recibe siempre los cuatro enlaces a documentos, existan o no: convendría que dijera cuáles existen para enlazar solo esos. `currentStage` devuelve «Workflow disponible» cuando no reconoce el estado; mejor «Sin diagnóstico». Las etiquetas de estado de Branding («Activado», «En progreso»…) y de Implementación vienen del servidor y se muestran tal cual.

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
- Superadmin, listas y detalles (`arnes/admin-listas-flujo.mjs`, en 1365 y 390 px): filtrar facturas por estado, abrir una y volver con el filtro puesto, búsqueda sin resultados y «Quitar filtros»; buscar una empresa y abrir sus dos pantallas nuevas; filtrar suscripciones por ciclo; enviar un recordatorio y comprobar que no deja repetirlo; descartar una solicitud con su confirmación; marcar un contacto como leído; filtrar la auditoría por hecho y volver con el filtro; filtrar errores por gravedad y copiar el identificador. Sin desbordamiento ni errores de consola. Capturas en `capturas/paneles-2026-12-03/tanda2/` (`antes`, `despues`, `flujo`, `oscuro`).
- Tras la tanda 2, las pruebas de contrato dan el mismo resultado: 159 pasan y las mismas 38 fallan.
- Suscriptores (`arnes/admin-suscriptores-flujo.mjs`, en 1365 y 390 px): buscar por identificador, lista vacía y «Quitar filtros»; abrir «Editar» y comprobar que «Guardar cambios» espera a un cambio; ver los errores del servidor junto al campo (nombre vacío, identificador repetido) sin perder lo escrito; intentar abrir otro suscriptor con cambios sin guardar; guardar nombre, zona horaria y datos del proveedor y comprobar que quedaron; filtro por proveedor desde la dirección y «Ver todos»; desactivar con confirmación, ver el conteo y el filtro Inactivos, y volver a activar. El flujo deja la base como estaba. Sin errores de consola ni desbordamiento; modo oscuro abierto en ambos tamaños.
- Lo que implica desactivar se comprobó entrando como la clienta de prueba con su suscriptor inactivo (trece páginas del portal) y volviendo a activarlo.
- Tras la tanda 3, las pruebas de contrato dan el mismo resultado: 159 pasan y las mismas 38 fallan.
- LAUDA 360, listas (`arnes/admin-360-listas.mjs`, en 1365 y 390 px, claro y oscuro). Diagnósticos, con los datos reales del entorno sintético: filtrar por «Pendientes», abrir una solicitud, búsqueda sin resultados y «Quitar filtros». Implementación, Transformación y Branding están vacías en ese entorno (las tablas de LAUDA 360 no tienen datos): se comprobó su estado vacío de verdad y, para ver filas, **se inyectaron datos de prueba en el navegador** (se reescribe `data-page` antes de que arranque Vue; el servidor no interviene). Sus filas no se han visto con datos salidos del servidor.
- LAUDA 360, resto (`arnes/admin-360-detalles.mjs`, mismos tamaños). Tarifas de implementación, flujo real: guardar apagado sin cambios, precio sin duración y el error junto a la fila sin perder lo escrito, guardar, comprobar el redondeo del servidor y que quedó guardado, y vaciarlo de nuevo. Detalle de un diagnóstico, con datos reales: encabezado, vuelta a la lista con el filtro, tarjetas sin la columna vacía, etiquetas unidas a sus campos y cambiar el estado a «En revisión» y de vuelta. Datos y BI: vacía de verdad y con dos filas inyectadas. Sin desbordamiento ni errores de consola. La base quedó como estaba (se borraron a mano las quince filas vacías que crea el primer guardado de tarifas y la nota interna del punto 27).
- Tras la tanda 4, las pruebas de contrato dan el mismo resultado: 159 pasan y las mismas 38 fallan.
- No abierto con datos en la tanda 4: informe ampliado, roadmap, plan, definición y ejecución de un diagnóstico, el detalle de una evaluación de Branding y el detalle de una solicitud de implementación (responden 422 o no tienen datos en el entorno sintético). Del detalle de un diagnóstico solo se vieron los estados sin diagnóstico creado (pendiente, en revisión e invitado).
- No comprobado: la prueba de navegador del punto 2, `transition.mjs` (solo se reprodujeron sus selectores del cotizador; emitir quedó deshabilitado porque la transición Business no está activa en el entorno sintético), las pruebas de funcionalidad con base de datos y las pantallas de `/erp` y de compra más allá de que cargan con el nuevo marco.
