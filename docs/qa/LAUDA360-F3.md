# LAUDA 360 — Diagnóstico y Transformación Digital

## Dictamen

**GO técnico definitivo de LAUDA 360 en DEV.** Quedan cerradas las fases 1, 1A, 2, 2A, 3 y 3A. El administrador aprobó el cierre tras la ejecución manual de Fase 3A sobre MySQL DEV. Cualquier despliegue en producción o desarrollo posterior, incluido LAUDA BI, requiere autorización independiente.

## Solución entregada

El Welcome ofrece una solución de evaluación y orientación gratuita. Su entrada conserva la intención de iniciar o continuar después del login. La cuenta empresarial se puede crear en el recorrido público existente. Desde la misma portada se puede ir directamente a las soluciones. La planificación profesional y el acceso a BI tienen recorridos independientes.

| Momento | Qué ve y puede hacer la empresa |
|---|---|
| Sin evaluación | Seleccionar empresa e iniciar desde el portal. Una excepción administrativa muestra el bloqueo correspondiente |
| Diagnóstico en curso | Completar la caracterización y avanzar por los pasos, guardar y retomar. Las revisiones obsoletas se rechazan |
| Evaluación completada | Cálculo y publicación automáticos al cumplir las condiciones. Los ciclos históricos enviados conservan la vía de publicación y sus puntuaciones |
| Resultado publicado | Consultar resumen, índice, dimensiones, prioridades y PDF. Puede terminar aquí |
| Ruta opcional o en borrador | Iniciar o retomar desde el resultado. El formulario conserva sistemas, preferencias, necesidades y objetivos ordenados |
| Ruta completada | Consultar objetivos, sistemas y capacidades declarados, recomendaciones justificadas y opciones de descarga por versión |
| Sin coincidencias comerciales | Se explica que no hay soluciones disponibles que coincidan. Se conservan el diagnóstico y los documentos orientativos |
| Históricos y nueva evaluación | Se respetan las versiones, los vínculos autorizados y el control de nuevos ciclos. Un cambio de empresa cambia el ámbito de acceso |

Se reutilizan las rutas y páginas existentes, el motor determinístico de ocho dimensiones y 51 preguntas, los generadores locales y los modelos documentales. La única decisión de presentación comercial que afecta a la elegibilidad es comprobar que el canal Business esté habilitado, tal como exige el propio acceso al configurador. Los pilotos mantienen sus controles de acceso por empresa. Una capacidad cubierta se conserva salvo interés explícito en cambiarla.

Se mantuvieron las superficies claras, la tipografía y los botones del Welcome, el rojo para la acción principal, las tarjetas del portal y la disposición en una columna en móvil. Los indicadores de etapa distinguen inicio, borrador y finalización. Las acciones especializadas permanecen disponibles en su contexto autorizado. La descarga y la continuidad voluntaria aparecen junto al resultado del diagnóstico.

## Evidencia funcional

| Escenario | Evidencia y alcance |
|---|---|
| A · Solo diagnóstico | Registro HTTP, logout/login, verificación firmada con correo simulado, onboarding, guardado, revisión obsoleta, publicación automática y PDF disponible antes de finalizar la ruta. Se comprueba la ausencia inicial de los tres derivados |
| B · Recorrido completo | Borrador recuperado con dos objetivos ordenados, sistema y necesidad. La finalización repetida conserva una sola versión nueva del Informe Ampliado, Roadmap y Plan. Las cuatro descargas devuelven PDF |
| C · Sistema satisfactorio | Una segunda área declarada cubierta y con preferencia por conservar no genera recomendación de sustitución |
| D · Migración | Comercio electrónico con limitaciones, objetivo «Vender en línea» y preferencia por migrar. El catálogo sintético produce POS con e-commerce, prioridad «Prioritaria», la justificación declarada y el requisito de preservar datos. La recomendación figura en el Roadmap y guía los pasos del Plan |
| E · Sin ofertas | Fase 2A confirmó la ruta vacía en MySQL. Fase 3 verifica por separado la elegibilidad y la ruta positiva. La presencia de información comercial en el Welcome no habilita una oferta |
| F · Varias empresas | Cambio de empresa activa, 403 para lecturas, escrituras y las cuatro descargas del ciclo hermano. También se rechaza al usuario externo |
| G · Adopción directa | Catálogo público accesible antes del registro. Una empresa hermana sin evaluaciones accede al configurador si su canal está habilitado. El acceso no crea una evaluación. En el QA se ejercita la entrada, sin cursar pedidos ni cobros |
| H · Históricos | Tres documentos v2 siguen intactos tras crear v3 y reintentar. Puntuaciones oficiales y titularidad se mantienen |
| I · Regresión | Contratos de diagnóstico, transformación, entregables, identidad, Branding, BI y frontend. El escenario comprueba que la evaluación no creó facturas, pagos ni suscripciones |

