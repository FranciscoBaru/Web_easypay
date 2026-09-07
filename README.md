# EasyPay

EasyPay es una aplicacion PHP para administrar estaciones, usuarios, dispositivos, carteles, reportes y paneles de soporte vinculados al ecosistema de vending/estaciones.

Este proyecto no usa framework PHP ni build frontend. Es una aplicacion PHP procedural servida por Apache, con paginas publicas en la raiz y una capa comun de configuracion, seguridad, autenticacion, base de datos y helpers.

## Estado Del Proyecto

- Stack principal: PHP 8+, Apache, MySQL/MariaDB y `mysqli`.
- Frontend: HTML/PHP, Bootstrap 5 por CDN, CSS propio y JavaScript liviano.
- Dependencias: PHPMailer vendorizado manualmente en `vendor/src`.
- Tooling actual: validacion manual con `php -l`.
- No hay `composer.json`, `package.json`, framework, migraciones ni suite de tests automatizada.

## Requisitos

- PHP 8 o superior.
- Apache con `.htaccess` habilitado.
- Modulos Apache recomendados: `mod_rewrite`, `mod_headers`, `mod_expires`.
- MySQL/MariaDB accesible desde el entorno local o servidor.
- Acceso a las bases configuradas en `credenciales.php`.
- SMTP configurado si se prueban flujos de email.

## Configuracion Local

1. Copiar `credenciales.example.php` como `credenciales.php`.
2. Completar las constantes de bases de datos y SMTP.
3. Verificar que `credenciales.php` no se suba al repositorio.
4. Configurar Apache para servir esta carpeta o crear un virtual host que apunte al proyecto.
5. Confirmar que `.htaccess` se aplique correctamente.
6. Abrir `index.php` o `login.php` desde el navegador.

`credenciales.php` es la fuente de configuracion activa para la aplicacion. Archivos `.env`, backups, logs y credenciales locales deben tratarse como secretos o artefactos de entorno y no deben versionarse.

## Entradas Principales

- `index.php`: entrada inicial; redirige segun sesion activa.
- `login.php`: inicio de sesion de usuarios y estaciones.
- `logout.php`: cierre de sesion.
- `dashboard_user.php`: panel general de usuario.
- `dashboard_site.php`: panel de estacion.
- `dashboard_sop.php`: panel de soporte — gestion de dispositivos.
- `dashboard_user_sop.php`: panel de soporte — gestion de estaciones y claves de acceso.
- `dashboard_user_tech.php`: panel tecnico.
- `service_ap_dashboard.php`: configuracion AP de servicio.
- `api_sop.php`: API JSON para operaciones del panel SOP.
- `api_ip_service.php`: API JSON para IP Service y DataRep.
- `forgot_password.php` / `reset_password.php`: recuperacion de clave de estacion.
- `forgot_password_user.php` / `reset_password_user.php`: recuperacion de clave de usuario.

## Estructura De Carpetas

- `config.php`: wrapper publico. Todas las paginas existentes cargan este archivo.
- `app/`: bootstrap interno y constantes de ruta. No debe servirse directamente por HTTP.
- `includes/`: configuracion central, seguridad, autenticacion, conexiones, mailer, layout y helpers de negocio.
- `partials/`: fragmentos HTML/PHP reutilizables por vistas.
- `css/`: estilos publicos.
- `js/`: JavaScript publico.
- `vendor/`: dependencias vendorizadas actuales.
- `docs/`: documentacion tecnica.
- `logs/`: logs locales, bloqueados por `.htaccess` y excluidos del repositorio.
- `stats/`: reportes generados por hosting/AWStats; no son codigo fuente.

La raiz conserva paginas publicas para no romper URLs existentes. La carga comun pasa por `config.php`, luego por `app/bootstrap.php` y finalmente por `includes/config.php`.

## Flujo De Bootstrap

1. Una pagina publica ejecuta `require_once 'config.php'`.
2. `config.php` define `EASYPAY_APP_ENTRY`.
3. `app/bootstrap.php` define rutas internas y normaliza cabeceras de proxy.
4. `includes/config.php` carga credenciales, configura errores, headers, sesion y capas comunes.
5. Se cargan `security.php`, `db.php`, `auth.php`, `mailer.php` y `functions.php`.

## Bases De Datos

La aplicacion usa varias conexiones globales:

- `$conn`: base principal de carteles.
- `$conn_clientes`: base de clientes/usuarios.
- `$conn_iot`: base de dispositivos IoT.
- `$conn_mp`: base MercadoPago/estaciones.

Las constantes de conexion se definen en `credenciales.php`. No hardcodear usuarios, passwords, hosts ni nombres de base en archivos publicos.

## Seguridad

- `credenciales.php` esta protegido por guardas PHP y `.htaccess`.
- `includes/`, `app/` y `logs/` deben permanecer bloqueados por `.htaccess`.
- La sesion usa flags de endurecimiento como `HttpOnly`, `SameSite` y modo estricto.
- Las operaciones sensibles deben validar CSRF con `verificarTokenCSRF()`.
- Las consultas nuevas deben usar prepared statements.
- No mostrar rutas internas, errores SQL ni secretos al usuario final.
- No versionar `.env`, `credenciales.php`, logs, dumps SQL ni reportes generados.

## Roles Y Acceso

