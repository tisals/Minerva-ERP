# Minerva - ERP

ERP contable para empresas colombianas. Laravel 13 · Inertia · Vue 3 · Tailwind 4 · MySQL · Redis/Horizon · Chromium (PDF).

## Repositorio

- `origin` → `https://github.com/tisals/Minerva-ERP` (fork de trabajo, se pushea acá)
- `upstream` → `https://github.com/bvr218/nubicta` (proyecto original, solo lectura: `git fetch upstream`)
- Rama base: `main`. El fork se llama **Minerva - ERP** (`APP_NAME`); el software original se llama **Nubicta** — son el mismo código.
- La marca (isotipo, favicon, PWA, `APP_NAME`) ya es de Minerva. La razón social, los NIT y los documentos DIAN siguen viniendo del registro de la empresa en base de datos: **el rebranding es de capa de presentación, no de contenido legal**.
- Convenciones heredadas de `deploy/after_deploy.sh` (producción) y del stack Mercurio (desarrollo).

## Estructura del proyecto

```
[Project Root]/
├── app/
│   ├── Console/Commands/   # comandos artisan (invoices:recurring, collections:run, dian:inbox-sync, siigo:*, taxes:alerts, radian:auto, backups:prune)
│   ├── Http/Controllers/   # web + API
│   ├── Models/             # Eloquent
│   ├── Jobs/ Events/       # colas de Horizon (envíos DIAN, correos, importaciones)
│   ├── Exports/ Reports/   # Excel y PDF
│   ├── Services/           # DIAN, Accounting, Inventory, Payroll, Siigo, Banks, Taxes, Backup, Mail
│   └── Support/
├── bootstrap/              # app.php, providers.php, cache/
├── config/                 # 26 configs (dian, erp, exogena, horizon, queue, services, permissions...)
├── database/
│   ├── migrations/         # 61 migraciones
│   ├── seeders/            # DatabaseSeeder, RolesSeeder, TaxSeeder, GeoSeeder
│   └── factories/
├── deploy/                 # after_deploy.sh, publish-github.sh (producción con Nginx + Supervisor)
├── docs/brand/             # logo e íconos SVG/PNG
├── lang/  public/  resources/  routes/  storage/  tests/
├── composer.json  package.json  vite.config.js  phpunit.xml  .env.example
└── memory.md               # Persistencia de sesion activa
```

## Reglas Críticas

### 0. Inicialización (/init)
- Ejecutar /init al inicio de nuevo proyecto
- Ya aplicado en este repo: AGENTS.md (contexto permanente) + memory.md (sesión activa)

### 1. Memoria
- Consultar memory.md al inicio de cada sesión
- AL TOCAR 60% → ejecutar `/compact` o proceso manual:
  1. Revisar lo hecho
  2. Consolidar (Goal, What Was Done, Key Discoveries, Files Created, How to Proceed, Lecciones Aprendidas)
  3. Sobrescribir memory.md
  4. NO reescribir todo - hacer resumen

### 2. Requisitos de runtime
- PHP 8.3 y Composer tienen que estar instalados en la máquina antes de trabajar en este repositorio. No descargues ni ejecutes scripts remotos para instalarlos.
- Extensiones PHP obligatorias: `bcmath ctype curl dom fileinfo gd intl mbstring openssl pdo_mysql sqlite3 tokenizer xml zip` + `pcntl` (Horizon).
  - `ext-soap` NO es necesaria: el cliente SOAP de la DIAN (`app/Services/Dian/SoapDianTransport.php`) arma el sobre SOAP a mano y lo envía con `Http::withBody()`.
  - `ext-redis` NO es necesaria: `predis/predis` está en `composer.json` → usar `REDIS_CLIENT=predis`.
- Servicios: MySQL 8 / MariaDB 10.6+, Redis (Horizon), Chromium headless (PDF de reportes).
- Node 20+ y npm para Vite.
- El host Windows NO tiene PHP ni Composer instalados: el entorno de ejecución es Docker Desktop (`php:8.3-cli` + Composer). No instalar PHP en el host.

### 3. Credenciales
- NO hardcodear tokens, API keys, passwords
- Usar variables de entorno o credenciales del sistema
- `.env` está en `.gitignore`; `.env.example` es la plantilla. Datos sensibles de la DIAN (certificados, PIN) viven en BD, no en el repo.

