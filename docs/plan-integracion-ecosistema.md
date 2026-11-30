# Plan de integración de Social, CRM, Tesorería y Asistente

28 de noviembre de 2026 · Revisión de código, migraciones, contratos y pruebas existentes.

## Punto de partida

POS, eCF, Cumplimiento y ByS son la referencia de integración de LAUDA. Los cuatro están registrados como pares de [Business Identity](../config/business_identity.php). El patrón incluye empresa explícita, membresía, enlace de cuentas, entrada desde el Hub y revocación. LAUDAAPI también cuenta con catálogo de servicios, contratación por plan y activación de derechos de acceso. Reutilizaremos esos flujos según corresponda a cada producto.

| Proyecto | Qué encontramos | Qué falta cerrar |
| --- | --- | --- |
| **Social** | `social` ya tiene entrada en el catálogo y en la tienda. Una [migración](../database/migrations/2026_08_27_141500_activate_social_technical_ready_for_ecosystem_hub.php) lo deja técnicamente activo y sin cobro. Su repositorio tiene `/launch`, verificación del token y vínculo local. Hay una [prueba central de acceso](../tests/Feature/AppHub/SocialEntitlementLaunchE2ETest.php). | Completar la prueba entre las dos apps, revisar el enlace de cuentas existentes, probar un mismo actor en dos empresas y comprobar qué ocurre con una sesión abierta al revocar el acceso. Validar el precio antes de habilitar cobro, si corresponde. |
| **CRM** | El CRM externo `crm` está preparado en el catálogo y tiene contratos con Social para leads y con POS para propuestas. El CRM interno `erp_crm` sigue en [las rutas del ERP](../routes/erp.php) y usa `company_id`. El externo usa Teams y tiene suscripciones propias. | Acordar qué CRM será dueño de qué datos y cómo convivirán. Vincular empresa central con Team y membresías locales. Definir el trato de datos y suscripciones existentes antes de cualquier traslado. |
| **Tesorería** | Tiene API por conexión, recepción de CxP de ByS, eventos, acuses, correcciones y evidencia local de MySQL. Usa `user_id` como ámbito empresarial y `actor_user_id` para la persona. Su contrato documenta la integración remota como pendiente. | Incorporar acceso central y conectar un flujo de CxP con ByS. Verificar efectos de parciales, reversos y reintentos entre ambas apps antes de habilitarlo a clientes. |
| **Asistente** | Tiene contexto de empresa y sucursal, webhook de WhatsApp, credenciales de integración, traspaso a un operador y cliente POS con catálogo de capacidades. | Vincular empresa, sucursal, canal y roles con LAUDAAPI. Validar alcance de credenciales POS, revocación, deduplicación de mensajes y aislamiento entre empresas. |

Este diagnóstico se basa en los repositorios accesibles. La configuración desplegada, los planes comerciales vigentes y el estado real de los tenants requieren comprobación en el entorno piloto.

## Fases de ejecución

Las estimaciones corresponden a jornadas efectivas de backend, con pruebas y revisión técnica. El diseño puede avanzar en paralelo tras acordar qué datos y estados recibirá la interfaz.

**Fases 0 y 1 cerradas en local.** El [registro del piloto de Social](social-fase-0-contrato-piloto.md) documenta el contrato de Business Identity, los estados del Hub y la validación HTTP y en Chromium. El piloto sin cobro queda listo para su configuración en un ambiente operativo.

**Fase 2 cerrada en local.** El [piloto del CRM externo](crm-fase-2-piloto.md) comprobó el vínculo del Hub con dos equipos, el borrador de propuesta en POS, el retorno del evento a CRM y la revocación. Falta configurar y habilitar el piloto en un ambiente operativo.

**Fase 3 cerrada en local.** El [piloto de Social → CRM](social-crm-fase-3.md) entregó un lead a cada equipo vinculado, recuperó el mismo registro tras perder el acuse y verificó el bloqueo y la recuperación tras revocar y restablecer un vínculo. La interfaz de Claude ya usa el contrato estable de estados. Chromium comprobó que «Abrir en CRM» lleva a la ficha del equipo correcto en móvil y escritorio. La activación en un ambiente operativo sigue pendiente.

**Fase 4 implementada y verificada en SQLite.** El [piloto de Tesorería y ByS](tesoreria-bys-fase-4.md) documenta el recorrido por HTTPS con aprobación, pagos parciales, devoluciones y recuperación de acuses. La prueba conjunta en MySQL sigue pendiente y forma parte del cierre de la fase.

**Fase 5 cerrada en local.** El [piloto de Asistente y POS](asistente-pos-fase-5.md) comprobó el acceso desde el Hub, la disponibilidad por sucursal, el traspaso a un operador y el bloqueo por revocación. El entorno operativo de Meta queda pendiente de activación.

**Fase 6 cerrada en preparación y pruebas locales.** El [procedimiento de cierre operativo](cierre-operativo-pilotos-fase-6.md) reúne la evidencia, las regresiones y los pasos de activación, diagnóstico y suspensión por servicio. La aceptación en los entornos piloto sigue pendiente.

