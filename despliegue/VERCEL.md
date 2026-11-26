# Código preparado para Vercel

Estado: correcciones de código comprobadas con PHP y PostgreSQL local. **No está publicado**, no se creó ninguna cuenta y no se configuró ninguna base externa.

La preparación usa el [despliegue PHP con Docker documentado por Vercel](https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker), mediante `Dockerfile.vercel`, FrankenPHP y `Caddyfile`. El repositorio del antiguo adaptador comunitario está archivado; esta preparación utiliza el contenedor documentado por Vercel. Las condiciones y disponibilidad del plan deberán confirmarse con la cuenta al publicar.

## Qué cambia

- SQLite continúa siendo la base local. El `.env` local y `writable/sipac.db` se conservan.
- Una URL en `SIPAC_DATABASE_URL` selecciona PostgreSQL. Como alternativa se admiten `DATABASE_URL_UNPOOLED` y `DATABASE_URL`, en ese orden.
- En PostgreSQL las sesiones se guardan en `sipac_sesiones`, de modo que sobreviven al cambio de proceso o instancia. Debe utilizarse una conexión directa, sin pool de transacciones, porque el manejador usa bloqueos de sesión de PostgreSQL.
- En modo Vercel se exige una URL pública HTTPS y una base PostgreSQL. El programa no crea una base SQLite temporal como sustituto de una conexión ausente.
- Solo registros, caché y otros archivos temporales usan `/tmp/sipac`. El contenedor excluye las bases, sesiones, credenciales y dependencias locales.
- El registro público permanece cerrado en Vercel. La cuenta inicial requiere credenciales privadas y no se crea automáticamente en cada arranque.

## Variables para la futura publicación

La plantilla `.env.vercel.example` enumera los valores; los secretos se configurarán en el servidor cuando se autorice la publicación. Las dos variables necesarias para iniciar el contenedor son `SIPAC_BASE_URL` y `SIPAC_DATABASE_URL`. La URL de conexión debe codificar los caracteres especiales de usuario y contraseña según el formato de URL. Las conexiones remotas requieren TLS.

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

La construcción y ejecución de la imagen Docker siguen pendientes de validación: este equipo no dispone de Docker. La prueba con la URL real también corresponde a la futura etapa de publicación.
