# Social en LAUDAAPI — contrato del piloto

Fase 0 · 28 de noviembre de 2026 · Inventario, decisión técnica y criterios para implementar la fase 1.

## Decisión

Integrar Social como par de **Business Identity**. Reutilizar el vínculo explícito de empresa y cuenta que usan POS, eCF, Cumplimiento y ByS. Añadir en Social el contexto de empresa y las membresías, más la comprobación del acceso central durante una sesión local. El piloto será sin cobro y operará con datos de prueba. Compras, precios y el envío de leads a CRM tienen fases propias.

El SSO actual funciona como entrada inicial. La cuenta social que recibe el acceso está ligada a un solo `lauda_company_id`, `lauda_user_id` es único y los datos operativos se consultan por el `user_id` autenticado. Agregar otro registro de acceso conservaría los problemas de separación de datos y permisos. La decisión de adoptar Business Identity incluye adaptar el ámbito de los datos en Social. [Controlador de entrada actual](../../sociallaudaapi/app/Http/Controllers/Auth/CentralLaunchController.php) · [Esquema de vínculo actual](../../sociallaudaapi/database/migrations/2026_08_27_140500_add_lauda_central_identity_to_users_table.php) · [Modelo de publicaciones](../../sociallaudaapi/app/Models/SocialPost.php)

## Patrón existente y diferencia con Social

LAUDAAPI registra una empresa por servicio, una cuenta por actor y una membresía por actor y vínculo empresarial. El flujo de solicitud, prueba, confirmación y acuse permite recuperar una vinculación incompleta. Para abrir la aplicación exige membresía, derecho de acceso y vínculo confirmado. El receptor autentica a su usuario con su login local y MFA cuando corresponda, verifica su acceso local y entrega el contexto de empresa. La desvinculación central y la local actúan sobre sus respectivos registros. Comprobar el acceso central en una sesión ya abierta en Social requiere trabajo adicional. [Registro central](../app/Services/BusinessIdentity/IdentityRegistry.php) · [Entrada y desvinculación central](../app/Services/BusinessIdentity/CentralIdentityService.php) · [Receptor de referencia](../../byslaudaapi/app/Services/BusinessIdentity/ReceiverIdentityService.php)

| Servicio | Empresa y autoridad local | Qué aporta al piloto |
| --- | --- | --- |
| `pos` | `Company` activa y seleccionada. Propietario para vincular la empresa, personal con acceso local por sucursal para operar. | Validar tanto la empresa del lanzamiento como los permisos operativos en destino. [Contexto POS](../../poslaudaapi/app/Services/BusinessIdentity/LocalIdentityContext.php) |
| `ecf` | La identidad local de la empresa corresponde al usuario titular en este flujo. | Un adaptador por producto permite conservar la identidad fiscal propia. [Contexto eCF](../../ecflaudaapi/app/Services/BusinessIdentity/LocalIdentityContext.php) |
| `cumplimiento` | Empresa fiscal representada por un usuario, con permisos del actor resueltos por `FiscalCompanyService`. Propietario para vincular. | Conservar la distinción entre empresa fiscal y actor delegado. [Contexto Cumplimiento](../../cumplimientolaudaapi/app/Services/BusinessIdentity/LocalIdentityContext.php) |
| `bys` | `BysCompany`, propietario y membresías activas. El mismo actor puede operar en empresas distintas según sus permisos. | Referencia más cercana para separar la empresa, la cuenta y sus membresías. [Contexto ByS](../../byslaudaapi/app/Services/BusinessIdentity/LocalIdentityContext.php) |
| `social` | `/launch` recibe el token del Hub, abre sesión y guarda los identificadores centrales en el usuario local. El middleware de operación revisa estado local. Facturas y pagos tienen rutas autenticadas fuera de ese middleware. | Conservar el catálogo y la autoridad comercial del Hub. Adaptar identidad y alcance de todas las rutas de empresa del piloto, incluidas las que se abran directamente. [Rutas Social](../../sociallaudaapi/routes/web.php) · [Middleware actual](../../sociallaudaapi/app/Http/Middleware/EnsureTenantAccess.php) |