### 4. Formato de edición (diff, no archivo entero)
- **Archivo existente → `edit`**, con el `oldString` más corto que sea único. No re-emitir el archivo completo con `write` para cambiarle una parte.
- **`write` sólo crea archivos nuevos.** Para reemplazar un archivo existente casi por completo, usar `edit` por secciones.
- **No releer un archivo entero para volverlo a escribir**: leer sólo el rango que cambia (`read` con `offset` / `limit`).
- Si la sesión expone la herramienta `patch` (diff unificado; sólo se ofrece a modelos GPT), preferirla para cambios multi-archivo.

### 5. Reglas del dominio (DIAN / contable)
- Toda cambio en facturación electrónica debe mantener el XML UBL 2.1 y la firma XAdES-EPES válidos; hay tests de XML que no envían nada a la DIAN.
- Para ensayo sin red: activar **modo simulado** en Configuración → Facturación electrónica (`SimulatedDianTransport`).
- Numeración, CUFE/CUDE/CUDS/CUNE y tarifas salen del anexo técnico vigente: no tocar sin el documento normativo.

## Comandos Útiles

```bash
# Dependencias
composer install
npm ci && npm run build

# App
php artisan key:generate
php artisan migrate --seed          # crea empresa, PUC y admin (la contraseña sale en consola)
php artisan storage:link
php artisan serve --host=0.0.0.0   # servidor de desarrollo
npm run dev -- --host 0.0.0.0     # Vite (el config no fija host)
php artisan horizon                # colas: DIAN, correos, importaciones
php artisan schedule:work           # facturas recurrentes, cobro, DIAN inbox, alertas tributarias

# Calidad
docker compose run --rm test        # suite completa (MySQL propio, base descartable)
docker compose run --rm test php artisan test --filter=ApiAccessControlTest
./vendor/bin/pint                   # formateo PSR-12

# --- Docker Desktop (build unico: Node y Composer corren en el build) ------
docker compose up -d --build        # app :8002, worker (horizon), scheduler
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan test
docker compose logs -f app
docker compose down                 # NO borra las redes compartidas (son external)

# El compose REUSA MariaDB y Redis compartidos de Mercurio:
#   MariaDB -> red sailus-shared, alias `mariadb`, base `nubicta_dev`
#   Redis   -> red mercurio_sailus-dev, alias `redis`, indices 2 y 3
# Mailpit (SMTP) y phpMyAdmin tambien son los compartidos:
#   http://localhost:8025 (buzon)   http://localhost:8081 (phpMyAdmin)
```

## Docker Desktop (build unico)

El `Dockerfile` es multi-stage y resuelve todo dentro de la imagen: no hace
falta PHP, Composer, Node ni `vendor/` en el host.

| Etapa | Imagen | Que produce |
|---|---|---|
| `assets` | `node:20-bookworm-slim` | `npm ci` + `npm run build` → `public/build` (JS, CSS, fuentes Nunito) |
| `vendor` | `composer:2` | `composer install` → `vendor/` con el autoloader optimizado |
| runtime | `php:8.3-cli-bookworm` | app + `vendor/` + assets + Chromium (PDF) |

- Extensiones PHP de la imagen: `bcmath gd intl opcache pcntl pdo_mysql zip`.
  **No** `soap` (el cliente DIAN arma el sobre SOAP a mano) ni `redis`
  (se usa `predis`).
- Chromium se instala por apt en `/usr/bin/chromium`, que es exactamente el
  path por defecto que usa `TablePdf`.
- `public/storage` → `storage/app/public` (logos y adjuntos).
- `storage/` va montado desde el host: ahí viven los **certificados de firma
  de la DIAN** (`Storage::disk('local')` → `storage/app/private`), los logos,
  los logs y la cache.
- `.env` va montado read-only y además cargado con `env_file`. `APP_KEY` ya
  está generado; para rotarlo: `docker compose exec app php artisan key:generate --force`.


## Sistema de temas (claro / oscuro)

El lenguaje visual es el de **Minerva**: acento teal, neutros slate, tipografía
Inter, superficies elevadas y un tema claro/oscuro con botón de transición en la
barra superior (sol/luna). No es una copia de componentes — Minerva es
React + Tailwind 3 y esto es Vue + Inertia + Tailwind 4 — es el mismo lenguaje
portado a tokens.

**Un solo origen de verdad**: `resources/css/app.css`.

