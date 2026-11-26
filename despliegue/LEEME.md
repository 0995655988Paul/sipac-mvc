# Publicación gratuita de SIPAC

**Estado: preparado y probado localmente; pendiente de crear la cuenta y verificar el sitio público.**

El propietario eligió **HelioHost, servidor Johnny**, para publicar sin tarjeta. Al comprobar el registro el 26 de noviembre de 2026, el cupo del día estaba lleno. La [documentación de Johnny](https://wiki.helionet.org/Johnny) indica aperturas al mediodía y a medianoche UTC: **07:00 y 19:00 en Ecuador continental**. La disponibilidad no está garantizada y los cupos pueden agotarse rápidamente.

## 1. Crear la cuenta del hosting

Entra a [HelioHost → Signup](https://heliohost.org/signup/) al abrir los cupos y elige **Johnny / Free**. El propietario debe completar personalmente su correo, contraseña, verificación y aceptación de condiciones. No necesita compartir su contraseña en el chat. Tommy, Morty y VPS requieren pagos y no corresponden a la opción elegida.

HelioHost ofrece [PHP](https://wiki.helionet.org/PHP), [SQLite](https://wiki.helionet.org/SQLite) y carga de archivos mediante Plesk. Para conservar activa la cuenta, su documentación pide iniciar sesión en el panel al menos una vez al mes.

## 2. Paquete preparado

Desde la carpeta del proyecto:

```bash
bash despliegue/preparar-paquete.sh
```

El archivo `build/sipac-produccion.zip` contiene el código y las dependencias necesarias. Excluye `.env`, la base local, sesiones, registros, herramientas de pruebas y Git. La plantilla `.env.production.example` usa producción, HTTPS, cookies seguras y el registro público deshabilitado.

La instalación nueva carga el catálogo de oficina y las cotizaciones de ejemplo. El paquete no copia automáticamente movimientos, planes ni usuarios locales.

## 3. Preparar la base para un hosting sin terminal

Una vez asignada la dirección pública, se puede inicializar una base nueva en una copia aislada dentro de `build` y luego subirla mediante el panel de archivos del hosting. Desde la raíz del proyecto:

```bash
mkdir -p build/servidor
unzip -q build/sipac-produccion.zip -d build/servidor
cd build/servidor/sipac-mvc
cp .env.production.example .env
chmod 600 .env
nano .env
```

Completa `app.baseURL` con la dirección HTTPS real asignada por HelioHost, conservando la barra final. Completa `SIPAC_ADMIN_CORREO` y `SIPAC_ADMIN_CLAVE` con tu cuenta privada; la clave debe tener de 12 a 72 caracteres. Esta copia tiene su propia carpeta `writable` y no modifica la base local del proyecto.

```bash
php spark migrate --all
php spark db:seed DatabaseSeeder
chmod 600 writable/sipac.db
```

Comprueba que ambos comandos finalicen sin errores y que se haya creado la cuenta. Después vacía `SIPAC_ADMIN_CLAVE` en esta copia de `.env`: el hash ya está en la base. No copies de nuevo la plantilla sobre un `.env` configurado al actualizar y no reemplaces una base que ya tenga datos registrados en internet.

## 4. Publicar y comprobar con la cuenta disponible

En Plesk, el sitio debe ejecutar PHP **8.2 o posterior**, con las extensiones `intl`, `mbstring` y `sqlite3`. Sube el código, la base inicializada y su `.env` privado. La carpeta pública del sitio debe corresponder a **public/**; `app`, `vendor`, `.env` y `writable/sipac.db` deben quedar fuera de la raíz pública. Confirmaremos las rutas y opciones exactas al disponer del panel de la cuenta. No se debe publicar el proyecto completo dentro de una carpeta que permita descargar `.env` o SQLite.

Antes de entregar el enlace:

- Comprobar el inicio de sesión con la nueva cuenta y que la contraseña pública de demo no funcione.
- Revisar Productos, Inventario, Cotizaciones y Planificación.
- Comprobar que `GET /registro` y `POST /registro` devuelvan 404.
- Comprobar que `/.env` y `/writable/sipac.db` no entreguen archivos.
- Comprobar que un movimiento registrado permanezca guardado al cerrar y volver a entrar.

Solo después de verificar el sitio se añadirá su URL al README y se marcará el despliegue como completado. La [guía alternativa de alwaysdata](ALWAYSDATA.md) queda como referencia, pero no es la opción elegida.