### Activación y revocación son operaciones distintas

- **Derecho de acceso.** LAUDAAPI tiene la autoridad. El resolver verifica empresa activa, membresía, rol y derecho comercial vigente en cada apertura. El derecho comercial actual se resuelve por `subscriber_id`. Si dos empresas comparten suscriptor, cada una requiere habilitación y vínculo propios para entrar al piloto. Los datos de prueba usarán el catálogo `social` y un ítem activo sintético. El catálogo del repositorio prevé Social activo sin cobro. [Resolver](../app/Services/LaudaErp/ServiceAccessResolver.php) · [Migración de disponibilidad](../database/migrations/2026_08_27_141500_activate_social_technical_ready_for_ecosystem_hub.php)
- **Vínculo y roles.** Central autoriza a `owner` o `admin` a gestionar el vínculo empresarial y Social exige que la cuenta sea propietaria de la empresa local elegida. Un `member` existente puede vincular su propia cuenta después del vínculo empresarial y operar según su rol local. El rol `billing` por sí solo no da acceso operativo. El piloto conserva el rol local como límite adicional.
- **Corte de acceso.** Central vuelve a evaluar empresa, actor, membresía, vínculo activo y derecho vigente al autorizar una operación de una sesión gestionada. Social exige además su membresía local activa. Una cancelación efectiva, baja de membresía o desvinculación bloquea el siguiente acceso protegido posterior a la revocación. La baja de una membresía central afecta al suscriptor completo. Para retirar un solo espacio se revoca el vínculo empresarial o individual correspondiente. Cancelar el derecho comercial puede dejar intacto el vínculo para una futura activación. Desvincular exige volver a confirmar el vínculo, y no cancela la suscripción.

## Contrato de implementación de la fase 1

| Paso | LAUDAAPI | Social |
| --- | --- | --- |
| Habilitar | Autoriza el piloto por empresa explícita. Mantiene un solo catálogo y usa credenciales de Business Identity propias de Social y del ambiente. | Los espacios gestionados del piloto usan Business Identity como única vía de entrada desde el Hub. Conserva el login y la operación autónoma de los espacios independientes. |
| Vincular | Inicia la solicitud para la empresa exacta. Registra confirmación y acuse por actor y empresa, con reintento idempotente. | Autentica al actor local y pide selección explícita de empresa. Un espacio existente exige control demostrado por su titular. El correo solo puede servir de dato de contacto. Las cuentas y asociaciones en conflicto se revisan antes de vincular. |
| Abrir | Reutiliza el launcher de empresa explícita. Verifica nuevamente derecho, rol y vínculo listo. Emite el comprobante breve de Business Identity con destino fijo. | Valida comprobante, vigencia, consumo y asociación vigente. Conserva la autenticación local y fija el contexto de empresa para la petición. La misma persona puede alternar entre empresas autorizadas con la misma cuenta. |
| Operar | Autoriza en un canal autenticado de servicio a servicio según la empresa, actor y generación del vínculo. Usa la política central vigente, sin cachear decisiones positivas entre peticiones en el piloto. | Obtiene el actor desde su sesión y la empresa desde un contexto validado por petición. Aplica ámbito de empresa a las consultas, archivos y acciones del piloto. Revalida permisos locales y autorización central en cada petición protegida. Las acciones de envío externo quedan deshabilitadas para el piloto. |
| Revocar o recuperar | Registra la baja del acceso y su alcance. Ofrece una nueva confirmación cuando se retiró el vínculo. | Cierra el contexto de esa empresa ante una denegación. Si la verificación central falla temporalmente, bloquea la operación y ofrece reintentar. Otro contexto autorizado debe seguir funcionando. El acceso local no sustituye la comprobación central para una empresa gestionada. |

La migración conserva los datos locales y su procedencia. Para el piloto se propone asociar una empresa Social a cada ámbito local preexistente que se apruebe, con membresías explícitas y autorías separadas. Los registros sin asociación inequívoca quedan pendientes de revisión. Preparar un informe de asociación y una migración verificable antes de evaluar cuentas operativas. Toda escritura de la prueba usa datos descartables y cada entrega incorpora un interruptor de piloto por empresa. Desactivarlo bloquea accesos gestionados y conserva sus datos y vínculos para recuperación.