| Pieza | Dónde | Qué hace |
|---|---|---|
| Tokens claros | `@theme` en `app.css` | `--color-canvas/surface/raised/line/ink/muted/primary/ok/warn/danger…` |
| Tokens oscuros | `:root.dark` en `app.css` | Pisa los mismos nombres con la paleta invertida |
| Scope `.paper` | `app.css` | Re-declara **todos** los tokens en claro: los documentos se imprimen y se leen como papel, siempre claros |
| Componentes `.s-*` | `@layer components` | `.s-card`, `.s-btn`, `.s-input`, `.s-table`, `.s-badge`… (las vistas usan estas, no utilidades de color) |
| Toggle | `resources/js/composables/theme.js` | Lee la clase de `<html>`, escribe `localStorage['nubicta.theme']` |
| Anti-parpadeo | `resources/views/app.blade.php` | Script inline en el `<head>` que aplica el tema **antes del primer pintado** |

Reglas al tocar estilos:

- **Nunca escribir un color literal** (`#0275b3`, `bg-white` para una superficie
  nueva): usá el token (`text-primary`, `bg-[var(--color-raised)]`). Un hex
  hardcodeado no cambia con el tema.
- **Todo token nuevo que se use dentro de un documento tiene que re-declararse
  en el bloque `.paper`.** Si falta, hereda el valor oscuro y produce texto
  oscuro sobre papel blanco (ya pasó con `--color-tint` en `.doc-grid th`).
- **`.paper` no pinta fondo**: re-declara variables. El elemento que lo lleva
  debe traer su superficie (`bg-[var(--color-raised)]` o su propio `background`).
- Texto sobre acento va con `--color-on-primary` / `--color-on-ok`, nunca `#fff`:
  en oscuro los acentos son claros y el blanco se pierde.
- Placeholders: `--color-placeholder` está calibrado a ≥4.5:1 en ambos temas. No
  lo bajes "porque se ve mejor".

## Parches de seguridad (fork)

Este repo es un fork de `bvr218/nubicta`. Los cambios de codigo que tocan el
proyecto original estan documentados **parche por parche** en
[`docs/patches-seguridad.md`](docs/patches-seguridad.md): que cambia, por que,
como se verifica y como se revierte.

Estado actual: **P1** proxies de confianza acotados (`trustProxies` ya no es
`*`), **P2** directorio de usuarios aislado por empresa, **P3** la suite no
puede tocar una base real. Los hallazgos que se detectaron y **no** se tocaron
(por ser de alcance grande en un repo externo) estan en la misma tabla, con el
motivo.

Al tocar este codigo: nunca cambiar `trustProxies` a `'*'`, nunca quitar el
filtro `company_id` de las consultas a `User`, y nunca correr la suite fuera de
`docker compose run --rm test`.

## Archivos de Referencia

| Archivo | Propósito |
|---------|-----------|
| `README.md` | Instalación, módulos, requisitos y pasos de habilitación DIAN |
| `composer.json` / `composer.lock` | Dependencias PHP y scripts (`setup`, `dev`, `test`) |
| `package.json` / `package-lock.json` | Dependencias Node y scripts Vite |
| `.env.example` | Plantilla de variables; `ERP_*` = datos iniciales de la empresa |
| `config/dian.php` | Endpoints DIAN (habilitación/producción), política de firma, sets de prueba |
| `config/services.php` | Credenciales externas (Siigo, mail, AWS). **No tiene clave `chromium`** |
| `config/horizon.php` / `config/queue.php` | Colas y workers |
| `app/Services/Dian/` | Transporte SOAP, UBL, firma XAdES, documentos, nómina, RADIAN |
| `app/Services/Reports/TablePdf.php` | Genera PDF invocando Chromium por `Symfony\Process` |
| `app/Services/Accounting/` | PUC, asientos, exogenous, reportes financieros |
| `database/seeders/DatabaseSeeder.php` | Empresa + PUC + usuario administrador |
| `routes/console.php` | Cron: recurrentes, cobro, inbox DIAN, alertas, backups |
| `deploy/after_deploy.sh` | Pasos de despliegue en producción (Nginx + PHP-FPM + Supervisor) |
| `Dockerfile` | Imagen multi-stage de desarrollo: Node (assets) → Composer (vendor) → php:8.3 + Chromium |
| `docker-compose.yml` | Stack local: `app` (:8002), `worker` (Horizon), `scheduler`; redes compartidas `external: true` |
| `.dockerignore` | Excluye `vendor`, `node_modules`, `.env`, `public/build` y la cache local del contexto de build |
| `docs/patches-seguridad.md` | Parches de seguridad del fork: que cambio, por que, como verificar y como revertir |
| `docs/migracion-siigo.md` | Guia de extraccion desde Siigo sin API: que exportar, en que formato y como correr el preflight |
| `docs/design/ADD-SIIGO-001-migracion-sin-api.md` | Diseno de la migracion desde Siigo sin API: pipeline captura->normaliza->carga, dry-run/conciliacion obligatorios, sprints |
| `resources/css/app.css` | **Único origen de verdad del diseño**: tokens claros, bloque `:root.dark`, scope `.paper` y componentes `.s-*` |
| `resources/js/composables/theme.js` | Store del tema claro/oscuro + persistencia en `localStorage['nubicta.theme']` |
| `resources/views/app.blade.php` | Script inline anti-parpadeo que aplica el tema antes del primer pintado |