| Fase | Trabajo de Codex y criterio de cierre | Trabajo de Claude | Esfuerzo y modelo Codex |
| --- | --- | --- | --- |
| **0. Contrato común y piloto** | Comparar el flujo de identidad, aprovisionamiento y cancelación de los cuatro pares existentes. Fijar por servicio claves, mapeo de empresa y actor, roles, modalidad comercial, datos de prueba y escenario piloto. Acordar el criterio de revocación y qué se reutiliza del Hub y Business Identity. Cierra con la matriz y el contrato del primer servicio. | Diseñar el patrón común del Hub, activación y entrega a la app externa con estados de carga, error, sin acceso y reintento. | **1–2 días** · Astra `high` para arquitectura, Sol `medium` para inventario y contratos. |
| **1. Social en el Hub** | Separar empresa y actor en Social. Reutilizar el catálogo e incorporar Business Identity con vínculo de empresa y membresías. Verificar cambio de empresa, alcance de datos, reintentos y revocación con sesión abierta. Cierra con el piloto sin cobro y pruebas entre ambas apps. | Ficha, activación y estados de acceso o vínculo pendiente. Validar el recorrido Hub → Social y regreso. | **7–12 días** · Sol `medium` para implementar, Astra `high` para identidad y migración. |
| **2. CRM externo en el Hub** | Inventariar tenants, datos y suscripciones de ambos CRM. Proponer que el CRM externo sea dueño de las nuevas oportunidades del piloto y que el CRM interno atienda sus registros históricos mientras se valida la transición. Vincular empresa ↔ Team, aprovisionar membresías y verificar entrada y revocación. Probar una oportunidad → propuesta POS → evento de vuelta. | Entrada al CRM correcto, estados de vinculación y seguimiento de la propuesta POS. | **3–5 días** · Astra `high` para identidad, datos y suscripciones. Sol `medium` para implementar y probar. |
| **3. Social → CRM** | Fijar empresa de destino y referencia del lead. Reutilizar el envío Social y la recepción CRM. Probar entrega, reintento y rechazo de empresa ajena. Cierra cuando dos entregas del mismo lead dejan un registro en el CRM correcto y se registra el resultado en Social. | Estado de envío del lead, acceso al registro CRM y recuperación ante un fallo. | **1–2 días** · Sol `medium`. |
| **4. Tesorería y primer flujo ByS** | Integrar acceso central conservando empresa y actor separados. Usar el contrato de CxP y eventos existente. Flujo piloto en MySQL de obligación ByS → solicitud → aprobación → pago confirmado → evento y actualización en ByS. Probar acuse, duplicados, pagos parciales y reversos. POS → Tesorería se evaluará después del flujo ByS según el caso de negocio, por ejemplo reembolsos. | Entrada desde ByS, solicitud y seguimiento con estados de recepción, aprobación, confirmación y reverso. | **4–7 días** · Astra `high` para contrato y consistencia. Sol `medium` para adaptadores y pruebas. |
| **5. Asistente y primer flujo POS** | Añadir activación y entrada desde el Hub. Vincular empresa, sucursal, número WhatsApp y permisos POS. Empezar con una consulta POS de solo lectura y traspaso a un operador. Probar en canal de pruebas webhooks repetidos, números o sucursales ajenos y revocación. Evaluar las acciones de escritura después del piloto. | Configuración de WhatsApp y sucursal, estado de conexión y traspaso a un operador. | **3–5 días** · Astra `high` para aislamiento y responsabilidades. Sol `medium` para integración y pruebas. |
| **6. Cierre operativo** | Consolidar las pruebas del piloto, ejecutar regresiones de POS, eCF, Cumplimiento y ByS, probar diagnóstico y reintento cuando falle una entrega, y dejar el procedimiento de activación y reversión por servicio. El piloto de cada app puede abrir al cumplir sus propios criterios. | Verificación de los recorridos y estados de error en escritorio y móvil. | **1–2 días** · Sol `medium`, Astra `high` para bloqueos que crucen servicios. |

**Total de backend estimado en 20–35 jornadas efectivas, incluida la fase 0.** La estimación cubre los flujos piloto descritos. Un traslado masivo de datos, nuevos precios o cobros, una integración bancaria y nuevas acciones del Asistente requieren dimensionamiento propio cuando se defina su alcance.

## Forma de trabajo entre Codex y Claude

- **Antes de cada fase**, comunicar al usuario el alcance, el modelo y el esfuerzo de razonamiento. La fase se entrega completa con sus criterios de cierre, salvo un bloqueo verificable.
- **Codex** se encarga de Laravel, rutas, servicios, modelos, migraciones, SSO, permisos, contratos, integraciones y pruebas. Entrega a Claude endpoints o props de Inertia, ejemplos anonimizados y estados reales. Para pagos, comparte los eventos y transiciones permitidas.
- **Claude** se encarga de UX, diseño, textos de interfaz y frontend Vue/Inertia. Entrega el recorrido y los componentes con estados de carga, vacío, error, falta de permiso y recuperación. Trabaja en paralelo cuando el contrato de interfaz está acordado. Codex verifica el recorrido conectado al backend.
- **Cada integración** cierra con un recorrido entre aplicaciones usando datos de prueba, acceso por empresa y rol, rechazo de accesos ajenos, revocación, regresión pertinente y evidencia reproducible. Los flujos de eventos incluyen trazabilidad por correlación y reintento sin duplicar efectos. Antes del cobro se confirma quién factura y se prueba el ciclo comercial que corresponda.
- **Modelo de trabajo**. Usar GPT-6.2 Sol `medium` por defecto. Usar `low` para cambios mecánicos acotados y GPT-6.2 Astra `high` cuando haya que decidir sobre identidad, migración o efectos financieros entre repositorios. Los esfuerzos por fase son una recomendación de este plan. [Modelos y esfuerzo de razonamiento en ChatGPT Work y Codex](https://learn.chatgpt.com/docs/models)

El plan queda preparado para la aceptación y activación de los pilotos por servicio. La prueba conjunta de Tesorería y ByS en MySQL se mantiene aplazada.