## Matriz de aceptación

Fixture base con dos empresas A y B y dos espacios Social con borradores distintos. Ana es propietaria en A y miembro en B, con una sola cuenta local. Bruno es miembro solo en A. Se añade una cuenta existente con vínculo pendiente y se repite el caso de habilitación compartiendo `subscriber_id` cuando corresponda. Todos los datos y canales del piloto serán sintéticos.

| Caso | Resultado verificable |
| --- | --- |
| Activación | Un ítem pendiente deja Social sin apertura. Un ítem activo habilita la acción de conectar en la empresa piloto. Una segunda empresa del mismo suscriptor sin habilitación sigue fuera del piloto. |
| Empresa y miembro | La propietaria confirma el vínculo A. Bruno puede completar su vínculo personal con A y abrir solo A. Un miembro no puede vincular la empresa ni usar el rol `billing` como permiso operativo. |
| Cuenta nueva y existente | Una cuenta local nueva, autenticada y con acceso local, puede completar su vínculo. El titular de una cuenta existente conserva sus datos al confirmar. Una coincidencia de correo sin el consentimiento local deja la cuenta sin cambios. |
| Conflicto y recuperación | Se informa un conflicto cuando dos empresas reclaman el mismo espacio Social. Repetir una confirmación pendiente recupera el proceso sin duplicar vínculos, membresías ni borradores. |
| Aislamiento | Ana puede alternar A y B y mantener una pestaña por empresa. Ambas muestran solo sus borradores. Bruno no puede leer ni modificar datos de B. Un actor invitado a A ve los datos de A compatibles con su rol. |
| Apertura | Hub → Conexiones → Social → regreso usa la empresa correcta. Comprobantes vencidos, ya usados o emitidos para otra aplicación se rechazan y se puede pedir un enlace nuevo. |
| Baja individual | Con Social abierto, retirar la membresía de Bruno para A bloquea su próxima petición protegida. Ana conserva permisos en ambas empresas. |
| Baja comercial y desvinculación | Cancelar el derecho de A bloquea nuevas aperturas y la siguiente operación de su sesión gestionada. Desvincular por separado invalida el lanzamiento de A. B permanece operativo cuando sus derechos siguen vigentes. |
| Fallo de verificación | Una caída temporal de LAUDAAPI impide operar en el espacio gestionado. Al recuperar el servicio se revalida el derecho actual. Los espacios independientes conservan su recorrido local. |
| Operación básica y reversión | Crear y leer borradores con permisos correctos. Verificar cambios de roles y bloqueo mediante URL directa. Desactivar el piloto y recuperar el acceso con una nueva comprobación, con los datos preservados. |

## Entrega de interfaz para Claude