## Errores Comunes a Evitar

1. **El compose NO levanta MariaDB ni Redis: los reusa.** Vienen de las redes compartidas `sailus-shared` y `mercurio_sailus-dev`, declaradas `external: true`. No pasar esas redes a `external: false`: `docker compose down` borraría la red de 8 contenedores ajenos. Redis usa los índices 2 (app/colas/Horizon) y 3 (cache) porque db0 es de Mercurio y db4 de otro proyecto.
2. **`vendor/` no está commiteado** y `node_modules` puede venir sin `node_modules/.bin` → `npm run build` falla con "vite not found". Usar `npm ci`.
3. **`config/services.php` no define `chromium`**: `TablePdf` usa `config('services.chromium', '/usr/bin/chromium')`. En Debian bookworm el default coincide, pero no es configurable por `.env`.
4. **`.env.example` usa `DB_CONNECTION=sqlite` y `QUEUE_CONNECTION=database`**: para el stack completo hay que apuntar a MySQL y Redis (`REDIS_CLIENT=predis`).
5. **Horizon sin Redis**: `config/horizon.php` usa la conexión `default` de Redis; sin Redis el worker de colas no arranca.
6. **Chromium ausente = PDFs rotos**: `TablePdf::render` lanza `RuntimeException('No se pudo generar el PDF: ...')` si el binario no existe. Instalar `chromium` en la imagen PHP.
7. **`php artisan dev` NO es un servidor web**: `laravel/pao` es la herramienta de salida optimizada para agentes de testing. Para la UI usar `php artisan serve`.
8. **Vite sin `--host`** no es alcanzable desde fuera del contenedor.
9. **Fuentes Bunny**: `vite.config.js` usa `bunny('Nunito Sans')` → el build de assets descarga de la red; el contenedor de Node necesita internet.
10. **Los archivos de `storage/` no son persistentes** si no se montan como volumen: ahí viven logs, caché, logos y los certificados de firma de la DIAN.
11. **No borrar `storage/framework/views` a mano** salvo que se corrompa: Laravel regenera las vistas compiladas.
12. **`composer.json` declara `laravel/framework: ^13.17`**: usar imágenes PHP 8.3+/8.4, no 8.2.
13. **Los comandos `gentle-ai` fallan en esta máquina si no apuntás a los paths reales.** `C:\Users\innov\.config\opencode` y `C:\Users\innov\.gentle-ai` son junctions a `D:\DevTools\...`, y las operaciones de archivo de Go (resolver paths y tomar locks) no atraviesan junctions en Windows. Antes de cualquier `gentle-ai sync` / `review`, exportá:
    ```powershell
    $env:GENTLE_AI_HOME     = "D:\DevTools\gentle-ai"
    $env:XDG_CONFIG_HOME    = "D:\DevTools\xdg\config"
    ```
    Sin eso: `resolve absolute path for ...: The system cannot find the path specified` o `review store lock could not be acquired: The object manager encountered a reparse point`.
