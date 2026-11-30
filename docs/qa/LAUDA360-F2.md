# LAUDA 360 · Fase 2

## Estado y procedencia de la evidencia

Fase 1A cerrada por aprobación del administrador del VPS. Reportó PASS en pre, backup, migrate, post y qa, con Laravel local, MySQL 8.0.46, laudaapi_dev, InnoDB, REPEATABLE-READ y UUID 59fbd6ae-a5d5-11ee-9572-227890cb77b1. Confirmó la aplicación de 2026_11_29_230000_allow_multiple_companies_per_subscriber. El directorio /var/tmp/QA_LAUDA360_F1_jhdB9m9q no está montado en esta sesión. Esta constancia se basa en la ejecución comunicada por el administrador. El respaldo SQL permanece en el VPS.

Fase 2 implementada y verificada con datos sintéticos en la base SQLite de QA ya existente. La aplicación de la columna y la comprobación HTTP sobre el MySQL DEV compartido quedan pendientes de la ejecución SSH indicada abajo. Dictamen para iniciar Fase 3: **NO-GO hasta obtener estas evidencias y la aprobación expresa**.

## Recorrido y decisiones

1. Una empresa puede terminar el diagnóstico, consultar su resultado y descargarlo. Se conservan los identificadores de las 40 preguntas de madurez, seis de capacidad y cinco de urgencia, las ocho dimensiones, los pesos y la puntuación publicada.
2. Desde el resultado o el portal de Transformación, el titular puede abrir la ruta. Se reutilizan empresa activa, titularidad del ciclo, caracterización, actividad declarada y resultados oficiales. El cuestionario ya recoge capacidad, urgencia y escala de madurez por área. Esas escalas no determinan el nombre de una herramienta, el deseo de sustituirla ni el orden de los objetivos.
3. El titular selecciona las áreas relevantes. Por área declara situación y preferencia, y opcionalmente nombre, limitación y objetivo relacionado. Puede ordenar objetivos sugeridos o propios. Si omite el vínculo individual se utiliza el primer objetivo, como indica el formulario. Puede declarar la información e indicadores que le interesan.
4. El guardado explícito conserva el borrador. Al finalizar se valida el contenido en el servidor y se adquiere el bloqueo del ciclo. Los tres documentos, las recomendaciones y el estado final se guardan en una transacción. Una versión obsoleta da error y una repetición idéntica de la finalización devuelve la ruta ya publicada.
5. El Informe Ampliado conserva el contexto y las necesidades. El Roadmap agrupa por solución respetando el orden de objetivos. El Plan convierte esa secuencia en preparación, configuración, orientación al equipo y resultados esperados. Cada publicación utiliza la siguiente versión de las tablas existentes, incluso cuando ya existen versiones históricas.
6. Las cuatro descargas requieren autorización sobre la evaluación y una versión visible. Una versión futura o en borrador no está disponible. El PDF se genera en memoria con texto paginado, fecha, empresa, metodología y aclaración sobre la autodeclaración. La impresión desde el navegador existente en otros módulos no proporcionaba una descarga de archivo desde el servidor. El generador usa las fuentes estándar de PDF y la codificación occidental para español. Nombres en otros alfabetos pueden sufrir transliteración.
7. La disponibilidad de Branding, procesos y BI sigue las reglas especializadas del Roadmap existente. El plan orientativo utiliza la vista previa del generador y conserva solo los pasos de incorporación. El contexto para una futura consulta desde BI queda asociado a la evaluación y su empresa.

## Reglas y ejemplo

El catálogo Business publicado se consulta a través de BusinessCatalogService y BusinessPackagePricing, que comprueban ofertas vigentes, nivel habilitado y servicio activo y facturable. Se conservan el nombre publicado y su versión. Fácil ECF es una inclusión de e-CF y comercio electrónico estándar una inclusión de POS. En el Roadmap se indica la inclusión aplicable. Los pilotos de Tesorería, RRHH, CRM, Asistente y Social requieren habilitación para la empresa, servicio activo y acceso del usuario. Se identifican como pilotos. Finanzas y BI conservan sus necesidades declaradas sin oferta automática cuando no existe una oferta habilitada en estas fuentes.

| Condición | Resultado |
|---|---|
| Área no aplicable, solución no disponible o preferencia por conservar | Se excluye de la recomendación comercial |
| Capacidad satisfactoria | El informe indica «No necesaria actualmente». Una solicitud explícita de sustitución permite evaluar la migración |
| Existe correspondencia área–solución y objetivo declarado | Se explica la situación, la preferencia, la disponibilidad y el objetivo atendido |
| Capacidad inferior a 40 | Futura |
| Capacidad de al menos 40, urgencia alta/crítica (50 o más) y primer objetivo | Prioritaria |
| Demás coincidencias aplicables | Recomendada |
| Integración o migración solicitada | Se indica el requisito de comprobar compatibilidad o preservar los datos |

Ejemplo sintético probado: una empresa recibe pedidos por teléfono, prioriza «Vender en línea» y declara gestión manual en comercio electrónico. Con capacidad y urgencia de 100 y un catálogo sintético publicado con POS y comercio electrónico estándar, el Roadmap recomienda POS con e-commerce como prioridad. Un sistema satisfactorio que la empresa desea conservar queda fuera de las recomendaciones. La disponibilidad comercial propia del VPS determinará sus resultados.