El Hub entrega `entitled`, `integration_ready` y `state`. Para Social gestionado, el [contrato C14](propuesta-navegacion.md#contrato-de-conexión-de-aplicaciones-del-hub-c14) distingue `ready`, `member_pending` y `company_pending` y expone `connection_action` según el rol. El navegador recibe `launch_url` para abrir o `connect_url` para revisar el vínculo. Los comprobantes y credenciales se gestionan en el intercambio de identidad.

| Vista | Estado y acción principal |
| --- | --- |
| Social disponible sin acceso | «Ver Social». Mostrar la ficha. El piloto sin cobro se activa mediante autorización controlada. |
| Acceso activo, vínculo pendiente | «Conectar Social». Si el actor no administra la empresa y aún falta el vínculo empresarial, explicar quién debe completarlo. |
| Vínculo listo | «Abrir Social». Mostrar la empresa activa y mantener un regreso claro al Hub. |
| Acceso retirado o verificación temporalmente indisponible | Mostrar un mensaje de acceso retirado o de servicio temporalmente no disponible. Ofrecer volver al Hub o reintentar según el caso. |

## Construcción y evidencia

1. Social, empresa y membresías, mapeo local y alcance de datos del piloto. **2–3 jornadas.**
2. Business Identity, alta controlada en el Hub y recorrido de dueño y miembro. **2–4 jornadas.**
3. Verificación de acceso en sesión y recuperación. **2–3 jornadas.**
4. Prueba HTTP entre aplicaciones con dos empresas, más prueba visual del flujo y reversión. **1–2 jornadas.**

**Fase 1 cerrada en local.** El piloto incorpora empresas, membresías y borradores de texto por empresa, vínculo desde el Hub y verificación central de cada petición protegida. El recorrido HTTP aislado pasó con dos empresas y dos actores. Verificó el vínculo de propietario y miembro, la separación de borradores, la asociación idempotente de un borrador previo, la baja de membresía, la cancelación y reactivación del derecho, la revocación del vínculo con una sesión abierta y el bloqueo durante una indisponibilidad central. Chromium verificó la apertura desde LAUDAAPI, la creación de un borrador y el aislamiento en la vista de Social. Se comprobaron ventanas de escritorio de 1365 × 900 y móviles de 390 × 844. Pasaron 59 pruebas focalizadas de LAUDAAPI.

- En LAUDAAPI, configurar `LAUDA_BUSINESS_IDENTITY_ENABLED`, `LAUDA_BUSINESS_ISSUER`, `LAUDA_BUSINESS_SOCIAL_URL`, `LAUDA_BUSINESS_SOCIAL_SECRET` y los IDs de empresas autorizadas en `LAUDA_BUSINESS_SOCIAL_PILOT_COMPANIES`. En Social, configurar `LAUDA_BUSINESS_IDENTITY_ENABLED`, `LAUDA_BUSINESS_ISSUER` y `LAUDA_BUSINESS_SECRET` con la clave del par. La activación requiere las migraciones de Social, sus empresas y membresías de prueba y un derecho Social activo en LAUDAAPI.
- Para revisar la asociación de un borrador personal, usar `php artisan social:associate-draft POST_ID COMPANY_ID OWNER_ID` en Social. `--apply` copia el título y contenido a `social_company_drafts`. El original conserva su historial, archivos, cuentas y estados de publicación. Para suspender el piloto se puede retirar la empresa de la lista central, o apagar Business Identity en Social. Los datos se conservan y la siguiente petición gestionada comprueba la autorización vigente.
- El [verificador del piloto](../tests/Fixtures/BusinessIdentity/social_pilot.py) levanta ambas aplicaciones en HTTPS de loopback con datos descartables. Ejecutar `python3 tests/Fixtures/BusinessIdentity/social_pilot.py` con ambos repositorios juntos. `LAUDA_SOCIAL_PILOT_BROWSER=1` añade la compilación de Social y la comprobación en Chromium. `LAUDA_SOCIAL_PILOT_SCREENSHOTS` permite conservar las capturas en un directorio indicado.

**Estimación de backend de la fase 1: 7–12 jornadas.** La estimación aumenta al incluir el ámbito de empresa en Social y la revocación durante sesiones abiertas. La revisión de identidades en datos operativos y cualquier migración masiva se dimensionan con su propio inventario.

La evidencia de esta fase incluye el código de los cinco repositorios receptores y LAUDAAPI. Pasaron 39 pruebas de Business Identity, membresías, activación y catálogo, más 3 pruebas focalizadas de Social con el arranque aislado. Las pruebas de Social comprobaron la compatibilidad del comprobante del Hub con el verificador de Social, invocado en el mismo proceso de prueba. [Pruebas de identidad central](../tests/Unit/BusinessIdentity/CentralIdentityHttpTest.php) · [Prueba central del launcher de Social](../tests/Feature/AppHub/SocialEntitlementLaunchE2ETest.php) · [Verificador Social](../../sociallaudaapi/app/Services/Central/CentralLaunchTokenVerifier.php)

Las pruebas centrales de Social verifican el ítem pendiente, la apertura y la cancelación en LAUDAAPI. La activación en un ambiente operativo sigue pendiente.