14. **PowerShell 5.1 borra las comillas dobles** al pasar argumentos a ejecutables nativos. Para JSON schemado (ej. `--intended-untracked-selection`) escapá las comillas antes: `$arg = $json.Replace('"','\"')`.
15. **La suite NO se corre con `php artisan test` dentro del contenedor `app`.** Ahi la base es `nubicta_dev` (la de trabajo) y `RefreshDatabase` hace `migrate:fresh`: la deja vacia. El tripwire de `tests/TestCase.php` lo frena antes de migrar, pero la via correcta es `docker compose run --rm test`, que usa la base descartable `nubicta_test`.
16. **`phpunit.xml` declara `sqlite :memory:` pero la suite no puede correr en sqlite**: hay migraciones con SQL solo-MySQL (`DATE_FORMAT`). Por eso la suite usa MySQL, sobre una base propia. El `force="true"` de los `<env>` es obligatorio: sin el, un `<env>` no reemplaza la `DB_CONNECTION` que inyecta el `env_file` del compose.
17. **Laravel prioriza `$_SERVER` sobre `$_ENV`**, y PHPUnit solo escribe `$_ENV` + `putenv()`. Por eso ningun `<env>` de phpunit.xml puede Ganarle a una variable real del contenedor: el override tiene que venir del `environment:` del compose.
18. **El CSS se compila en el build, no en caliente.** No hay Vite dev server: cambiar `resources/css` o cualquier `.vue` exige `docker compose build` (~6 min) o, para iterar rapido, compilar en un contenedor Node desechable y copiar: `docker run --rm -v "${PWD}:/app" -w /app node:20-bookworm-slim sh -c "npm ci && npm run build"`.
19. **`docker cp public\build contenedor:/var/www/html/public/build` anida el directorio** (`public/build/build`) cuando el destino ya existe. El workdir del contenedor es `/var/www/html`, no `/app`. Correcto: copiar a `/tmp/x`, `rm -rf` el destino y `mv`.
20. **Un color literal hardcodeado no cambia con el tema.** Las vistas usan clases `.s-*` y tokens (`text-ink`, `bg-surface`, `border-line`). Si agregas `#algo` o `bg-white` como superficie nueva, en oscuro se rompe. Y si el token es nuevo y se usa dentro de un documento, **tiene que re-declararse en el bloque `.paper`**.
21. **La cabecera de la tabla de lineas de los documentos usa `--color-grid-th`**, no `--color-tint`: `--color-tint` es para hover de filas y menus. Confundirlos deja la cabecera oscura sobre papel blanco.
22. **`{{-- ... --}}` no es un comentario de plantilla en Vue 3.** Es sintaxis de Vue 2: el parser lo interpreta como interpolación y el build muere con `Error parsing JavaScript expression` apuntando al `-`. Usar `<!-- ... -->`.
23. **Un build de Vite fallido deja los artefactos VIEJOS en `public/build`.** Si copiás `public/build` al contenedor después de un build roto, **pisás el bundle bueno con el viejo** y la app "sigue igual" sin error visible. Always verificar el exit code y comparar el hash del bundle servido (`/build/assets/app-*.js`) contra el local antes de copiar.
24. **Cambiar `APP_NAME` mueve los prefijos de Redis** (`cache`, `session`, `horizon`, vía `Str::slug(APP_NAME)`): invalida sesiones y deja huérfanos los jobs encolados bajo el prefijo viejo. Antes de tocarlo, verificar la cola (`pending=0, failed=0`).
25. **`php artisan tinker --execute='...'` se rompe con PowerShell 5.1** (se comen las comillas). Para código con strings, escribir un `.php` en un temp y pasarlo como argumento: `php artisan tinker /tmp/x.php`.
26. **El logo de marca no invierte su fondo.** `:root.dark .bg-white` existe para que las superficies sigan al tema, pero el chip del isotipo debe quedar blanco en los dos temas: por eso el token `--color-brand-chip` y la clase `.brand-tile`. Un logo teal sobre un panel teal desaparece.
27. **`VITE_*` se hornea en el bundle, y `.env` NO entra al contexto de build** (`.dockerignore` lo excluye a propósito). Cualquier `import.meta.env.VITE_*` vale en local y es `undefined` dentro de la imagen: por eso `app.js` tomaba el nombre de la app de `VITE_APP_NAME` y en Docker la pestaña decía "Laravel". El nombre de la app se lee del `<title inertia>` que renderiza el servidor (`config('app.name')`).

## Lecciones Aprendidas (Global)

- Crear mapeos detallados antes de modificar sistemas
- Mantener memory.md actualizado para persistencia
- Siempre consultar AGENTS.md al inicio de sesión
- Formato compacto: bullet points, no párrafos largos
- **NO cerrar sesión** sin actualizar memory.md
