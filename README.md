# GymControl · Gimnasio Fénix

Sistema de gestión de socios y control de acceso del Gimnasio Fénix. Usa Laravel 12, Livewire 3, MariaDB, Tailwind CSS y Vite. Reverb, Echo y la cola de Laravel actualizan los paneles en vivo.

## Índice

1. [Qué es GymControl y quién lo usa](#qué-es-gymcontrol-y-quién-lo-usa)
2. [Instalación local en Windows con XAMPP y MariaDB](#instalación-local-en-windows-con-xampp-y-mariadb)
3. [Arranque y prueba local](#arranque-y-prueba-local)
4. [Carga inicial y ensayo](#carga-inicial-y-ensayo)
5. [Hosting con Docker y despliegue en Render](#hosting-con-docker-y-despliegue-en-render)
6. [Solución de problemas y equipo](#solución-de-problemas-y-equipo)

## Qué es GymControl y quién lo usa

| Quién | Pantallas y tareas |
|---|---|
| **Administración** | **Panel Administrativo**, **Socios**, **Membresías**, **Aptos Físicos**, **Pagos**, **Control de Acceso**, **Operadores** y **Auditoría**. Administra el catálogo y a los operadores, resuelve solicitudes y decide si cada socio requiere certificado médico. |
| **Recepción** | **Panel de Recepción**, **Socios**, **Membresías**, **Pagos** y **Control de Acceso**. Registra socios, inscripciones y cobros autorizados, controla entradas y salidas y consulta **Mis solicitudes**. Ve la habilitación operativa y el estado de sus solicitudes. |
| **Socios** | Usan el PIN de seis dígitos en **Terminal de acceso** o el QR de su tarjeta. En la ficha, un operador autorizado puede usar **Emitir credenciales** e **Imprimir Tarjeta** cuando se cumplen los requisitos. Las credenciales del socio son independientes del inicio de sesión de los operadores. |

- **Inscripciones, cupos y espera.** En **Socios → Inscripciones** se eligen grupos y horarios. **Membresías** reúne disciplinas, precios, grupos y horarios. El catálogo inicial tiene cupo 15 por grupo. Cuando se llena, se puede registrar al socio en lista de espera sin ocupar plaza. Administración puede autorizar su incorporación si se libera un cupo.
- **Pagos.** **Pagos y Coberturas** registra cobros y vencimientos por inscripción. Recepción cobra por transferencia, débito o crédito con referencia de una operación confirmada. Administración registra el efectivo. El pago de otra disciplina o una cobertura que todavía no empezó no habilitan el acceso.
- **Decisión médica.** Administración revisa **Decisiones médicas pendientes** desde el panel y guarda la decisión en la ficha. Si requiere un certificado, **Aptos Físicos** permite cargarlo y revisarlo. Recepción puede solicitar revisión y consultar el resultado de su solicitud.
- **Acceso y asistencia.** Al confirmar un ingreso autorizado por PIN o QR, se guardan en una misma transacción la entrada y la asistencia a la clase vinculada. Abrir el QR solo realiza la consulta. La ventana de ingreso va desde cinco minutos antes hasta treinta minutos después del inicio, con el fin de la clase como límite excluyente. La puntualidad usa la tolerancia configurada. La salida cierra la permanencia y conserva la asistencia. El cierre automático deja la indicación «Salida no registrada».
- **Historial y PDF.** **Control de Acceso → Historial de asistencias** muestra **Asistencias por clase** y el historial de ingresos. Ambos roles pueden filtrar por día, mes o rango, socio, disciplina, grupo, horario y estado. **Exportar PDF** usa los filtros activos y exporta todas las filas coincidentes. Las tablas son de consulta. La bandeja **Solicitudes** conserva el flujo de resolución de correcciones registradas y **Auditoría** guarda la trazabilidad.
- **Paneles en vivo.** Los cambios confirmados actualizan los indicadores y las listas correspondientes a cada rol sin recargar la página. **Asistencias a clase de hoy** cuenta socios distintos en la fecha local del gimnasio. Si alguien asiste a dos turnos, se muestran ambas filas y se cuenta una sola persona.

## Instalación local en Windows con XAMPP y MariaDB

### Requisitos y versiones

- Git, XAMPP con PHP y MariaDB, Composer 2, Node.js y npm. Activá **MySQL** en el panel de XAMPP. XAMPP identifica así el servicio MariaDB. Activá **Apache** si vas a servir la aplicación con Apache o a usar phpMyAdmin. Con `php artisan serve` alcanza con MariaDB para servir Laravel.
- **Verificado en el candidato** con Apache 2.4.65, PHP 8.5.12 de XAMPP, MariaDB 10.11.16, Composer 2.10.3 y Node.js 24.22.1 con npm 11.19.1. El proyecto declara PHP `^8.2`. Usá `composer check-platform-reqs` para comprobar los requisitos de la versión instalada. Vite 7 admite Node.js 20.19+ o 22.12+ en las ramas correspondientes.
- Habilitá en el `php.ini` activo las extensiones necesarias, entre ellas `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `fileinfo`, `dom`, `xml` y `zip`. Para las pruebas activá `pdo_sqlite` y `sqlite3`. Si cambiaste el `php.ini`, reiniciá Apache cuando lo uses.

### Instalación local nueva

Ejecutá este primer bloque en **PowerShell desde la carpeta que contendrá el repositorio**. El ejemplo usa `C:\xampp\htdocs` y un nombre nuevo de carpeta. La rama `main` dará esta versión una vez integrada la entrega. Hasta entonces, para estos pasos usá la copia candidata indicada por el equipo.

```powershell
$env:Path = 'C:\xampp\php;' + $env:Path
Get-Command php
php --version
php --ini
composer --version
node --version
npm.cmd --version

Set-Location C:\xampp\htdocs
git clone --branch main https://github.com/adri-heretichi/gymcontrol.git gymcontrol-fenix
Set-Location .\gymcontrol-fenix
Copy-Item .env.example .env
```

Con MariaDB de XAMPP iniciado, creá **una base nueva**. Desde **la raíz del repositorio**, ejecutá el cliente de XAMPP. Usá la contraseña local de `root` o presioná Enter si esa cuenta local no tiene contraseña. Si la base ya existe, elegí otro nombre antes de continuar.

```powershell
& 'C:\xampp\mysql\bin\mariadb.exe' --protocol=TCP --host=127.0.0.1 --port=3306 --user=root --password --execute='CREATE DATABASE gymcontrol_fenix_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
notepad .env
```

En `.env`, ajustá estos campos. El ejemplo usa un servidor local y la configuración habitual de XAMPP. Si usás otro puerto o una cuenta de base dedicada, poné sus valores reales. Para esta instalación conservá las cuatro referencias `VITE_REVERB_*` de `.env.example`.

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gymcontrol_fenix_local
DB_USERNAME=root
DB_PASSWORD=
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database
REVERB_APP_ID=local-gymcontrol
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=localhost,127.0.0.1
TERMINAL_SOLO_RED_LOCAL=true
```

Generá dos valores distintos con el siguiente comando. Copiá uno a `REVERB_APP_KEY` y el otro a `REVERB_APP_SECRET` en `.env`. La clave pública identifica la aplicación WebSocket. El secreto queda en el servidor.

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Desde **la raíz del repositorio nuevo**, instalá dependencias, generá la clave de Laravel para esta instalación y cargá el esquema y el catálogo inicial.

```powershell
composer install
composer check-platform-reqs
npm.cmd ci
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan migrate:status
php artisan db:seed
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

Abrí `http://127.0.0.1:8000/login` con una de las cuentas de la [carga inicial](#instalación-normal). Para recibir las actualizaciones en vivo, arrancá también Reverb y el worker como se indica abajo. Los certificados se guardan en `storage/app/private` y se descargan mediante una ruta con autorización. Asegurate de que PHP pueda escribir en `storage` y `bootstrap/cache`. Este flujo funciona sin `php artisan storage:link`, que se reserva para archivos que una instalación decida servir mediante el disco público.

### Actualización local de una copia existente

Hacé un respaldo de la base y del almacenamiento privado antes de migrar. Guardá `.env` y su `APP_KEY` fuera del repositorio junto con el respaldo. Si `git status` muestra cambios, preservalos y revisalos antes de cambiar de rama. Estos comandos suponen una copia de trabajo limpia y la entrega ya integrada en `origin/main`.

Desde **la raíz de la copia existente**, por ejemplo `C:\xampp\htdocs\gymcontrol`, con los procesos de esa copia detenidos y MariaDB iniciado:

```powershell
git status --short --branch
git fetch origin
git switch main
git merge --ff-only origin/main
composer install
composer check-platform-reqs
npm.cmd ci
php artisan config:clear
php artisan migrate:status
php artisan migrate
npm.cmd run build
```

Si Git rechaza el avance rápido, revisá las diferencias antes de seguir. Conservá la configuración y agregá manualmente las variables nuevas que necesite tu entorno. La clave anterior permite seguir leyendo credenciales cifradas. En una actualización habitual, omití `key:generate`, la copia de `.env.example` y los seeders de demo. Volvé a iniciar los procesos de la sección siguiente.

## Arranque y prueba local

### Una terminal por proceso

Los comandos se ejecutan desde **la raíz del repositorio** en terminales PowerShell separadas. Para un arranque con assets compilados, ya alcanza con el `npm.cmd run build` de la instalación o actualización.

| Terminal | Comando | Uso |
|---|---|---|
| 1 · Laravel | `php artisan serve --host=127.0.0.1 --port=8000` | Atiende la aplicación. Omitila si usás Apache. |
| 2 · Vite | `npm.cmd run dev -- --host=127.0.0.1` | Opcional cuando editás los assets. La aplicación sigue abriéndose por la URL de Laravel o Apache. |
| 3 · Reverb | `php artisan reverb:start --host=127.0.0.1 --port=8080` | Atiende las conexiones WebSocket locales. |
| 4 · Cola | `php artisan queue:work database --queue=realtime,default --tries=3` | Procesa los eventos que llegan a los paneles. |
| 5 · Programador | `php artisan schedule:work` | Ejecuta los cierres automáticos de permanencias. Mantené un solo programador por instalación. |

| Servidor | Login | Salud | Terminal PIN |
|---|---|---|---|
| Laravel | `http://127.0.0.1:8000/login` | `http://127.0.0.1:8000/up` | `http://127.0.0.1:8000/terminal` |
| Apache con el ejemplo siguiente | `http://127.0.0.1:8001/login` | `http://127.0.0.1:8001/up` | `http://127.0.0.1:8001/terminal` |

Para usar **Apache de XAMPP**, habilitá `mod_rewrite` y apuntá el `DocumentRoot` de un virtual host a `public`, con la aplicación en la raíz de la URL. El navegador autoriza los canales en `/broadcasting/auth` y necesita que la ruta llegue a Laravel. Un virtual host en un puerto libre evita depender de un prefijo como `/gymcontrol-fenix/public`. Ejemplo para agregar a la configuración de Apache, ajustando la ruta del clon:

```apache
Listen 127.0.0.1:8001
<VirtualHost 127.0.0.1:8001>
    ServerName localhost
    DocumentRoot "C:/xampp/htdocs/gymcontrol-fenix/public"
    <Directory "C:/xampp/htdocs/gymcontrol-fenix/public">
        AllowOverride All
        Require local
    </Directory>
</VirtualHost>
```

Cambiá `APP_URL` a `http://127.0.0.1:8001`, ejecutá `php artisan config:clear` desde el repositorio y reiniciá Apache desde XAMPP. Reverb conserva su propio puerto. La prueba del candidato usó Apache con `public` como raíz en un puerto aislado y assets compilados.

### Comprobación con ambos roles

En una base de prueba, abrí **Panel Administrativo** y **Panel de Recepción** en dos perfiles de navegador. Registrá un socio ficticio desde Recepción, resolvé su decisión médica con Administración, inscribilo y registrá el cobro en el grupo de prueba. Emití credenciales desde su ficha. Dentro de la ventana del grupo, confirmá ingreso y salida por PIN o QR y verificá que la permanencia aparece y luego se cierra sin recargar los paneles. En ambos perfiles, abrí **Historial de Asistencias**, filtrá por socio y fecha y descargá **Exportar PDF**. Para probar el QR desde otro dispositivo necesitás una URL que ese dispositivo pueda abrir y una configuración de red acorde.

### Pruebas automatizadas

Desde **la raíz del repositorio**, en una terminal separada de los procesos locales. Las pruebas de PHP usan SQLite en memoria. Las variables de esta terminal mantienen el esquema y los datos de prueba separados de MariaDB. Si configuraste un entorno de pruebas propio, verificá que apunte a SQLite en memoria antes de comenzar.

```powershell
npm.cmd run build
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:APP_CONFIG_CACHE = Join-Path (Get-Location) 'bootstrap/cache/pruebas-config-inexistente.php'
php artisan test --compact
npm.cmd test
```

Cerrá esa terminal al terminar para que otros procesos no hereden las variables de pruebas. En el candidato `4fdcddc` se verificaron `/up`, el inicio de sesión, los listados, los PDF y los paneles en vivo en Apache y MariaDB de XAMPP sobre una base aislada. Pasaron **587 pruebas PHP** con **3.593 aserciones**, **18 pruebas JavaScript** y la compilación de Vite. Docker Compose y Render quedan pendientes de validación.

## Carga inicial y ensayo

### Instalación normal

En **la raíz de una instalación nueva**, con una base ya migrada, `php artisan db:seed` ejecuta `DatabaseSeeder`. Crea las cuentas iniciales si todavía no hay usuarios y carga cuatro disciplinas, sus precios y el catálogo de grupos y horarios. Deja vacía la tabla de socios. El catálogo incluye ocho grupos de mañana y cinco grupos de ensayo de tarde. El seeder general conserva las cuentas y las entradas del catálogo ya existentes. `UserSeeder`, ejecutado por separado, sí puede restablecer las cuentas iniciales.

| Operador | Correo inicial | Contraseña inicial local |
|---|---|---|
| Administrador General | `admin@gymcontrol.com` | `password` |
| Recepcionista de Turno | `recep@gymcontrol.com` | `password` |

La contraseña predeterminada es para la instalación académica local. En una instalación nueva que vaya a quedar accesible fuera del equipo, definí contraseñas únicas para ambos operadores mediante `GYMCONTROL_DEMO_ADMIN_PASSWORD` y `GYMCONTROL_DEMO_RECEPTION_PASSWORD` antes de la carga inicial. Ese seeder usa ambos valores cuando están provistos y la tabla de usuarios está vacía.

### Grupo lleno opcional

El grupo **Kapap Krav Maga · DEMO FENIX - Grupo A**, martes de 08:00 a 09:00, queda con 15 inscriptos y sin espera. Se crean 15 socios ficticios y sus coberturas, credenciales e historial de asistencia. Por defecto se carga el martes **08/12/2026**, víspera de `GYMCONTROL_DEMO_FECHA_DEFENSA=2026-12-09`. Hay 15 presentes, 12 salidas y tres cierres automáticos que conservan la presencia.

Ejecutá desde **la raíz del repositorio**. Elegí un solo camino según la base:

| Base | Comando | Cuándo usarlo |
|---|---|---|
| MariaDB aislada `gymcontrol_demo` o `gymcontrol_qa` | `php artisan db:seed --class=GrupoLlenoEnsayoSeeder` | Con esquema y catálogo inicial instalados, sin socios ajenos al ensayo y con `GYMCONTROL_DEMO_DATABASE` igual al nombre exacto de la base. |
| Base local `gymcontrol` confirmada | `php artisan demo:cargar-local --confirmar-base=gymcontrol` | Solo para la base de ensayo respaldada, con `APP_ENV=local` y cuando se quiera cargar allí explícitamente. La orden comprueba la base configurada y la seleccionada en MariaDB. |
| Instalación aislada completa de demo | `php artisan demo:inicializar --espera=60` | Espera la conexión, comprueba la base de demo, migra y ejecuta la carga normal y el grupo lleno. Requiere `APP_KEY`. Si todavía no hay cuentas, exige dos contraseñas distintas de al menos 12 caracteres. |

También se admiten sufijos separados por guiones bajos con letras minúsculas y números, por ejemplo `gymcontrol_qa_fenix`. Si querés hacer el ensayo después de una instalación normal, creá y configurá otra base con uno de esos nombres. La carga del grupo verifica la base y conserva una marca de ejecución. Puede completar la carga anterior reconocida con cuatro presentes sin duplicarlos. Usá la base de la defensa únicamente para la demostración ya preparada. Las pruebas de instalación y los seeders de ensayo corresponden a una base aparte.

### Docker Compose para una demo aislada · pendiente de prueba

El repositorio incluye `compose.yaml`. Desde **la raíz del repositorio**, prepará un archivo privado `.env.demo-compose` y completá estos valores. Generá `APP_KEY` con `php artisan key:generate --show` si ya tenés las dependencias PHP instaladas. Para volver a abrir la demo con el mismo volumen, conservá la clave y las credenciales de MariaDB.

```dotenv
APP_KEY=
DB_PASSWORD=
REVERB_APP_SECRET=
GYMCONTROL_DEMO_ADMIN_PASSWORD=
GYMCONTROL_DEMO_RECEPTION_PASSWORD=
```

```powershell
docker compose --env-file .env.demo-compose up --build -d
docker compose --env-file .env.demo-compose ps -a
docker compose --env-file .env.demo-compose logs init
docker compose --env-file .env.demo-compose logs web reverb queue schedule
Invoke-WebRequest -UseBasicParsing http://127.0.0.1:8000/up
```

Por defecto publica la aplicación en `http://127.0.0.1:8000` y Reverb en `127.0.0.1:8080`. `init` espera a MariaDB y ejecuta `demo:inicializar` sobre `gymcontrol_demo`. Los servicios de la app esperan que termine correctamente. Los volúmenes conservan la base y los archivos privados. Para detener la demo y conservar los datos, usá `docker compose --env-file .env.demo-compose down` sin `-v`.

## Hosting con Docker y despliegue en Render

El candidato incluye configuración para un hosting compatible con Docker, como Render. **La rama prevista para desplegar es `main` una vez integrada la entrega.** Se revisó `docker/start-container.sh` y se comprobó qué comandos ejecuta. **Todavía falta construir y ejecutar la imagen Docker. Render queda pendiente de validación.**

### Preparación en el panel de Render

Cuando esté autorizado el primer despliegue, conectá el repositorio de GitHub `adri-heretichi/gymcontrol` a un **Web Service**, seleccioná `main` y el runtime **Docker** y apuntá el contexto y el `Dockerfile` a la raíz del repositorio. Para el servicio web usá `SERVICE_ROLE=web` y health check `/up`. El script escucha en `0.0.0.0:$PORT`. Antes de integrar, verificá la configuración de publicación de los servicios vinculados a `main`. En Render, **Auto-Deploy → Off** permite decidir cuándo iniciarlo manualmente. Crear un servicio nuevo puede iniciar el primer despliegue. [Docker en Render](https://render.com/docs/docker) · [Health checks](https://render.com/docs/health-checks) · [Despliegues automáticos](https://render.com/docs/deploys)

### Variables de ejecución y del build

| Dónde | Variables | Configuración |
|---|---|---|
| Ejecución · Laravel | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `LOG_CHANNEL=stderr` | `APP_URL` es la URL HTTPS del servicio web. Configurá `SESSION_DRIVER=database` si necesitás sesiones compartidas. `GYM_CACHE_STORE=database` comparte el estado de seguridad entre instancias. |
| Ejecución · secretos | `APP_KEY`, `DB_PASSWORD`, `REVERB_APP_SECRET` | Cargalos en la configuración privada del servicio. Usá la misma clave de Laravel en los procesos que comparten una instalación y conservála al actualizar. Si aprovisionás operadores, las dos contraseñas iniciales también son secretos. |
| Ejecución · MariaDB | `DB_CONNECTION=mariadb`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Usá una instancia MariaDB accesible para los servicios de Render, con una cuenta para la aplicación. Obtené el host, puerto y requisitos de red o TLS del proveedor. Si el proveedor requiere una CA, `MYSQL_ATTR_SSL_CA` apunta al archivo disponible en el servicio. El hostname `db` corresponde solo a Compose. |
| Ejecución · eventos | `BROADCAST_CONNECTION=reverb`, `QUEUE_CONNECTION=database`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Compartí ID, clave y secreto de Reverb. Los servicios que publican eventos apuntan al endpoint alcanzable de Reverb, por ejemplo su hostname público con puerto `443` y esquema `https`. |
| Ejecución · listener de Reverb | `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT`, `REVERB_ALLOWED_ORIGINS` | Alineá el puerto interno de Reverb con el puerto del servicio que recibe tráfico. En orígenes permitidos incluí el hostname de la app web. El navegador debe poder alcanzar el WebSocket por WSS. |
| Build · valores públicos | `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | El Dockerfile los recibe como argumentos. Informá la clave pública y el host público de Reverb, normalmente con `443` y `https`. Los cambios requieren reconstruir la imagen. |

El candidato permite configurar `TRUSTED_PROXIES`. Usalo cuando el alojamiento termine HTTPS en un proxy de confianza. `*` corresponde a una instancia a la que se accede exclusivamente por ese balanceador. Mantené los secretos fuera de `VITE_*`, de los argumentos consumidos por el Dockerfile y de GitHub. Los certificados se escriben en `/var/www/storage/app/private`. Prevé almacenamiento persistente para ese directorio si el servicio web manejará documentos reales. [Variables de Docker en Render](https://render.com/docs/docker#environment-variable-translation) · [Discos persistentes](https://render.com/docs/disks)

### Roles de la imagen y migraciones

| `SERVICE_ROLE` | Función |
|---|---|
| `web` | Sirve Laravel y expone `/up`. |
| `reverb` | Escucha los WebSockets para Echo. Debe ser alcanzable por los navegadores. |
| `queue` | Worker de fondo con `realtime,default` por defecto. |
| `schedule` | Programador de cierres de permanencias. Ejecutá una sola instancia. |
| `migrate` | Termina después de ejecutar `php artisan migrate --force`. |
| `demo-init` | Inicializa una base aislada de demostración. Incluye migraciones y datos de ensayo. |

**Bloque Render.** El siguiente comando va en **Pre-Deploy Command** del servicio web, o en una tarea puntual con el entorno de ejecución de la aplicación y la imagen configurada en `/var/www`. Si usás el rol `migrate`, el script ya ejecuta este comando. Aplicá las migraciones una vez por entrega y esperá que terminen antes de iniciar los servicios que dependen del esquema. El paso previo al despliegue depende del tipo y plan de servicio. [Comandos previos al despliegue](https://render.com/docs/deploys#pre-deploy-command)

```sh
php artisan migrate --force
```

Para verificar el acceso a MariaDB desde una consola autorizada del servicio, ejecutá `php artisan migrate:status` en `/var/www`. En una instalación nueva y vacía que requiera las cuentas y el catálogo iniciales, la carga normal es `php artisan db:seed --force` con ambas contraseñas propias configuradas. El entorno de producción se inicializa sin el grupo ficticio. Antes de aprobar un despliegue, falta construir y arrancar la imagen, comprobar `/up` y la conexión a MariaDB, y repetir un ingreso y una salida observando Reverb, la cola y ambos paneles.

## Solución de problemas y equipo

| Síntoma | Qué revisar desde la raíz de GymControl |
|---|---|
| MariaDB rechaza la conexión | Confirmá el servicio **MySQL** de XAMPP y probá `Test-NetConnection 127.0.0.1 -Port 3306`. Revisá `DB_HOST`, `DB_PORT`, `DB_DATABASE` y las credenciales de `.env`. Corré `php artisan config:clear` y `php artisan migrate:status`. El `/up` comprueba el arranque de Laravel. La conexión a la base se verifica por separado. |
| Pantalla sin estilos o error de manifiesto de Vite | Corré `npm.cmd ci` y `npm.cmd run build`, o iniciá `npm.cmd run dev`. Si el navegador intenta conectarse a un servidor Vite detenido, revisá `public/hot` y retiralo solo si quedó de una ejecución anterior. Tras cambiar valores `VITE_REVERB_*`, reiniciá Vite o recompilá. |
| El panel queda sin actualizar | Revisá la conexión WebSocket en el navegador y el puerto con `Test-NetConnection 127.0.0.1 -Port 8080`. Compará clave, host, puerto y esquema públicos con los de Reverb. Si `/broadcasting/auth` devuelve error, verificá la sesión, el origen permitido y que Apache sirva Laravel en la raíz de la URL. |
| Reverb conecta, pero el evento no llega | Confirmá `BROADCAST_CONNECTION=reverb`, `QUEUE_CONNECTION=database` y las migraciones de colas. Mirá la salida de `queue:work` y ejecutá `php artisan queue:failed`. Después de actualizar, reiniciá el worker de esa instalación para que cargue el código nuevo. |
| No se cierran permanencias vencidas | Verificá la zona horaria y `php artisan schedule:list`. Mantené activo `php artisan schedule:work`. El comando programado `permanencias:cerrar-vencidas` recupera los cierres pendientes. |
| La sesión por inactividad o los candados fallan | Revisá permisos de escritura en `storage/framework/cache/data` si `GYM_CACHE_STORE=file`. Para varias instancias usá un almacén compartido para los controles de seguridad. `CACHE_STORE=array` es independiente de ese ajuste. |

Conservá `.env`, respaldos, certificados y credenciales fuera de Git. Para futuras publicaciones, usá la identidad humana del autor y revisá que mensajes de commit y PR estén libres de créditos automáticos.

### Equipo de desarrollo

| Integrante | Área |
|---|---|
| Diego Cardozo | Backend, lógica del sistema y gestión de información |
| Gabriela Lopez | Frontend, diseño de interfaz y experiencia de usuario |
| Adriana Heretichi | Integración y desarrollo Full Stack |

Proyecto académico · 2026. Consultá el [checklist de pruebas de GymControl](CHECKLIST_PRUEBAS_GYMCONTROL_FENIX.md) y el [repositorio del equipo](https://github.com/adri-heretichi/gymcontrol).
