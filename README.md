# GymControl — Gimnasio Fénix

Sistema de gestión de socios y control de acceso con Laravel 12, Livewire 3, PHP, MySQL/MariaDB, Tailwind CSS y Vite. Laravel Reverb, Echo y colas actualizan los paneles autenticados en tiempo real.

## Módulos y reglas

El menú contiene exactamente ocho módulos, visibles según los permisos del operador:

1. Panel Administrativo: Dashboard, indicadores, estadísticas, accesos rápidos y Solicitudes como sección adicional.
2. Socios: registro manual, ficha e inscripciones en varias disciplinas compatibles.
3. Membresías: disciplinas, precios, grupos y horarios.
4. Aptos Físicos: gestión médica exclusiva de la dueña.
5. Pagos: cobros y coberturas independientes por inscripción.
6. Control de Acceso: ingresos, salidas e Historial de asistencias.
7. Operadores: administración por la dueña.
8. Auditoría: trazabilidad y revisión de operaciones.

Recepción no administra operadores ni resuelve solicitudes o decisiones médicas. La terminal pública está en `/terminal`; el acceso mediante QR requiere confirmaciones explícitas.

| Disciplina | Cuota mensual inicial |
|---|---:|
| Krav Maga Kids | $30.000 |
| Kapap Krav Maga | $35.000 |
| Kickboxing Muay Thai | $35.000 |
| Funcional | $35.000 |

Los grupos admiten hasta 15 inscripciones confirmadas y horarios configurables de lunes a viernes, dentro de los turnos 08:00–12:00 y 15:00–20:00. Un socio puede tener varias inscripciones sin superposición. Cada una conserva su importe, cobertura y vencimiento. Una cobertura futura o el pago de otra disciplina no habilitan el acceso. No se registran cobros sin confirmación del dinero recibido.

La dueña decide individualmente si el certificado médico es requerido y, cuando corresponde, debe aprobarlo. Cuando se cumplen los requisitos, pulsa **Emitir credenciales** en la ficha. El PIN de seis dígitos y el QR se conservan al vencer o renovar la cuota. **Imprimir Tarjeta** abre el PDF con el QR activo.

Cada grupo admite el ingreso físico desde cinco minutos antes del inicio hasta treinta minutos después, inclusive, con la hora de fin de la clase como límite excluyente. El margen de anticipación está en `ControlAccesoService::ANTICIPACION_INGRESO_MINUTOS`. Al confirmar un ingreso autorizado por QR o PIN, la entrada y la asistencia a la clase confirmada se guardan en una misma transacción: no hace falta una segunda marca de Recepción. Abrir el QR solo consulta. El cupo limita nuevas inscripciones, no la asistencia de quien ya está inscripto; quien está solo en lista de espera no genera asistencia. La salida cierra la permanencia sin sumar otra asistencia, y un cierre automático conserva la asistencia. La marca se clasifica como puntual hasta el inicio o dentro de la tolerancia guardada en `configuraciones_gimnasio`; sin tolerancia guardada, queda pendiente de determinar.

En **Asistencias**, Administración filtra por día, mes o rango, disciplina, grupo, día y horario de clase (por ejemplo, «martes 08:00–09:00») y socio, con totales diarios y mensuales, socios distintos y desglose por disciplina, grupo y horario. **Exportar PDF** usa los mismos filtros y exporta todas las filas. **Corregir** abre el registro elegido; Recepción solicita la corrección.

A las 00:00 de Formosa, el programador cierra las permanencias abiertas de días anteriores y recupera las pendientes si estuvo detenido. El historial muestra el momento del cierre y el motivo «Cierre automático · salida no registrada». Las salidas reales registradas conservan su duración. La duración queda desconocida para los cierres automáticos.

Recepción puede cobrar por transferencia acreditada, débito y crédito aprobados por el POS. Las operaciones electrónicas requieren su referencia. Si el socio paga en efectivo, Recepción consulta el importe y deriva el cobro a la administradora. Hasta que se registre el cobro, la cuota sigue pendiente. En **Pagos → Pagos y Coberturas** se pueden consultar el socio, la inscripción, el importe, la fecha, el medio, la referencia y el operador.

