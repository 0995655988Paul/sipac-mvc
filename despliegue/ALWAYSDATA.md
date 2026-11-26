# Publicar SIPAC en alwaysdata Free

Alternativa documentada, no elegida: el propietario prefiere HelioHost sin tarjeta. Al comprobar el registro de alwaysdata, el formulario exigió validar una tarjeta a pesar de anunciar un plan Free. No se creó ninguna cuenta ni se introdujo información de pago.

Estado: preparado y probado localmente; todavía no está publicado. El despliegue necesita una cuenta de hosting del propietario.

alwaysdata ofrece un plan Free para uso personal, PHP y una dirección `CUENTA.alwaysdata.net`. Consulta las condiciones y límites vigentes en [su web](https://www.alwaysdata.com/en/) y [su documentación](https://help.alwaysdata.com/en/docs/admin-billing/billing/public-cloud-prices/). El código propio, las dependencias y SQLite ocupan menos de 30 MB en la preparación actual.

## 1. Preparar el archivo en tu computadora

Desde la carpeta del proyecto:

```bash
bash despliegue/preparar-paquete.sh
```

Genera `build/sipac-produccion.zip` con las dependencias necesarias. No contiene el `.env` local, la base local, sesiones, registros ni herramientas de pruebas. La instalación nueva cargará el catálogo de oficina y las cotizaciones de ejemplo; los movimientos y planes que registraste localmente no se copian en este paquete.

## 2. Crear la cuenta y subir el archivo

Crea personalmente una cuenta en el plan **Free**, elige su nombre y completa la verificación. No contrates el plan Plus de prueba. Configura PHP **8.4** en **Environment → PHP**. Composer ya viene instalado en alwaysdata.

Estos comandos se ejecutan desde tu computadora. Sustituye `CUENTA` por el nombre de tu cuenta y escribe la contraseña directamente cuando la solicite la conexión:

```bash
scp build/sipac-produccion.zip CUENTA@ssh-CUENTA.alwaysdata.net:
ssh CUENTA@ssh-CUENTA.alwaysdata.net
```

Dentro del servidor:

```bash
unzip -q sipac-produccion.zip
cd sipac-mvc
php -r 'foreach (["intl", "mbstring", "sqlite3"] as $e) { echo $e . ": " . (extension_loaded($e) ? "OK" : "FALTA") . PHP_EOL; }'
cp .env.production.example .env
chmod 600 .env
nano .env
```

Completa `app.baseURL` con `https://CUENTA.alwaysdata.net/`. Elige tu correo de administrador y una contraseña privada de **12 a 72 caracteres** para `SIPAC_ADMIN_CORREO` y `SIPAC_ADMIN_CLAVE`; no uses los datos públicos de la demo. Si faltan extensiones, actívalas en la configuración de PHP del hosting antes de continuar.

```bash
php spark migrate --all
php spark db:seed DatabaseSeeder
chmod 600 writable/sipac.db
```

Después de crear la cuenta, vacía `SIPAC_ADMIN_CLAVE` en `.env`; el hash ya quedó guardado en la base. No vuelvas a copiar la plantilla sobre un `.env` configurado al actualizar. No reemplaces ni elimines `writable/sipac.db`: contiene los datos que se vayan registrando en línea.

## 3. Configurar el sitio

En **Web → Sites**, edita el sitio de la cuenta:

- Dirección: `CUENTA.alwaysdata.net`.
- Tipo: **PHP**, versión **8.4**.
- Carpeta raíz: `/home/CUENTA/sipac-mvc/public`.
- Activa la redirección de HTTP a HTTPS.

La carpeta raíz debe terminar en **public** para mantener privados la base y el `.env`. Las carpetas `writable` y sus subcarpetas deben permitir escritura al usuario del hosting; no necesitan permisos 777.

## 4. Comprobar el resultado antes de entregarlo

Abre `https://CUENTA.alwaysdata.net/`, inicia sesión con tu nueva cuenta y comprueba Productos, Inventario, Cotizaciones y Planificación. El enlace de registro debe desaparecer y tanto `GET /registro` como `POST /registro` deben devolver 404. Verifica también que `/.env` y `/writable/sipac.db` no entreguen archivos. Comprueba que un movimiento registrado continúe guardado al cerrar y volver a entrar.

Solo cuando estas comprobaciones pasen, añade el enlace real al README y marca el requisito de despliegue como completado.
