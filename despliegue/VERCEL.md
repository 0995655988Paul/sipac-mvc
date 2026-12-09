# Código preparado para Vercel

Estado: SIPAC está publicado en https://sipac-mvc.vercel.app/ con PostgreSQL en Neon. El análisis presupuestario histórico debe migrarse antes de publicar su código actualizado.

La preparación usa el [despliegue PHP con Docker documentado por Vercel](https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker), mediante `Dockerfile.vercel`, FrankenPHP y `Caddyfile`. El repositorio del antiguo adaptador comunitario está archivado; esta preparación utiliza el contenedor documentado por Vercel. Las condiciones y disponibilidad del plan deberán confirmarse con la cuenta al publicar.

## Qué cambia

- SQLite continúa siendo la base local. El `.env` local y `writable/sipac.db` se conservan.
- Una URL en `SIPAC_DATABASE_URL` selecciona PostgreSQL. Como alternativa se admiten `DATABASE_URL_UNPOOLED` y `DATABASE_URL`, en ese orden.
- En PostgreSQL las sesiones se guardan en `sipac_sesiones`, de modo que sobreviven al cambio de proceso o instancia. Debe utilizarse una conexión directa, sin pool de transacciones, porque el manejador usa bloqueos de sesión de PostgreSQL.
- En modo Vercel se exige una URL pública HTTPS y una base PostgreSQL. El programa no crea una base SQLite temporal como sustituto de una conexión ausente.
- Solo registros, caché y otros archivos temporales usan `/tmp/sipac`. El contenedor excluye las bases, sesiones, credenciales y dependencias locales.
- El registro público permanece cerrado en Vercel. La cuenta inicial requiere credenciales privadas y no se crea automáticamente en cada arranque.

## Variables de publicación

La plantilla `.env.vercel.example` enumera los valores. En Vercel se configuran como variables de entorno de Production; el archivo privado del Mac sirve para los comandos Docker. Las dos variables necesarias para iniciar el contenedor son `SIPAC_BASE_URL` y `SIPAC_DATABASE_URL`. La URL de conexión debe codificar los caracteres especiales de usuario y contraseña según el formato de URL. Las conexiones remotas requieren TLS.

Las migraciones y la carga inicial se ejecutarán una vez, con las mismas variables y antes de abrir el sitio. El contenedor admite comandos separados:

```bash
docker build -f Dockerfile.vercel -t sipac-vercel .
docker run --rm --env-file /ruta/privada/sipac-vercel.env sipac-vercel php spark migrate --all
docker run --rm --env-file /ruta/privada/sipac-vercel.env sipac-vercel php spark db:seed DatabaseSeeder
```

No apuntes estas operaciones a una base existente sin revisar su contenido. El paquete no migra automáticamente los movimientos, planes y usuarios de SQLite a PostgreSQL. La base local se mantiene intacta; una instalación nueva carga el catálogo de oficina y las ofertas de práctica.

## Verificación realizada

```bash
vendor/bin/phpunit
python3 tests/integration/recorrido_postgre.py --pg-bin /ruta/a/los/binarios/de/postgresql
```

La prueba de integración crea su propio PostgreSQL temporal, accesible solo mediante un socket local. Ejecuta migraciones y datos iniciales, revisa todas las pantallas, inicia sesión, cambia de servidor PHP y carpeta temporal sin perderla, registra consumo y verifica aprobación/rechazo de un plan con proveedor activo/inactivo. Detiene y elimina sus recursos al terminar.

La imagen inicial fue construida y utilizada para migrar y cargar Neon; el acceso publicado se verificó. Los cambios posteriores requieren reconstruirla.

## Actualizar departamentos y permisos en la aplicación existente

Desde la carpeta del proyecto, reconstruye la imagen con el código nuevo y añade las tablas a Neon antes de publicar:

```bash
docker build -f Dockerfile.vercel -t sipac-vercel .
docker run --rm --env-file /private/tmp/sipac-vercel.env sipac-vercel php spark migrate --all
```