## Requisitos en Windows

- Git, Visual Studio Code y XAMPP con MariaDB/MySQL para la instalación habitual.
- PHP 8.2 o superior compatible con `composer.lock`; Composer 2.
- Extensiones PHP: bcmath, ctype, curl, dom, fileinfo, gd, mbstring, openssl, pdo_mysql, tokenizer, xml y zip. Habilitar pdo_sqlite y sqlite3 para las pruebas aisladas.
- Node.js 22.12 o superior con npm para Vite 7.

Verificar en PowerShell que PHP corresponde a XAMPP. Si es necesario, agregar `C:\xampp\php` al PATH y abrir una terminal nueva:

```powershell
Get-Command php
php --version
php --ini
composer --version
node --version
npm.cmd --version
```

No hace falta iniciar Apache si se utiliza `php artisan serve`.

## Clonar y configurar una instalación nueva

La rama del equipo es `develop`. Antes de su integración definitiva, usar la rama candidata indicada por el equipo en lugar de `develop`; eso no implica que el código ya esté publicado en `develop`.

```powershell
git clone --branch develop --single-branch https://github.com/adri-heretichi/gymcontrol.git gymcontrol-fenix
Set-Location gymcontrol-fenix
code .
Copy-Item .env.example .env
```

No copiar `.env`, vendor, node_modules ni bases de otra instalación. Configurar la conexión aislada ANTES de ejecutar comandos de base de datos.

### MariaDB/MySQL con XAMPP

Iniciar MySQL desde XAMPP. En phpMyAdmin o en el cliente MySQL autenticado, crear una base NUEVA:

```sql
CREATE DATABASE gymcontrol_fenix_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Si el nombre ya existe, elegir otro; no sobrescribirlo. Configurar `.env` con el nombre nuevo y las credenciales de tu servidor:

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gymcontrol_fenix_local
DB_USERNAME=root
DB_PASSWORD=
SESSION_DRIVER=cookie
CACHE_STORE=array
TERMINAL_SOLO_RED_LOCAL=true
```

Nunca usar `gymcontrol` si contiene los datos históricos de otra instalación. No publicar contraseñas.

#### Caché de los controles de seguridad

`CACHE_STORE=array` está bien para la caché general, pero no sirve para recordar datos entre una petición y otra. Por eso tres controles de seguridad usan su propia caché, configurada en `config/gymcontrol.php` como `cache_store` (variable `GYM_CACHE_STORE`, por defecto `file`):

- la última interacción real del operador, con la que el servidor cierra la sesión por inactividad aunque el navegador no corra el temporizador;
- el candado que evita registrar dos cobros simultáneos con el mismo número de operación;
- el agrupado de los accesos prohibidos (403) auditados.

Con `file` los datos quedan en `storage/framework/cache/data`, que tiene que existir y tener permiso de escritura (su contenido está excluido de git). Sirve mientras la aplicación corre en un solo servidor, como en XAMPP.

**Si en el futuro se publica en un hosting con más de un servidor**, cambiar `GYM_CACHE_STORE` a `database` (requiere la tabla `cache`, que ya crea la migración base) o `redis`, para que todos los servidores compartan esos datos. Nunca usar `array`: el cierre por inactividad en el servidor dejaría de funcionar.

### Alternativa SQLite aislada

Para probar sin MySQL, crear un archivo nuevo en esta copia:

```powershell
New-Item -ItemType File -Path database/instalacion-local.sqlite
```

Configurar `.env` con la ruta absoluta real y barras `/`:

```dotenv
DB_CONNECTION=sqlite
DB_DATABASE=C:/ruta/gymcontrol-fenix/database/instalacion-local.sqlite
```

No definir `DB_URL`. Habilitar pdo_sqlite y sqlite3 en el PHP utilizado por la terminal.

### Dependencias, clave y migraciones

Desde la carpeta nueva, con la conexión aislada ya configurada:

```powershell
composer install
composer check-platform-reqs
npm.cmd ci
php artisan key:generate
php artisan config:clear
php artisan migrate:status
php artisan migrate
```

En una base nueva, `migrate:status` puede indicar que aún falta la tabla de migraciones; `migrate` crea el esquema. La clave generada corresponde exclusivamente a esta instalación; nunca copiar ni reemplazar APP_KEY de una instalación existente.