Los roles principales se validan desde helpers de autenticacion y sesiones:

- Usuario comun: rol `1`.
- Petrolera: rol `4`.
- Tecnico: rol `5`.
- Soporte/administracion: rol `9`.
- Estacion: sesion basada en `site_id`.

Antes de crear una pantalla nueva, revisar `includes/auth.php` y reutilizar `esUsuario()`, `esEstacion()`, `estaLogueado()`, `redirigir()` y los helpers de permisos existentes.

## Panel SOP — Estaciones Y Claves

Roles `4`, `5` y `9` pueden acceder a `dashboard_user_sop.php` (enlace **Estaciones** en el menu y desde `dashboard_sop.php`).

Al seleccionar una estacion el panel permite:

1. **Editar datos**: nombre, casilla/email y telefono.
2. **Blanqueo por email**: envia enlace de recuperacion a la casilla registrada (`enviarBlanqueoPasswordEstacion` + `password_resets_sites`).
3. **Asignar clave como soporte**: define una clave temporal (min. 6 caracteres) y opcionalmente la notifica por mail (`enviarEmailClaveAsignadaEstacion`).

La clave se guarda en MercadoPago (`$conn_mp`) y se sincroniza a CARTELES con `sincronizarSiteConCarteles()` / `actualizarPasswordEstacion()`.

Notas importantes:

- Si la estacion no tiene email valido, blanqueo y notificacion quedan deshabilitados.
- La sync a CARTELES usa `UPDATE` por `site` y, solo si no existe la fila, un `INSERT` con defaults (`MAC`, etc.) para evitar errores por columnas `NOT NULL`.
- El login de estacion valida la clave principalmente contra MercadoPago.

## Convenciones De Desarrollo

- Mantener las URLs publicas existentes en raiz salvo que se planifique una migracion completa.
- Agregar logica compartida en `includes/functions.php` o en una capa nueva bajo `app/`.
- No duplicar helpers en paginas individuales.
- Extraer HTML repetido a `partials/`.
- Extraer CSS y JS inline a `css/` y `js/` cuando se toque una pantalla.
- Usar `htmlspecialchars()` al imprimir datos externos o de base de datos.
- Usar `password_hash()` y `password_verify()` para passwords.
- Usar `random_bytes()` para tokens.
- Evitar cambios de esquema automaticos dentro de requests web; preferir migraciones documentadas.

## Como Agregar Una Pagina

1. Crear el archivo PHP publico en raiz solo si debe tener URL directa.
2. Iniciar con `require_once 'config.php';`.
3. Validar sesion/rol antes de consultar datos.
4. Mantener consultas y transformaciones fuera del HTML tanto como sea posible.
5. Reutilizar `header.php`, `footer.php`, `partials/`, `css/` y `js/`.
6. Validar CSRF en formularios POST.
7. Ejecutar `php -l` sobre los archivos modificados.

## Como Agregar Un Endpoint JSON

1. Cargar `config.php`.
2. Desactivar salida de errores si el endpoint devuelve JSON.
3. Definir `Content-Type: application/json; charset=utf-8`.
4. Validar autenticacion, rol y metodo HTTP.
5. Validar CSRF en operaciones de escritura.
6. Responder siempre JSON consistente.
7. Registrar errores internos con `error_log()` sin exponer secretos.

## Validacion Basica

Ejecutar sintaxis PHP sobre los archivos modificados:

```bash
php -l config.php
php -l app/bootstrap.php
php -l includes/functions.php
php -l api_sop.php
php -l api_ip_service.php
```

En Windows/PowerShell, para validar varios archivos manualmente:

```powershell
Get-ChildItem -Recurse -Filter *.php |
  Where-Object { $_.FullName -notmatch '\\vendor\\|\\stats\\' } |
  ForEach-Object { php -l $_.FullName }
```

## Archivos Que No Deben Subirse

- `credenciales.php`
- `.env` y variantes
- logs (`logs/`, `*.log`)
- dumps SQL (`*.sql`)
- backups (`*.bak`, `*.tmp`)
- reportes generados (`stats/`)
- archivos de prueba como `test.php`, `debug.php`, `phpinfo.php`, `prueba.php`

## Documentacion Relacionada

- `docs/ARCHITECTURE.md`: reglas de organizacion y siguientes pasos tecnicos.
- `credenciales.example.php`: plantilla segura para crear credenciales locales.
- `.htaccess`: reglas de seguridad, bloqueo de directorios internos y cache de assets.

## Deuda Tecnica Conocida

- Migrar PHPMailer a Composer.
- Agregar `composer.json` y autoload formal.
- Separar consultas SQL grandes en servicios por dominio.
- Crear migraciones versionadas para cambios de base de datos.
- Agregar tests para helpers puros y endpoints criticos.
- Reducir CSS/JS inline en dashboards existentes.
- Revisar archivos legacy o de prueba que no correspondan a produccion.

## Checklist Para Colaboradores

Antes de abrir un cambio:

1. No incluir credenciales ni datos sensibles.
2. Mantener compatibilidad con URLs publicas existentes.
3. Validar permisos y CSRF en flujos sensibles.
4. Usar prepared statements para SQL nuevo.
5. Escapar salida HTML con `htmlspecialchars()`.
6. Ejecutar `php -l` en archivos modificados.
7. Documentar cualquier cambio de configuracion o base de datos.