La migración añade solicitudes y actividad sin borrar ni recrear los datos existentes. No vuelvas a ejecutar el seeder para esta actualización. El archivo privado con la conexión debe existir en tu Mac y conservar permisos 600.

Después sube los cambios de código a la rama `main` de GitHub. Vercel construirá el despliegue nuevo. Comprueba el inicio de sesión del administrador y **Usuarios → Crear cuenta**. Las cuentas existentes mantienen sus credenciales y su rol.

Pruebas del flujo nuevo, siempre con bases temporales:

```bash
python3 tests/integration/recorrido_departamentos.py
python3 tests/integration/recorrido_departamentos.py --pg-bin /ruta/a/los/binarios/de/postgresql
```

Comprueban creación y edición de cuentas, permisos GET/POST, aislamiento entre departamentos, aprobación y rechazo, actividad y revocación de sesiones. Verifican además que la base SQLite del propietario conserva su huella.

## Actualizar el análisis presupuestario histórico

Si el Mac tiene PHP con `pgsql`, se pueden aplicar las migraciones y cargar las referencias sin construir una imagen local:

```bash
php despliegue/actualizar-neon.php /ruta/privada/sipac-vercel.env
```

El archivo privado debe incluir `SIPAC_DATABASE_URL=postgresql://...` y `SIPAC_BASE_URL=https://sipac-mvc.vercel.app/`. El comando exige una URL PostgreSQL válida, ejecuta solamente migraciones y `HistorialPresupuestarioSeeder`, y se detiene si falla alguno. No ejecuta el seeder general, no publica código y no utiliza SQLite como alternativa ante una conexión ausente. El archivo no se evalúa como código de shell ni se imprime su conexión.

Reconstruye la imagen actualizada y aplica la migración antes de publicar el código. Usa un archivo privado vigente con la conexión de Neon; `/private/tmp/sipac-vercel.env` es un ejemplo de ubicación temporal y puede haber desaparecido tras reiniciar el Mac.

```bash
docker build -f Dockerfile.vercel -t sipac-vercel .
docker run --rm --env-file /ruta/privada/sipac-vercel.env sipac-vercel php spark migrate --all
docker run --rm --env-file /ruta/privada/sipac-vercel.env sipac-vercel php spark db:seed HistorialPresupuestarioSeeder
```

La migración añade referencias y evidencia del análisis. El seeder específico carga solamente los históricos simulados de los tres meses anteriores al mes actual; no cambia cuentas, inventario ni compras y puede repetirse sin duplicar sus referencias. No ejecutes el seeder general para esta actualización. Si se necesita otra fecha de referencia, añade `--env SIPAC_HISTORIAL_PERIODO=AAAA-MM` al comando Docker del seeder específico.

Después publica la versión nueva y entra como administrador en **Planificación → Abrir plan**. Un borrador muestra la proyección; una aprobación nueva conserva su análisis. Los planes aprobados anteriormente muestran el resumen actual identificado como tal. La alerta histórica no bloquea compras dentro del presupuesto; el exceso de presupuesto sí se rechaza en el servidor.

```bash
vendor/bin/phpunit
python3 tests/integration/recorrido_presupuesto.py --pg-bin /ruta/a/los/binarios/de/postgresql
```

## Integrar solicitudes con cotización y planificación

Antes de publicar esta ampliación, respalda Neon y ejecuta `php spark migrate --all` con su conexión privada. La migración `20261209000002_VincularSolicitudesConPlanes` crea únicamente `cotizaciones_solicitud`; conserva los datos y las decisiones anteriores. No requiere ejecutar ningún seeder. El ayudante `php despliegue/actualizar-neon.php /ruta/privada/sipac-vercel.env` también aplica esta migración; su carga de referencias históricas es idempotente.

Verifica **Solicitudes → Revisar → Cotizar y preparar plan**: compara ofertas, modifica demanda y presupuesto, guarda el borrador, revisa el impacto y aprueba o rechaza. El departamento consulta la cotización desde su propia solicitud. La aprobación emite las órdenes necesarias y conserva la evidencia; un fallo revierte toda la operación.
