# SIPAC · Administración MVC

Administración web del core aprobado de **SIPAC: Sistema de planificación de compras y análisis de riesgos presupuestarios**, aplicado al abastecimiento de **recursos de oficina**. Está construido con PHP 8.2+, CodeIgniter 4 y SQLite, siguiendo MVC y separando controladores, modelos, servicios de dominio y vistas.

## Demostración de recursos de oficina

El catálogo incluye escritorios, papel bond A4, sillas de oficina, bolígrafos azules, carpetas archivadoras, grapadoras, cartuchos HP 667 negros y resaltadores. Los saldos iniciales son 15, 8, 12, 80, 25, 6, 4 y 18, respectivamente, en las unidades indicadas para cada producto. Si un producto ya tiene movimientos, el seeder conserva su saldo y su historial.

El directorio contiene tres proveedores reales de Ecuador: **DILIPA**, **SuperPaco (PA-CO Comercial e Industrial S.A.)** y **COMSUCRE**. Sus identidades y contactos públicos se revisaron el 25 de noviembre de 2026.

| Proveedor | RUC | Contacto público | Fuentes |
| --- | --- | --- | --- |
| Distribuidora de Libros y Papelería DILIPA Cía. Ltda. | 1790819515001 | online@dilipa.com.ec · 02 240 3946 | [Contacto](https://dilipa.com.ec/contactenos), [identificación del emisor en la BVG](https://bolsadevaloresguayaquil.com/emisores/info-emisor.asp?emicodi=E.Q2) |
| PA-CO Comercial e Industrial S.A. · SuperPaco | 1790040275001 | servicioalcliente@pa-co.com · 02 399 7500 | [Contacto](https://www.superpaco.com/contact-us), [identificación en política de privacidad](https://www.superpaco.com/politica-de-privacidad-de-datos-personales) |
| Comercial e Industrial Sucre S.A. COMSUCRE | 0991393757001 | info@comsucre.com · 04 370 4370 | [Contacto](https://comsucre.com.ec/preguntasfrecuentes/), [RUC en listado SENAE, página 19](https://www.aduana.gob.ec/archivos/Boletines/2015/LISTA%20DE%20OCE%20CALIFICADOS.pdf) |

Las **24 ofertas precargadas son ejemplos académicos**, identificados mediante `origen = EJEMPLO` y señalados en Cotizaciones, en el selector de ofertas y en el detalle del plan. Los precios, existencias, plazos y productos ofertados en esos ejemplos no se han confirmado con las empresas y no constituyen cotizaciones oficiales. Las cotizaciones que el usuario registra con el formulario tienen origen `MANUAL`.

Para adaptar una base existente, haz primero un respaldo, ejecuta `php spark migrate --all` y después `php spark db:seed DatabaseSeeder`. Los artículos y proveedores de la demo anterior se desactivan. El catálogo de productos muestra únicamente artículos activos; el directorio de proveedores permite consultar también los inactivos. Sus movimientos, planes aprobados, órdenes y presupuestos se conservan. El inventario y las cotizaciones muestran los recursos activos. Ejecutar nuevamente el seeder no duplica movimientos ni ofertas de ejemplo vigentes.

## Enlaces de entrega

- [Video explicativo de la administración MVC en YouTube](https://youtu.be/QndbRGHM18c).
- [Repositorio público del proyecto en GitHub](https://github.com/0995655988Paul/sipac-mvc).
- [Aplicación publicada en Vercel](https://sipac-mvc.vercel.app/). El análisis presupuestario histórico requiere aplicar su migración y publicar esta versión.

## Qué se puede demostrar

- Inicio de sesión con sesión regenerada, CSRF y contraseñas con `bcrypt`. Perfiles de administrador y departamento, con permisos comprobados en el servidor.
- CRUD de productos con código interno, unidad, stock de seguridad y prioridad.
- Tres proveedores reales ecuatorianos con datos públicos y RUC validado en **back-end** antes del `INSERT`; el RUC también tiene índice `UNIQUE` en la base. Las cotizaciones de práctica se identifican como ejemplos.
- Cotizaciones relacionadas con un proveedor y un producto por dropdowns.
- Inventario con entradas y consumos; el saldo se calcula como entradas menos consumos.
- Presupuestos mensuales y cálculo de monto disponible.
- Generación de un plan de 1 a 8 productos con suavización exponencial simple (`alpha = 0.3`).
- Dropdown dependiente: al elegir un producto, el dropdown de cotizaciones consulta únicamente ofertas vigentes para ese producto. El servidor vuelve a comprobar la relación `detalle_cotizacion_id → producto_id` y su vigencia; nunca se confía en el JavaScript.
- Revisión y aprobación transaccional: se revalidan presupuesto y cotizaciones, se agrupan órdenes por proveedor y se registra el escenario base aprobado.
- Informe del impacto presupuestario, comparación histórica y recomendación explicada antes de aprobar; evidencia conservada al aprobar el plan.

## Impacto presupuestario y comparación histórica

En **Planificación → Abrir plan**, el bloque **Impacto de la compra** muestra presupuesto autorizado, compromisos anteriores, importe del plan, acumulado, saldo y porcentaje utilizado. En un borrador se proyecta el resultado de aprobar. Al aprobar se guarda una copia con sus importes, referencias, umbrales, fecha y versión del método. Esa copia conserva la evidencia de la decisión aunque después se aprueben otras compras. Un plan aprobado antes de esta función muestra un resumen actual del periodo, identificado como tal, sin contar dos veces sus órdenes.

Se evalúa **presupuesto comprometido en órdenes**, no pagos realizados. Las órdenes canceladas no consumen saldo. En PostgreSQL la aprobación bloquea el plan y su presupuesto dentro de la transacción: aprobaciones simultáneas comparten el control del saldo y un mismo plan no genera órdenes duplicadas. Si falla el guardado del análisis, también se revierten las órdenes y el cambio de estado.

Las reglas predeterminadas son:

| Resultado | Criterio |
| --- | --- |
| Hay margen disponible | El acumulado cabe en el presupuesto y no alcanza los umbrales de revisión. |
| Revisar próximas compras | Se utiliza al menos el 80 % del presupuesto o el acumulado supera en más del 20 % el promedio comparable. La alerta no impide aprobar si hay saldo. |
| Presupuesto agotado | El acumulado utiliza exactamente todo el presupuesto. Este plan cabe, pero no queda margen para nuevas compras. |
| La compra supera el presupuesto | El acumulado excede el monto autorizado. El servidor rechaza la aprobación. |

Los umbrales y la cantidad de meses se configuran en `app/Config/AnalisisPresupuestario.php`. Son criterios de revisión explicables, no una valoración automática de la necesidad de cada material.

Se consultan los tres meses anteriores al periodo presupuestario. Para el mes en curso se compara hasta el mismo día de cada mes; el día se limita al último disponible en meses cortos. Para presupuestos de meses cerrados o futuros se comparan meses completos. Una orden anticipada se asigna al periodo de su presupuesto. Los meses sin presupuesto no se convierten en cero ni participan en el promedio; un presupuesto registrado sin órdenes tiene importe cero. Un promedio cero permite mostrar la diferencia en dólares, pero no un porcentaje de variación.

Si existen órdenes históricas no canceladas se utilizan exclusivamente los registros de SIPAC. Si no existen y hay referencias de ejemplo, se utiliza exclusivamente la serie simulada, claramente señalada. Los datos registrados y los simulados nunca se mezclan en un mismo promedio.

Para añadir la función a una base existente, respáldala y ejecuta:

```bash
php spark migrate --all
php spark db:seed HistorialPresupuestarioSeeder
```

El seeder específico añade 12 referencias simuladas: cuatro fechas por mes, durante los tres meses anteriores al mes actual, con totales mensuales de $900, $800 y $1.000. Es idempotente y no crea ni cambia órdenes, presupuestos, inventario o cuentas. El periodo de referencia puede indicarse mediante `SIPAC_HISTORIAL_PERIODO=AAAA-MM` antes de ejecutarlo. No hace falta repetir `DatabaseSeeder` para actualizar una instalación existente.

La migración `20261209000001_CrearAnalisisPresupuestarios` añade `referencias_presupuestarias` y `analisis_presupuestarios`. La lógica está en `app/Calculos/AnalisisPresupuestarioService.php` y `app/Calculos/InformePresupuestarioService.php`; la presentación está en `app/Pantallas/planificacion/analisis_presupuestario.php`.

## Administrador y departamentos

Cada cuenta con rol `USUARIO` representa un departamento de la institución; el campo `nombre` identifica, por ejemplo, a Secretaría o Sistemas. Las cuentas existentes con rol `ADMIN` se conservan.

| Función | Administrador | Departamento |
| --- | --- | --- |
| Consultar el catálogo de productos | Sí | Sí |
| Crear solicitudes de materiales | Sí | Sí |
| Consultar solicitudes | Todas | Solo las propias |
| Aprobar o rechazar solicitudes | Sí | No |
| Gestionar productos, inventario, proveedores y cotizaciones | Sí | No |
| Gestionar presupuestos y planes de compra | Sí | No |
| Crear, editar o desactivar cuentas y cambiar contraseñas | Sí | No |
| Consultar actividad de las cuentas | Sí | No |

Recorrido:

1. El administrador entra en **Usuarios → Crear cuenta**, indica el nombre del departamento, correo, perfil Departamento y una contraseña inicial de 12–72 caracteres con mayúscula, minúscula, número y símbolo.
2. El departamento inicia sesión y entra en **Solicitudes → Nueva solicitud**. Selecciona de 1 a 8 productos, cantidades y una justificación.
3. El administrador abre la solicitud y elige **Cotizar y preparar plan**. Compara proveedores, precios con adicionales, disponibilidad y plazos. Puede modificar la demanda y escoger el presupuesto; la solicitud original se conserva.
4. **Guardar y revisar plan** conserva una cotización y un plan **BORRADOR** vinculados. El mismo borrador se puede modificar sin crear planes duplicados. La compra se calcula como `max(0, demanda revisada + reserva de seguridad − existencias)`: reutiliza el cálculo de Planificación con demanda conocida, sin inventar un pronóstico. Los pendientes a tiempo conservan el valor cero del flujo actual.
5. En la revisión del plan aparecen la cotización y el informe **Impacto de la compra**. **Aprobar solicitud y emitir órdenes** revalida ofertas, disponibilidad, precios y presupuesto; aprueba la solicitud y el plan, agrupa órdenes por proveedor y conserva la cotización y el análisis en una sola transacción. Si cambió un precio, se exige modificar y revisar el borrador antes de aprobar. Si las existencias cubren toda la demanda, no se emiten órdenes.
6. El administrador también puede **Rechazar solicitud**, con un motivo de 10–1000 caracteres. El rechazo cierra el borrador vinculado sin comprometer presupuesto. Una solicitud resuelta y su cotización aprobada no se pueden modificar.
7. El departamento consulta el estado, la respuesta y la cotización de su propia solicitud. Los administradores encuentran estas propuestas también en **Cotizaciones → Cotizaciones de solicitudes**. Si falta una oferta vigente, pueden registrarla desde el comparador y volver a la solicitud.
8. El administrador puede revisar **Usuarios → Actividad**. Se registran accesos, consultas y operaciones realizadas desde la incorporación de esta función; no se registran contraseñas ni cuerpos de formularios.

La compra solicitada usa el mismo circuito de aprobación presupuestaria que los planes independientes. Preparar una cotización no emite órdenes. La aprobación compromete presupuesto pero no registra pagos ni aumenta o entrega existencias: esos movimientos se registran por separado. Las solicitudes resueltas antes de esta integración conservan su resolución anterior y no reciben órdenes retroactivas.

El filtro de acceso relee la cuenta en cada petición: un cambio de rol o desactivación afecta también a sesiones abiertas. Cambiar la contraseña invalida las sesiones con la contraseña anterior. El administrador no puede quitarse su propio rol ni desactivar su propia cuenta. Las cuentas se desactivan para preservar el historial.

Los archivos principales son `app/Acciones/Usuarios.php`, `app/Acciones/Solicitudes.php`, `app/Seguridad/AuthFilter.php`, `app/Seguridad/AdminFilter.php`, `app/Calculos/ActividadService.php` y las pantallas en `app/Pantallas/usuarios/`, `app/Pantallas/solicitudes/` y `app/Pantallas/departamento/`.

La migración `20261126000002_CrearSolicitudesYActividad` añade `solicitudes_materiales`, `detalles_solicitud` y `actividad_usuarios`; aprovecha el campo `usuarios.rol` existente. En una instalación existente ejecuta `php spark migrate --all` antes de usar esta versión. Conserva las cuentas, el inventario, los presupuestos y los planes existentes.

La migración `20261209000002_VincularSolicitudesConPlanes` añade `cotizaciones_solicitud`: vincula de forma única una solicitud con su plan y conserva la evidencia de la cotización al aprobar. No modifica las solicitudes ni los planes anteriores. El servicio `app/Calculos/CotizacionSolicitudService.php` prepara y consulta estas propuestas. Las pruebas HTTP de departamentos comprueban modificaciones, precios cambiados, ofertas ajenas o insuficientes, presupuesto, evidencia inmutable, rollback y aprobación frente a rechazo concurrentes en PostgreSQL.

## Instalación local

Requisitos: PHP 8.2+ con `intl`, `mbstring` y `sqlite3`, Composer y Git.

```bash
git clone https://github.com/0995655988Paul/sipac-mvc.git
cd sipac-mvc
composer install
cp .env.example .env
php spark migrate --all
php spark db:seed DatabaseSeeder
php spark db:seed HistorialPresupuestarioSeeder
php spark serve --host 127.0.0.1 --port 8080
```

Abre [http://127.0.0.1:8080](http://127.0.0.1:8080). También se admite [http://localhost:8080](http://localhost:8080): los formularios y enlaces conservan la dirección utilizada para que el acceso mantenga la misma sesión.

| Usuario | Valor |
| --- | --- |
| Correo | `admin@sipac.local` |
| Contraseña | `Admin123!` |

La base local se crea en `writable/sipac.db`. El archivo `.env`, la base y las sesiones están excluidos de Git.

## Recorrido para la demostración

1. Entrar al panel con la cuenta de demostración.
2. Abrir **Proveedores → Nuevo proveedor** y probar un RUC inválido. El formulario vuelve con error aunque se manipule o se elimine cualquier validación del navegador. Después guardar un RUC válido.
3. Revisar **Productos** e **Inventario**. Registrar una entrada o un consumo y comprobar que el saldo cambia.
4. En **Cotizaciones → Nueva cotización**, seleccionar proveedor y producto desde dropdowns y registrar una oferta vigente.
5. En **Planificación → Generar plan**, seleccionar presupuesto, producto y entre 3 y 6 consumos mensuales. Al cambiar el producto, observar que el dropdown de cotizaciones se carga de forma dependiente.
6. Generar el borrador. Explicar la fórmula visible: `N = max(0, consumo + stock de seguridad − stock disponible − pendientes a tiempo)`.
7. En el detalle, revisar la necesidad, cobertura, costo y motivo. Pulsar **Revalidar y aprobar**; el servidor crea órdenes por proveedor dentro de una transacción y cambia el estado a `APROBADO`.

## Organización MVC

| Capa | Archivos | Responsabilidad |
| --- | --- | --- |
| Rutas | `app/Config/Routes.php` | URLs, métodos HTTP, CSRF y sesión |
| Controladores | `app/Acciones/` | Recibir formularios, autorizar, validar referencias y coordinar |
| Modelos | `app/Datos/` | Persistencia y campos permitidos |
| Servicios | `app/Calculos/` | RUC, inventario, pronóstico, necesidad y costo |
| Vistas | `app/Pantallas/` | Panel, formularios, tablas y dropdown dependiente |
| Filtros | `app/Seguridad/` | Comprobar la sesión, validar formularios y evitar su caché |
| Migración | `app/Database/Migrations/20261105000001_CrearTablasSIPAC.php` | Tablas, índices y claves foráneas del core |
| Seeder | `app/Database/Seeds/CatalogoSeeder.php` | Datos ficticios reproducibles para la presentación |

El flujo de planificación está en `Planificacion::guardar`: recibe identificadores de los selects, consulta las entidades relacionadas, verifica que la cotización pertenezca al producto seleccionado, calcula el pronóstico y guarda el plan y sus detalles. `Planificacion::aprobar` vuelve a validar todo dentro de una transacción antes de emitir órdenes.

Las carpetas del código propio tienen nombres en español según su función. Por ejemplo, las pantallas de proveedores están en `app/Pantallas/proveedores/` y sus acciones en `app/Acciones/Proveedores.php`. `Config` y `Database` conservan las convenciones internas de CodeIgniter para configuración, migraciones y datos iniciales.

Los formularios usan tokens CSRF asociados a la sesión propia `sipac_session`. Si un formulario quedó antiguo o cambió la sesión, se rechaza su envío y se vuelve a cargar con un mensaje en español para reintentarlo. Los tokens siguen renovándose tras cada envío válido y las páginas de formularios se sirven con `Cache-Control: no-store`.

## Pruebas

```bash
composer test
python3 tests/integration/recorrido_presupuesto.py
python3 tests/integration/recorrido_presupuesto.py --pg-bin /ruta/a/los/binarios/de/postgresql
php -l app/Acciones/Planificacion.php
php -l app/Calculos/RucEcuador.php
```

Las pruebas cubren el algoritmo de RUC, la fórmula de necesidad/costo y la recuperación de formularios con tokens antiguos; comprueban también que se rechacen solicitudes AJAX sin token, que los tokens válidos se renueven y que el acceso conserve el dominio local sin aceptar otros dominios. Además, el recorrido manual anterior comprueba la relación dependiente y la revalidación de back-end.

El análisis añade pruebas de límites monetarios, umbrales, meses ausentes, promedio cero, meses cortos, cambio de año, separación de fuentes, planes antiguos y evidencia inmutable. El recorrido HTTP usa bases temporales: prueba las alertas, la aprobación, rechazo por saldo, cancelaciones y rollback ante un fallo al guardar la evidencia. Con PostgreSQL comprueba también dos aprobaciones simultáneas desde procesos y sesiones diferentes. La base local del propietario no se utiliza en esos recorridos.

## Git

El código y su historial están publicados en la rama `main` del [repositorio público de SIPAC](https://github.com/0995655988Paul/sipac-mvc). El README incluye los requisitos, la instalación, la organización MVC y el recorrido de demostración.

## Revisión de los requisitos de la tarea

| Requisito | Evidencia |
| --- | --- |
| Administración vinculada al core aprobado | Productos, inventario, proveedores, cotizaciones y presupuestos alimentan la generación del plan de compra. |
| Validación de un dato sensible en back-end | `Proveedores::persistir` llama a `RucEcuador::esValido` antes de guardar. También comprueba duplicados y la base de datos tiene un índice único para el RUC. |
| Referencias seleccionadas desde tablas relacionadas | Proveedores, productos y presupuestos se eligen con listas desplegables. En planificación, las cotizaciones se cargan según el producto y el servidor vuelve a validar la relación. |
| Código versionado y README | Repositorio público con historial Git, instrucciones y pruebas unitarias. |
| Video explicativo | Enlazado en la sección de entrega. |
| Sistema desplegado | [SIPAC en Vercel](https://sipac-mvc.vercel.app/), con PostgreSQL en Neon. Las nuevas funciones se publican después de aplicar su migración. |

## Despliegue

La aplicación está publicada en [Vercel](https://sipac-mvc.vercel.app/) con un contenedor PHP y PostgreSQL en Neon. El flujo de publicación y actualización está en [despliegue/VERCEL.md](despliegue/VERCEL.md). La versión local continúa usando SQLite.

Para incorporar departamentos en una base existente, primero construye la imagen actualizada y ejecuta únicamente las migraciones con la conexión de esa base; después publica el código. La carga inicial de datos no se repite para actualizar. El registro público permanece deshabilitado en Vercel; los administradores crean las cuentas de los departamentos desde Usuarios.

Las guías de [HelioHost](despliegue/LEEME.md) y [alwaysdata](despliegue/ALWAYSDATA.md), y el paquete `bash despliegue/preparar-paquete.sh`, se conservan como alternativas con SQLite.

## Reportes mensuales de inventario

En **Inventario → Reportes mensuales**, el administrador elige un mes. La pantalla básica muestra un selector de mes, un total de compras y una tabla de material, cantidad utilizada y unidad. Los importes se suman desde las cabeceras de órdenes no canceladas según `fecha_emision`; representan compromisos de compra, no pagos realizados. El consumo incluye solo movimientos de tipo `consumo` según su fecha, conserva productos inactivos y no suma unidades distintas entre sí. No utiliza referencias históricas simuladas.

La pantalla está separada de **Movimientos y existencias**. El cambio consulta tablas existentes y no necesita migraciones ni seeders. La lógica está en `app/Calculos/InformeMensualInventarioService.php`.