## Operadores originales y seeders

`UserSeeder` reproduce los dos operadores del proyecto original, sin variables de aprovisionamiento adicionales:

| Nombre | Correo | Rol |
|---|---|---|
| Administrador General | admin@gymcontrol.com | admin |
| Recepcionista de Turno | recep@gymcontrol.com | recepcionista |

La contraseña inicial original de ambos operadores es `password`, almacenada mediante `Hash::make()`. Esta contraseña predeterminada es exclusiva del entorno académico/local y no debe utilizarse en producción. No hay un seeder independiente de roles.

Verificar nuevamente la carpeta y base nuevas y ejecutar la **carga inicial**:

```powershell
php artisan db:seed
```

`DatabaseSeeder` crea las cuentas de Administración y Recepción solo si no existe ninguna cuenta, carga las cuatro disciplinas con sus precios y el catálogo vigente de grupos y horarios (`CatalogoSeeder`): ocho grupos de mañana `DEMO FENIX - Grupo A/B` (08:00 y 09:00, un día por disciplina) y cinco grupos `Ensayo Fénix` de 15:00 a 20:00, de lunes a viernes, todos con cupo 15. **No crea socios.** Repetirla no duplica ni modifica disciplinas, grupos, horarios, cupos ni precios existentes. UserSeeder usa `updateOrCreate`: ejecutalo por separado únicamente en una instalación nueva sin cuentas.

### Carga explícita del grupo de ensayo

La segunda carga es explícita y prepara el único grupo de ensayo: **Kapap Krav Maga · DEMO FENIX - Grupo A, martes de 08:00 a 09:00**, lleno en 15/15 y con 0 en espera. Los quince socios ficticios se llaman `<Nombre> Grupo Lleno` (por ejemplo, Sofía Grupo Lleno) y son los únicos socios precargados. Un socio nuevo anotado en ese grupo queda primero en la lista de espera y el cupo sigue en 15/15.

El historial se registra el día anterior a la defensa (`GYMCONTROL_DEMO_FECHA_DEFENSA`, por defecto `2026-12-09`, es decir, el martes 08/12) con los servicios reales y un reloj de prueba:

- Los 15 socios ingresan por PIN o QR entre las 07:55 y las 08:00; cada ingreso registra su asistencia a la clase.
- Doce marcan la salida después de clase, entre ellos Benjamín a las 09:12 (permanencia 1 h 14 min).
- Sofía, Mateo y Valentina no marcan salida. El cierre de las 00:00 los cierra con «Cierre automático · salida no registrada»; siguen presentes en la clase, con salida real y duración desconocidas y un evento del sistema por socio en Auditoría.

Si la base tiene la carga anterior con cuatro presentes, la misma orden agrega solo los once que faltan.

En la base local `gymcontrol` (APP_ENV=local), después de respaldarla:

```powershell
php artisan demo:cargar-local --confirmar-base=gymcontrol
```

En una base aislada `gymcontrol_demo` o `gymcontrol_qa…`, con `GYMCONTROL_DEMO_DATABASE` igual al nombre real de la base:

```powershell
php artisan db:seed --class=GrupoLlenoEnsayoSeeder
```

Ambas confirman el nombre de la base con `SELECT DATABASE()`, exigen una base sin socios, no migran ni reinician tablas y trabajan en una transacción. La carga registra una marca al terminar: repetirla no duplica datos ni revierte avances.

`php artisan demo:inicializar` (rol `demo-init` de Docker) espera la conexión, confirma la base aislada, aplica las migraciones y ejecuta las dos cargas en ese orden. En una base sin cuentas exige `GYMCONTROL_DEMO_ADMIN_PASSWORD` y `GYMCONTROL_DEMO_RECEPTION_PASSWORD`, distintas y de al menos 12 caracteres.

### Demostración completa con Docker Compose

Prepará un archivo privado `.env.demo-compose` con estos nombres de variables y valores propios. Conservá el mismo `APP_KEY` para volver a leer las credenciales cifradas y el mismo `DB_PASSWORD` mientras reutilices el volumen de MariaDB.

