# LAUDA 360 · Cierre técnico de Fase 1A en DEV

Ejecutar por SSH desde el proyecto con el PHP CLI del VPS, sus extensiones habituales y las dependencias de desarrollo existentes (los fakes de Laravel utilizan Mockery). Reservar una ventana sin escrituras de otros operadores en empresas, diagnósticos y documentos. Sus huellas se comparan antes y después. El usuario MySQL necesita visibilidad de las relaciones y triggers de las tablas afectadas. Un cambio concurrente de negocio invalida la comparación aunque sea legítimo.

## Secuencia

Ejecutar estos comandos en la misma shell Bash. Cada etapa debe terminar en PASS antes de continuar. El directorio es privado y está fuera de la raíz pública y del repositorio. El respaldo contiene información empresarial.

```bash
cd /home/laudaerp/laravel/laudaapi
umask 077
export QA_DIR="$(mktemp -d /var/tmp/QA_LAUDA360_F1_XXXXXXXX)"
printf 'Directorio de esta ejecución: %s\n' "$QA_DIR"
set -o pipefail
qa360() { php docs/qa/lauda360-f1a.php "$1" 2>&1 | tee -a "$QA_DIR/ejecucion.log"; }
qa360 pre && qa360 backup
```

Revisar el servidor y la lista de migraciones en el registro, los índices y FK en `inspection.json`, y la huella del respaldo en `before.json`. Conservar una copia protegida de `companies.sql` y `before.json` conforme al procedimiento local de respaldo. El SQL contiene el CREATE TABLE original y los INSERT explícitos de todas las filas de companies, obtenidas en una lectura consistente. Para recuperación se importa en una tabla ausente, en un entorno de recuperación con las tablas referenciadas disponibles. No ejecutar ese SQL sobre la tabla activa. El respaldo cubre la tabla afectada por el DDL. El historial del migrador se verifica por separado.

```bash
qa360 migrate && qa360 post && qa360 qa
```

El comando exacto para **aplicar exclusivamente la migración autorizada** es `qa360 migrate`. Después de verificar identidad, checksum y estado previo, ejecuta internamente el equivalente de:

```text
php artisan migrate --database=mysql --path=database/migrations/2026_11_29_230000_allow_multiple_companies_per_subscriber.php --force
```

No repetir el comando Artisan por separado. Si MySQL aplica el DDL y el migrador falla al registrar la migración, detener la ejecución y conservar la evidencia. Ningún modo invoca rollback de esquema.

## Evidencia

- **pre / backup**. Imprime APP_ENV, host, versión, UUID, motor e aislamiento. Exige el índice ordinario de subscriber_id y una sola restricción única de esa columna, comprueba la FK a subscribers.id y busca relaciones huérfanas. Una divergencia requiere revisión antes del DDL.
- **post**. Comprueba que el único índice retirado sea el previsto, que se conserven las FK y que coincidan los recuentos y SHA-256 de companies, evaluaciones y las tres tablas documentales.
- **qa**. Reutiliza las rutas, perfil, revisión optimista y respuestas del escenario Lauda360PhaseOneDevTest. Crea un suscriptor, un propietario verificado y dos empresas hermanas. Cada hijo arranca Laravel y envía una petición al kernel HTTP con sesión y CSRF. Dos procesos independientes preparan el mismo inicio o envío. El coordinador exige IDs MySQL distintos antes de liberar la barrera. No hay transacción global. Los archivos por petición conservan PID, conexión, estado HTTP y redirección. La escritura obsoleta debe dar 422 en expected_revision y el envío del ciclo de A desde B debe dar 403.
- **Resultado**. El escenario exige un solo ciclo y una solicitud, 100 puntos para las 51 respuestas máximas, una sola publicación, estado inalterado tras reenvío y cero documentos derivados. `scenario.json` recoge el resultado previo a limpieza. El PASS final exige además limpieza y comparación de datos posteriores.
- **IDs**. `ids.jsonl` registra IDs exactos en el momento de la inserción, incluso intentos que luego hayan revertido. `deleted.json` enumera los eliminados. Las eliminaciones se hacen por ID, con comprobación de titularidad y dependencias, dentro de una transacción de limpieza.
- **Efectos externos**. El ejecutor sustituye correo, notificaciones, bus y colas por fakes, bloquea peticiones Laravel HTTP salientes y usa sesión y caché en memoria. Los workers limitan las escrituras a las tablas del flujo y las actualizaciones a IDs del manifiesto.

## Fallo o interrupción

Ante FAIL, detener la secuencia. La etapa qa intenta limpiar también si falla una aserción. Si el proceso fue interrumpido, esperar a que hayan salido todos sus workers antes de recuperar, conservar el directorio y usar exclusivamente:

```bash
cd /home/laudaerp/laravel/laudaapi
# Restablecer QA_DIR al directorio exacto mostrado al inicio si se cambió de shell.
set -o pipefail
php docs/qa/lauda360-f1a.php cleanup 2>&1 | tee -a "$QA_DIR/ejecucion.log"
```

La limpieza se detiene si encuentra una referencia pendiente o titularidad inesperada. Conservar el manifiesto para revisión. Un PASS de cleanup acredita la limpieza, no sustituye un FAIL de concurrencia. Para evaluación final compartir el registro, inspection.json, before.json, after.json, los resultados de los workers, scenario.json, ids.jsonl y deleted.json. Conservar el archivo SQL privado en el VPS.