### QA acumulado por fase

- Fase 1 y 1A. Línea base comunicada de 210 pruebas PHP y 28 frontend. Cierre MySQL comunicado con PASS en inspección, respaldo, migración, post y QA. La concurrencia de 1A correspondió al inicio y publicación del diagnóstico.
- Fase 2. 213 pruebas PHP, 1.980 aserciones, 120 pruebas frontend y TypeScript/Vue aprobados. En Fase 2A el administrador comunicó PASS f2-pre, PASS f2-migrate, PASS f2-post, PHPUnit OK (1 prueba y 1.030 aserciones) y PASS f2-post tras el rollback. Evidencia en `/var/tmp/QA_LAUDA360_F2_wNEquEgn`.
- Fase 3 local. 210 regresiones PHP (1.761 aserciones), 22 pruebas de identidad, PDF y contratos de experiencia (104 aserciones) y el escenario HTTP integral (1 prueba con 231 aserciones en el recorrido visual). 177 pruebas frontend. Compilación Vite con assets aislados y tipos Vue/TypeScript de las superficies afectadas. No se publicaron esos assets. La idempotencia documental se ejercitó mediante reenvío secuencial.

La ejecución final de Fase 3A se registra en el acta MySQL de este informe. Los grupos de regresión y el recorrido HTTP se solapan entre fases, por lo que las cifras se presentan por ejecución.

### Pantallas y documentos

Playwright abrió las páginas Vue compiladas, alimentadas con respuestas Inertia del escenario sintético. Se comprobó ancho del documento, errores de ejecución y alta de objetivo mediante teclado. Las operaciones HTTP se verificaron separadamente con el kernel de Laravel. Las capturas documentan tres tamaños de viewport, sin afirmar una auditoría WCAG exhaustiva.

| Pantalla | Escritorio 1365 × 900 | Tablet 768 × 1024 | Móvil 390 × 844 |
|---|---|---|---|
| Welcome | [Ver](lauda360-f3/welcome-desktop.png) | [Ver](lauda360-f3/welcome-tablet.png) | [Ver](lauda360-f3/welcome-movil.png) |
| Portal empresarial | [Ver](lauda360-f3/portal-desktop.png) | [Ver](lauda360-f3/portal-tablet.png) | [Ver](lauda360-f3/portal-movil.png) |
| Diagnóstico en curso | [Ver](lauda360-f3/wizard-desktop.png) | [Ver](lauda360-f3/wizard-tablet.png) | [Ver](lauda360-f3/wizard-movil.png) |
| Resultado publicado | [Ver](lauda360-f3/result-desktop.png) | [Ver](lauda360-f3/result-tablet.png) | [Ver](lauda360-f3/result-movil.png) |
| Ruta en borrador | [Ver](lauda360-f3/draft-desktop.png) | [Ver](lauda360-f3/draft-tablet.png) | [Ver](lauda360-f3/draft-movil.png) |
| Ruta completada | [Ver](lauda360-f3/route-desktop.png) | [Ver](lauda360-f3/route-tablet.png) | [Ver](lauda360-f3/route-movil.png) |