```dotenv
APP_KEY=
DB_PASSWORD=
REVERB_APP_SECRET=
GYMCONTROL_DEMO_ADMIN_PASSWORD=
GYMCONTROL_DEMO_RECEPTION_PASSWORD=
```

Para generar una clave de Laravel podés usar `php artisan key:generate --show`. Ejecutá desde el repositorio:

```sh
docker compose --env-file .env.demo-compose up --build -d
docker compose --env-file .env.demo-compose logs init
```

La aplicación escucha en `http://127.0.0.1:8000`. Compose espera a MariaDB y ejecuta `demo:inicializar` en el servicio único `init`. Solo arranca los servicios de aplicación cuando `init` termina con código cero. Si falla una migración o la carga, el log de `init` muestra el error. La cola espera que Reverb acepte conexiones. MariaDB y los archivos privados se guardan en volúmenes con nombre. Para comprobar otra inicialización con los mismos datos, ejecutá `docker compose --env-file .env.demo-compose down` y luego el mismo comando `up`. Conservá los volúmenes.

### Imagen Docker y futuro hosting

Construí la imagen con `docker build -t gymcontrol-fenix .`. Si la URL pública de Reverb difiere de los valores por defecto, configurá los argumentos públicos `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT` y `VITE_REVERB_SCHEME` en el build. Inyectá los secretos y la conexión de la base solamente en tiempo de ejecución.

Con MariaDB, configurá la conexión del proveedor mediante `DB_CONNECTION=mariadb`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`. Ejecutá una sola tarea de despliegue con `SERVICE_ROLE=demo-init` y esperá que termine correctamente antes de iniciar los servicios. El rol ejecuta la misma secuencia que Compose y XAMPP. Para una instalación sin datos de demostración se mantiene disponible `SERVICE_ROLE=migrate`.

En el entorno de la base de demostración, configurá `GYMCONTROL_DEMO_DATABASE` con su nombre exacto. Ejecutá desde la consola del servicio:

```sh
php artisan demo:inicializar
```

La demostración se carga por comando explícito. Usá la misma imagen para los roles `web`, `reverb`, `queue` y `schedule`. El worker escucha `realtime,default` por defecto y el rol `schedule` ejecuta `schedule:work` para el cierre automático. Ejecutá una sola instancia del programador por instalación.


## Iniciar Laravel, Vite, Reverb y el worker

Configurar la comunicación únicamente local en `.env`:

```dotenv
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database
REVERB_APP_ID=local-gymcontrol
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=localhost,127.0.0.1
```

Generar valores propios para REVERB_APP_KEY y REVERB_APP_SECRET, sin cambiar contraseñas de operadores. Ejecutar dos veces el comando siguiente y guardar cada resultado en su campo de `.env`:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Conservar las referencias VITE_REVERB_* de `.env.example`. La clave pública, host, puerto y esquema del cliente deben coincidir con el servidor. Nunca exponer REVERB_APP_SECRET ni APP_KEY mediante VITE_*. Si cambia la configuración, reiniciar los procesos afectados y recompilar los recursos.

Abrir cinco terminales PowerShell ubicadas en esta instalación:

```powershell
# Terminal 1: aplicación
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
# Terminal 2: recursos de desarrollo
npm.cmd run dev -- --host=127.0.0.1
```

```powershell
# Terminal 3: WebSocket local
php artisan reverb:start --host=127.0.0.1 --port=8080
```

```powershell
# Terminal 4: cola de notificaciones
php artisan queue:work database --queue=realtime,default --tries=3
```

```powershell
# Terminal 5: programador de cierres automáticos
php artisan schedule:work
```

Si un puerto está ocupado, elegir uno libre y ajustar las variables correspondientes. No cerrar procesos de otras instalaciones. Para probar recursos compilados, detener el servidor de Vite y ejecutar `npm.cmd run build`.

Abrir **http://127.0.0.1:8000/login** e ingresar con uno de los operadores originales. Sus contraseñas son distintas del PIN y QR de los socios. Los documentos médicos permanecen en almacenamiento privado: no es necesario publicar esa carpeta ni ejecutar normalizadores de credenciales para instalar el sistema.

## Primer uso

1. Ingresar como dueña y comprobar los ocho módulos, Dashboard y Solicitudes integrado.
2. En Membresías, verificar las disciplinas y crear grupos con horarios autorizados y cupo máximo 15.
3. Registrar manualmente un socio desde Socios; seleccionar una o varias disciplinas y sus grupos sin superposición.
4. Confirmar cada cobro real por separado. Si falta un pago, conservar el registro preliminar sin habilitar esa inscripción.
5. Resolver como dueña el requisito médico y aprobar el certificado si corresponde. Recepción puede solicitar revisión, sin aprobar documentación médica.
6. Emitir credenciales únicamente cuando se cumplen los requisitos; comprobar ingreso dentro del horario de la inscripción pagada y registrar la salida.
7. Consultar Historial y Auditoría. Tramitar correcciones históricas con evidencia, sin cerrar como actual una permanencia antigua.

Consultar también [el checklist de pruebas](CHECKLIST_PRUEBAS_GYMCONTROL_FENIX.md). No utilizar registros históricos como datos de prueba.

## Pruebas automatizadas aisladas

Desde esta copia, en una terminal PowerShell separada:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:APP_CONFIG_CACHE=Join-Path (Get-Location) 'bootstrap/cache/pruebas-config-inexistente.php'
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml
```