## Evidencias

| Prueba | Resultado local |
|---|---|
| Contratos y regresiones PHP de diagnóstico, entregables, capacidades especializadas, Branding y BI | 210 aprobadas, 1.761 aserciones |
| Reglas de adopción y estructura multipágina del PDF | 2 aprobadas, 25 aserciones |
| Escenario HTTP desde la incorporación hasta la descarga, con rollback | 1 aprobado, 194 aserciones con exportación de muestras |
| Frontend de diagnóstico y BI | 120 aprobadas |
| Comprobación TypeScript/Vue de las pantallas afectadas y sus dependencias | Aprobada |

Las muestras proceden de las respuestas de descarga del escenario HTTP. Antes de finalizar, el ciclo sintético ya tenía documentos históricos v2. La ruta publicada produjo v3, el segundo envío conservó v3 y los atributos de los tres históricos permanecieron idénticos. La empresa hermana y el usuario externo recibieron 403. El escenario verificó también el resultado oficial de 100, la revisión obsoleta, el contexto recuperado, la ausencia de facturas/suscripciones y las vistas de consulta de los tres documentos. La evidencia local demuestra reenvío secuencial y guardado transaccional. La carrera entre procesos de Fase 1A correspondía al diagnóstico.

- [Diagnóstico empresarial · v1](lauda360-f2-muestras/f2-diagnostico.pdf)
- [Informe Ampliado · v3](lauda360-f2-muestras/f2-ampliado.pdf)
- [Roadmap Detallado · v3](lauda360-f2-muestras/f2-roadmap.pdf)
- [Plan de Implementación · v3](lauda360-f2-muestras/f2-plan.pdf)

## Validación pendiente en el VPS DEV

La única migración incorpora diagnosis_assessments.adoption_context, JSON nullable. Guarda sistemas, objetivos, revisión de borrador y recomendaciones del ciclo. Los ciclos previos conservan NULL. No requiere relleno de datos ni tablas nuevas. La reversión rechaza eliminar la columna si hay rutas guardadas. Ejecutar en período de baja actividad por el posible bloqueo de metadatos de ALTER TABLE.

El modo f2-migrate del ejecutor existente verifica entorno, driver, base, UUID, aislamiento, motores, migración de Fase 1A y consistencia entre la columna y el registro de migración. Aplica exclusivamente el archivo de Fase 2 y comprueba el tipo JSON y su nulabilidad. La prueba posterior requiere una sola conexión, bloquea escrituras fuera de la transacción y revierte las empresas sintéticas al terminar. Lee el catálogo vigente del VPS. Las tablas de catálogo de la prueba SQLite se preparan únicamente en el modo aislado SQLite.

```bash
cd /home/laudaerp/laravel/laudaapi
set -euo pipefail
umask 077
export QA_DIR="$(mktemp -d /var/tmp/QA_LAUDA360_F2_XXXXXXXX)"
php docs/qa/lauda360-f1a.php f2-migrate | tee "$QA_DIR/migration.log"
LAUDA360_F1_P3_QA=rollback-only LAUDA360_F2_QA=1 \
  php vendor/bin/phpunit --no-configuration --do-not-cache-result \
  --bootstrap vendor/autoload.php tests/Feature/Diagnosis/Lauda360PhaseOneDevTest.php \
  2>&1 | tee "$QA_DIR/http.log"
```

Para el cierre, registrar el PASS f2-migrate y la línea final de PHPUnit. El número de aserciones de MySQL puede variar por las comprobaciones adicionales de identidad, motor y rollback. Si alguna falla, conservar ambos logs para revisar el punto exacto. El resultado local tampoco sustituye una revisión visual del formulario en un navegador del VPS.

## Archivos de la adecuación

| Área | Archivos |
|---|---|
| Persistencia y acceso | database/migrations/2026_11_30_000001_add_adoption_context_to_diagnosis_assessments.php, app/Models/DiagnosisAssessment.php, app/Policies/DiagnosisAssessmentPolicy.php, routes/web.php |
| Adopción y documentos | app/Services/Diagnosis/DiagnosisAdoption.php, DiagnosisDocument.php, DiagnosisPdf.php, DiagnosisDetailedRoadmapGenerator.php y DiagnosisFreeDeliverablesOrchestrator.php en ese directorio |
| Entradas al portal | app/Services/Ecosystem/SubscriberTransformation360DashboardService.php y app/Http/Controllers/Diagnosis/{AdoptionController,DigitalDiagnosisController,DiagnosisExpandedReportController,DiagnosisDetailedRoadmapController,TransformationImplementationPlanController}.php |
| Pantallas | resources/js/pages/Diagnosis/{Adoption,AdoptionDocument,Show,ExpandedReport,DetailedRoadmap,ImplementationPlan}.vue |
| Pruebas y procedimiento | tests/Unit/Diagnosis/DiagnosisAdoptionTest.php, tests/Feature/Diagnosis/Lauda360PhaseOneDevTest.php, docs/qa/lauda360-f1a.php, este informe y las cuatro muestras |

La unificación visual general y el Welcome corresponden a Fase 3. Una evolución futura puede incorporar fuentes comerciales adicionales cuando exista un estado de disponibilidad verificable para cada solución.