| PDF obtenido por HTTP | Revisión de páginas |
|---|---|
| [Informe de Diagnóstico](lauda360-f3/f2-diagnostico.pdf) | [6 páginas](lauda360-f3/pdf-diagnostico.png) |
| [Informe Ampliado](lauda360-f3/f2-ampliado.pdf) | [2 páginas](lauda360-f3/pdf-ampliado.png) |
| [Roadmap Detallado](lauda360-f3/f2-roadmap.pdf) | [1 página](lauda360-f3/pdf-roadmap.png) |
| [Plan de Implementación](lauda360-f3/f2-plan.pdf) | [1 página](lauda360-f3/pdf-plan.png) |

Se revisaron encabezado, identificación, fecha, metodología, acentos, posición de líneas largas, puntuación, justificación, requisito previo y pie numerado. Las imágenes se obtuvieron interpretando las operaciones de texto de los PDF descargados y dibujándolas en Chromium. El visor PDF nativo de Chrome no pudo arrancar en el sandbox. El generador presenta listas y secciones de texto en A4 con fuente estándar y WinAnsi. No incluye tablas gráficas, etiquetado PDF/UA ni fuentes Unicode embebidas. Nombres fuera del alfabeto soportado pueden transliterarse. Las mejoras de esta fase eliminan códigos de clasificación redundantes, agrupan pregunta y puntuación y distribuyen las últimas líneas para evitar una página final casi vacía.

## Acta de cierre de Fase 3A en MySQL DEV

El administrador comunicó los siguientes resultados de la ejecución manual y la ubicación de las evidencias: `/var/tmp/QA_LAUDA360_F3_y9XxDejk`. Entorno: `APP_ENV=local`, base `laudaapi_dev`, MySQL 8.0.46, InnoDB, aislamiento `REPEATABLE-READ`, PHP 8.4.28 y UUID `59fbd6ae-a5d5-11ee-9572-227890cb77b1`.

| Orden | Resultado registrado |
|---|---|
| 1 | `PASS f3-pre` |
| 2 | `CATALOGO_OBSERVADO` con los valores indicados abajo |
| 3 | `CATALOGO_SINTETICO: POS elegible mediante SELECT locales.` |
| 4 | `Solución elegible verificada: pos` |
| 5 | **PHPUnit OK** · 1 prueba, 1.060 aserciones · 4.113 segundos · 54.50 MB |
| 6 | `PASS f3-post` · integridad confirmada tras el rollback |

**Disponibilidad comercial observada.** En DEV, `business_enabled=false`, `pilots_enabled=false`, `tables_present=false` y `business_catalog_present=false`. Tanto `versions_by_status` como `eligible_keys` estaban vacíos y `effective_published_version=null`. La oferta POS sintética acreditó que el motor selecciona una solución elegible y la incorpora al recorrido documental. La disponibilidad efectiva de ofertas en producción queda como validación previa al despliegue.

**Corrección del SQL 1054.** El scope de QA del modelo `Service` sustituía también la fuente del menú del suscriptor por un SELECT con alias `services` que solo proyectaba `id`, `service_key`, `active` y `billable`. Al resolver las propiedades compartidas de Inertia, MySQL rechazaba el filtro del menú sobre `parent_id`. El SQLite de QA admitía el identificador ausente entre comillas dobles como texto y devolvía un menú vacío.

La corrección se limitó a `tests/Feature/Diagnosis/PhaseThreeCatalog.php`. El fixture asigna el identificador reservado `-1` al POS y aplica la sustitución de servicios únicamente a la consulta por lista de identificadores que incluye ese valor. El menú vuelve a consultar la tabla física con sus filtros de jerarquía, actividad y rol. Siguen vigentes la autorización por empresa y las comprobaciones comerciales de publicación, actividad y facturabilidad. El escenario restaura su configuración temporal y revierte sus escrituras. La ejecución final validó la corrección en MySQL DEV.

## Contexto para LAUDA BI