Las migraciones y datos ficticios de los tests se ejecutan solo en SQLite en memoria. Cerrar esa terminal al terminar para no reutilizar sus variables en los servidores locales. Para compilar:

```powershell
npm.cmd run build
```

## Verificar notificaciones

Una conexión TCP o un handshake WebSocket solo confirman conectividad. Los tests con eventos simulados comprueban permisos y enrutamiento, pero no prueban la entrega real entre navegadores.

Para comprobar el recorrido completo, abrir dos sesiones separadas (dueña y recepción), verificar conexión y suscripciones autorizadas, realizar una operación permitida sobre la base local de prueba y comprobar que el worker procesa el evento y el panel receptor se actualiza sin recargar. Comprobar además que recepción no recibe información médica ni eventos privados de otra recepcionista. Si no se observó ese recorrido, registrar la prueba de extremo a extremo como pendiente.

## Seguridad y colaboración

Trabajar en la rama indicada por el equipo e integrar mediante Pull Requests hacia develop. No modificar main ni usar la base histórica para verificar instalaciones. No ejecutar migrate:fresh, migrate:refresh, seeders históricos ni normalizadores contra una instalación existente.

No publicar .env, claves privadas, bases SQLite, respaldos, logs, certificados ni credenciales de socios. Esta guía es para pruebas locales y no requiere configurar servicios de producción.

Se conservan exportación PDF, tarjeta de socio, API autenticada con Laravel Sanctum e integración meteorológica con Open-Meteo. Las credenciales de API se gestionan privadamente.

## Equipo de desarrollo

| Integrante | Área |
|---|---|
| Diego Cardozo | Backend, lógica del sistema y gestión de información |
| Gabriela Lopez | Frontend, diseño de interfaz y experiencia de usuario |
| Adriana Heretichi | Integración y desarrollo Full Stack |

Proyecto académico — 2026. Laravel · Livewire · Tailwind CSS.

## Revisión local de tiempo real

La auditoría y los límites de la verificación en el clon aislado están en [AUDITORIA_TIEMPO_REAL_FENIX.md](AUDITORIA_TIEMPO_REAL_FENIX.md). Las pruebas de ingreso autorizado y salida real requieren un horario válido y no están aprobadas visualmente todavía.

Validación final del clon aislado: 460 pruebas Laravel y 2.257 aserciones, seis pruebas JavaScript y compilación Vite aprobadas. La auditoría distingue las comprobaciones reales de Chrome y los recorridos de tiempo controlado; el ingreso autorizado y la salida real siguen pendientes de un horario válido.

Presentación médica: el documento cargado queda pendiente; su aprobación o rechazo es un paso explícito exclusivo de la dueña. Recepción sólo ve la habilitación operativa. En grupos llenos, el formulario de inscripción permite registrar una espera explícita sin ocupar plaza; la incorporación posterior requiere autorización de la dueña.
