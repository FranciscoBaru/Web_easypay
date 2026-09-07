# Arquitectura EasyPay

EasyPay es una aplicacion PHP procedural servida desde la raiz del proyecto. La reestructuracion conserva las URLs existentes para no romper accesos publicados, pero separa responsabilidades para que los proximos cambios puedan migrarse por capas.

## Carpetas

- `config.php`: wrapper publico. Todas las paginas existentes siguen cargando este archivo.
- `app/`: bootstrap interno y constantes de rutas. No debe servirse por HTTP.
- `includes/`: configuracion legacy, conexiones, autenticacion, seguridad, mailer y helpers de negocio.
- `partials/`: fragmentos de vista reutilizables incluidos por pantallas PHP.
- `css/` y `js/`: assets publicos.
- `vendor/`: dependencias vendorizadas actuales (PHPMailer).
- `docs/`: documentacion tecnica.
- `logs/`, `stats/` y credenciales locales: artefactos de entorno, no codigo fuente.

## Flujo De Carga

1. Pagina publica: `require_once 'config.php'`.
2. `config.php` define `EASYPAY_APP_ENTRY` y carga `app/bootstrap.php`.
3. `app/bootstrap.php` define rutas y carga `includes/config.php`.
4. `includes/config.php` carga credenciales, endurece sesion/headers y luego `security.php`, `db.php`, `auth.php`, `mailer.php`, `functions.php`.

## Capas De Datos

- `$conn` (CARTELES): carteles, sites locales, resets de estacion.
- `$conn_clientes` (CLIENTES): usuarios, roles, logs de cambios.
- `$conn_iot` (IOT): dispositivos, DataRep.
- `$conn_mp` (MercadoPago): sites/estaciones y password de acceso de estacion.

## Panel SOP

- `dashboard_sop.php`: dispositivos.
- `dashboard_user_sop.php`: estaciones (edicion de datos, blanqueo por email, asignacion de clave).

Helpers relacionados:

- `actualizarPasswordEstacion()`
- `enviarBlanqueoPasswordEstacion()`
- `sincronizarSiteConCarteles()`
- `enviarEmailRecuperacionEstacion()`
- `enviarEmailClaveAsignadaEstacion()`

## Reglas De Trabajo

1. Mantener las paginas publicas en raiz mientras existan enlaces externos.
2. Agregar logica compartida en `includes/functions.php` o en un servicio nuevo bajo `app/`, no dentro de la vista.
3. Extraer HTML repetido a `partials/`.
4. Extraer CSS y JS inline a `css/` y `js/` cuando se toque una pantalla.
5. No incluir credenciales ni reportes generados en el repositorio.
6. Al sincronizar a CARTELES.sites, preferir `UPDATE` por `site` y completar defaults (`MAC`, etc.) solo en INSERT inicial.

## Proximos Pasos Recomendados

- Migrar PHPMailer a Composer y reemplazar `vendor/` manual por `composer.json`.
- Separar consultas SQL grandes en servicios por dominio.
- Agregar un comando de validacion que ejecute `php -l` sobre los archivos de aplicacion.
- Reemplazar alteraciones automaticas de esquema por migraciones versionadas.
- Completar CRUD de usuarios en el modal del panel SOP.