| Información | Fuente reutilizable |
|---|---|
| Empresa y expediente | Company.id, DiagnosisAssessment.organization_id, scope forCompany, CompanyContextResolver y DiagnosisAssessmentPolicy. Resolver la empresa activa y autorizar cada consulta |
| Actividad, sector, mercado, canales, estructura disponible | Perfil central Company y CentralCompanyProfileService; campos históricos business_activity_type, business_sector, customer_market, sales_channels, logistics_operation_types y business_activity_description de la evaluación |
| Madurez, capacidad y urgencia | methodology_version, dimension_scores, maturity_score, maturity_level, capacity_score, urgency_score, urgency_level, published_at; answers y notes proporcionan la evidencia declarada |
| Sistemas, necesidades, objetivos y preferencias | adoption_context.input.systems y goals en su orden declarado. information e indicators contienen necesidades de información e indicadores de interés opcionales |
| Contexto de adopción | adoption_context.completed_at y recommendations con solución, necesidad, objetivo, razón, prioridad, disponibilidad y prerrequisito. DiagnosisAdoption y los snapshots versionados del Informe Ampliado, Roadmap y Plan explican el origen |

La ausencia de evaluación o de adoption_context es válida. LAUDA BI podrá utilizar ese contexto como complemento; sus métricas operativas procederán principalmente de los datos de las soluciones adoptadas. El alcance entregado no añade APIs ni procesos de BI.

## Preparación para despliegue posterior

El [inventario consolidado de archivos](LAUDA360-inventario-cierre.txt) agrupa fuentes, migraciones, pruebas, documentación y muestras por fase. La entrada de `PhaseThreeCatalog.php` en Fase 3 incluye la corrección final de 3A. Revisar por archivo los cambios locales ajenos y promover solo la revisión autorizada. Se requieren las dependencias ya declaradas de Laravel, Inertia, Vue, Vite y PHP con iconv. Verificar que las rutas generadas y los assets correspondan a la misma revisión. Antes de desplegar, comprobar en el destino el canal Business o los pilotos autorizados para la empresa, la disponibilidad efectiva de las ofertas y, para Business, su versión publicada vigente y su vínculo con servicios activos y facturables. La evaluación gratuita puede funcionar con una ruta sin ofertas.

Las dos migraciones de LAUDA 360 quedaron aplicadas en DEV: la de Fase 1 permite varias empresas por suscriptor y la de Fase 2 incorpora `diagnosis_assessments.adoption_context` como JSON nullable. **Fase 3, incluido el cierre 3A, no requiere migraciones.**

1. Verificar versión, identidad del destino, permisos, respaldo recuperable de companies y diagnosis_assessments, y estado de ambas migraciones. Examinar índices, FK, filas y el registro de migraciones; fijar una ventana para DDL. Se necesitan las tablas de diagnóstico y documentos del desarrollo de base. No ejecutar la lista completa de migraciones pendientes.
2. En una entrega autorizada aplicar **solo las pendientes** por ruta y en orden, con el mecanismo del destino. Los dos archivos son database/migrations/2026_11_29_230000_allow_multiple_companies_per_subscriber.php y database/migrations/2026_11_30_000001_add_adoption_context_to_diagnosis_assessments.php. La sintaxis Laravel es `php artisan migrate --path=database/migrations/ARCHIVO.php`. Los ejecutores de QA están fijados al UUID DEV.
3. Para un release autorizado compilar con `npm run build` en el entorno de construcción del proyecto; distribuir código y assets versionados con su manifest. En la comprobación local se utilizaron las rutas generadas existentes y un directorio de salida temporal. Verificar las rutas públicas y autenticadas en el nuevo release.
4. Tras desplegar, verificar Welcome, entrada al portal, catálogo directo, lectura histórica, versión del asset, autenticación y autorización de las cuatro descargas. Contrastar huellas y el estado de las migraciones. Reservar las escrituras sintéticas de este ejecutor para DEV.
5. Si hay regresión, detener la promoción y volver a una revisión compatible con identidad multiempresa y el esquema instalado. Conservar la columna nullable, las versiones y los datos escritos. La unicidad de suscriptor requiere comprobar las empresas existentes antes de considerar restablecerla. Retirar la columna perdería borradores y rutas. La restauración de un respaldo requiere autorización y conciliación de cambios posteriores.

Riesgos restantes: disponibilidad variable por catálogo y piloto, posibles bloqueos de metadatos al aplicar DDL en otro entorno, transliteración en PDF y diferencias entre visores. Como evoluciones posteriores quedan los PDF accesibles y multialfabeto y las pruebas con usuarios. El siguiente proyecto estratégico es LAUDA BI y requiere su propia aprobación.

## Confirmación de capacidades especializadas para el cierre 3A

**Branding e Identidad Digital.** La entrada `GET /app/branding-identidad` mantiene el controlador AppHubBrandingController. Comprueba usuario suscriptor, acceso administrativo al tenant, empresa resuelta y activación de branding_identity correspondiente a esa empresa. Las rutas de activación, inicio y decisión «ahora no» siguen en routes/web.php. BrandingIdentityWorkspaceService lee la versión y el snapshot de la activación y proyecta el resultado revisado. Los contratos BrandingIdentityDualPathActivationContractTest y BrandingIdentityEvaluationLifecycleContractTest cubren las vías de activación y el ciclo de revisión y validación. La evaluación general y el configurador directo funcionaron en el escenario aprobado sin completar Branding. El inventario de Fase 3 conserva los modelos y servicios especializados; sus cambios de presentación no reescriben resultados de Branding. La comprobación de históricos de documentos de 2A no fue un cotejo fila por fila de las evaluaciones de Branding.

**Transformación de Datos para BI.** Se conservan el acceso por `/app/transformacion-360/datos-bi`, los recorridos de fuentes, requerimientos y declaraciones, y las protecciones de acceso y publicación. DataTransformationBiTenantSourceWorkspaceGate, DataBiInformationTenantAccessPolicyTest y DataBiInformationPublicationGateTest son referencias para esos límites. Ni el diagnóstico general ni la adopción directa requieren completar esta evaluación. El inventario de Fase 3 no incluye migraciones ni cambios de las tablas especializadas.

| Capacidad candidata para una revisión futura en LAUDA BI | Referencia existente y alcance |
|---|---|
| Recepción de fuentes externas e históricas | DataTransformationBiSourceSubmissionService, DataTransformationBiSourceAssetDataUploadService y DataTransformationBiSourceFileReader. DataTransformationBiSourceAsset identifica el activo recibido. Examinar titularidad, procedencia y vigencia antes de reutilizar un archivo |
| Perfilado | DataTransformationBiSourceAssetProfilingService, DataTransformationBiStagingProfilingService y DataTransformationBiFieldProfile |
| Mapeo y homologación | DataTransformationBiSourceAssetMappingService y DataTransformationBiMappingProjector representan correspondencias. Las reglas de equivalencia de DataTransformationBiCanonicalNormalizer son una base parcial para evaluar homologación; no acreditan una homologación universal entre fuentes |
| Normalización y registro canónico | DataTransformationBiStagingNormalizationService, DataTransformationBiNormalizedRow, DataTransformationBiCanonicalRegistry y DataTransformationBiCanonicalRegistryVersion |
| Evaluaciones y declaraciones empresariales | DataTransformationBiEvaluationService, DataTransformationBiEvaluationFindingService, DataBiTenantDeclarationService y DataBiTenantDeclaration. Distinguir información declarada de datos operativos medidos |
| Materialización y preparación | DataTransformationBiIntakeV2StagingMaterializationService, DataTransformationBiImplementationDatasetMaterializer, DataTransformationBiImplementationMaterializationRun y DataTransformationBiSourceReadinessService |

Estas referencias identifican componentes para evaluación posterior. La reutilización futura queda sujeta a la autorización de LAUDA BI y a los controles de titularidad, empresa y publicación de cada componente.
