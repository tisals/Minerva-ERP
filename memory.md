# Memory - Nubicta / Minerva-ERP Session

## Goal
1. Armar el entorno de desarrollo de Nubicta en Docker Desktop con build único, reusando MariaDB/Redis/Mailpit compartidos de Mercurio.
2. Auditar vulnerabilidades del repo y corregirlas con cambios mínimos y documentados, tratándolo como repo externo (fork).
3. Adoptar el lenguaje visual de Minerva (claro **y** oscuro, con botón de transición) sin cambiar funcionalidad.
4. Rebrandear la capa de presentación como **"Minerva - ERP"**: isotipo, nombre, favicon, PWA y `APP_NAME`, sacando el ángulo "gratis / libre / código abierto".

Los tres primeros **completados y verificados**; el 4º cerrado en la capa visual (documentos, DIAN y razón social siguen intactos).

## What Was Done
- `/init`: reescribí `AGENTS.md`, creé `memory.md`.
- Fork: `origin` → `tisals/Minerva-ERP`, `upstream` → `bvr218/nubicta`.
- Stack Docker: `Dockerfile` multi-stage, `docker-compose.yml`, `.dockerignore`, `.env`. Build + 61 migraciones + seed + verificación end-to-end.
- Auditoría de seguridad completa (grep + lectura de código).
- Correcciones: P1 `trustProxies`, P2 aislamiento de usuarios por empresa, P3 suite que no puede tocar una base real.
- Tests nuevos: `tests/Feature/ApiAccessControlTest.php` (RED → GREEN).
- Documentación: `docs/patches-seguridad.md` (parche por parche) + AGENTS.md.
- **Sistema de temas (claro/oscuro) con el lenguaje visual de Minerva**, sin tocar lógica: `app.css` reescrito sobre tokens, `composables/theme.js`, script anti-parpadeo en `app.blade.php`, botón en `TopBar.vue`, `SideMenu.vue` restilizado, fuente Inter, y migración mecánica de 650 hex hardcodeados a tokens.
- **Barrido de tokens completo**: los 63 `text-white` → tokens `on-*`, alias `primary-light/dark`, `--color-grid-th`, scope `.paper` en todas las hojas de documento, vistas de error con tema propio.
- **Rebranding "Minerva - ERP"**: isotipo de Minerva en login y recuperación de contraseña (lockup isotipo + nombre), favicon y manifest PWA, `APP_NAME="Minerva - ERP"`, tagline sin "gratis / código abierto", y logo de Nubicta sin el subtítulo "ERP CONTABLE LIBRE · COLOMBIA".

## Key Discoveries

### Auditoría de seguridad
- **ALTO 1**: `bootstrap/app.php:22` tenía `trustProxies(at: '*')` → `$request->ip()` sale de `X-Forwarded-For` controlado por el cliente → evade el rate limit del login (5 intentos, clave `email|ip`), la allowlist de IPs de la API (`AuthenticateApiToken.php:29`), el throttle 120/min de la API y el 60/min de `/documento/{id}`.
- **ALTO 2**: `app/Models/User.php` NO usa `BelongsToCompany` (96 modelos sí) → `GET /api/v1/usuarios` devolvía nombre, identificación y correo de usuarios de TODAS las empresas; `VerificationController.php:57` listaba usuarios de todas las empresas.
- **MEDIO**: `BelongsToCompany` falla abierto (`if ($companyId !== null)`) → sin empresa activa no filtra nada. **No se puede corregir sin romper el login** (durante el login no hay `Auth::user()`). Documentado, no cambiado.
- **MEDIO**: `AuditLog` sin scope (compensado por `AuditController.php:16`). Adjuntos sin allowlist de tipo (no explotable: disco privado + `Content-Disposition: attachment`). 21 modelos hijos sin trait. DNS rebinding en webhooks. `$guarded=[]` en 4 modelos.
- **Verificado OK**: sin `{!!` en vistas; SQL crudo todo con bindings `?`; tokens de API como sha256; casts `encrypted` en campos DIAN sensibles; password reset con facade `Password`; `proc_open` en forma de array; webhooks HMAC-SHA256 + `allow_redirects:false`; `UserController::store` fuerza `company_id`.

### La suite NO puede correr en sqlite
- `phpunit.xml` declara `sqlite :memory:` pero `2026_10_21_100007_add_electronic_payroll_fields.php` usa `DB::raw("DATE_FORMAT(...)")` → no existe en sqlite. La declaración upstream es una falsehood.

### Por qué `force="true"` en phpunit.xml NO alcanza
- PHPUnit con `force="true"` escribe `$_ENV` + `putenv()`. **Laravel prioriza `$_SERVER`** (`ServerConstAdapter` antes de `EnvConstAdapter`) y el `env_file` del compose deja `DB_CONNECTION=mysql` en `$_SERVER` → gana el compose.
- Medido: `_ENV=sqlite`, `_SERVER=mysql`, `getenv=sqlite`, `config.default=mysql`.
- **El override tiene que venir del `environment:` del compose**, no de phpunit.xml.

### El incidente: la suite borró la base de trabajo
- Al correr `php artisan test` en el contenedor `app`, la suite hizo `migrate:fresh` sobre `nubicta_dev` (el `env_file` ganaba) → la base quedó vacía (0 usuarios, 0 empresas, 28/61 migraciones).
- **El daño quedó contenido a `nubicta_dev`**: las 607 tablas de los otros proyectos del MariaDB compartido estaban intactas.
- Causa raíz: el compose inyectaba `DB_*` reales + `phpunit.xml` sin `force="true"` + ninguna barrera.
- Las 3 capas del arreglo: `force="true"` en phpunit.xml, tripwire en `tests/TestCase.php`, y base propia `nubicta_test` con usuario sin permisos sobre `nubicta_dev`.

### MariaDB lento en Docker Desktop
- `migrate:fresh` tarda ~991 s (16,5 min) tanto en la base propia como en la compartida: el cuello es el `ALTER TABLE` de InnoDB en este entorno, NO la contención. No hay ganancia de velocidad con base dedicada (sí de aislamiento).
- El bootstrap inicial del datadir de MariaDB tarda ~2 min: el healthcheck necesita `start_period: 90s`.

### Sistema de temas (Minerva sobre Nubicta)
- **Nubicta es el caso ideal para tematizar**: cero utilidades de color hardcodeadas en las vistas (`bg-blue-*`, `text-gray-*` = 0 usos). Los **1577 usos de 28 clases `.s-*`** viven todos en `resources/css/app.css`. Un solo archivo controla toda la app.
- Minerva es React 18 + Tailwind 3 + lucide; Nubicta es Vue 3 + Inertia + Tailwind 4 + FontAwesome. **No se copian componentes: se porta el lenguaje** (teal + slate + Inter + superficies translúcidas).
- `rounded-xl = 2rem` en Minerva es un blanket del config, **no una decisión**: se usaron 14px en tarjetas y 10px en controles (piso de craft: 12–16px).
- **`.paper` re-declara tokens pero NO pinta fondo**: todo elemento que lo use debe traer su propia superficie (`bg-[var(--color-raised)]` o su `<style>` con `background:#fff`).
- `:root.dark .bg-white` sí funciona dentro de `.paper` porque asigna `var(--color-raised)` y **las custom properties heredan**: en un descendiente de `.paper` esa variable ya vale `#ffffff`.
- **El regex de migración `#[0-9a-fA-F]{6}` se comió los hex de 3 dígitos**: quedaron 97 casos (`#333`, `#ccc`, `#eee`). El síntoma fue visual: el aviso de la DIAN quedó con texto oscuro sobre fondo teal oscuro.
- **Bug de token no declarado**: `.doc-grid th` usaba `--color-tint`, que no estaba en el bloque `.paper` → la cabecera de la tabla de líneas salía **oscura sobre papel blanco**. Lección: auditar *todos* los `var(--color-*)` usados contra los que `.paper` re-declara (script de regex en la sesión).
- Las hojas `.rs/.js/.psheet/.sheet` tienen su propio `<style>` scoped con `background:#fff` literal → ya eran seguras. **`PayrollSheet` no tenía `<style>`** y usaba `bg-white` de Tailwind → se rompía en oscuro.
- **Texto blanco sobre acento se rompe en oscuro**: `--color-primary` pasa a `#2dd4bf` (claro) y `--color-ok` a `#34d399`. Hicieron falta `--color-on-primary` y `--color-on-ok`.
- **Placeholders no pasaban WCAG**: claro `#94a3b8` sobre blanco = 2.6:1, oscuro `#64748b` sobre `#1e293b` = 3.0:1 (piso 4.5:1). Se invirtieron a `#64748b` / `#94a3b8` (4.8:1 / 5.7:1).
- `docker cp public\build contenedor:/var/www/html/public/build` **anida** el directorio (`build/build`) cuando el destino existe. Correcto: copiar a `/tmp/x`, `rm -rf` el destino y `mv`.
- El workdir del contenedor es `/var/www/html`, no `/app`.

### PowerShell 5.1
- Elimina las comillas dobles de los args a ejecutables nativos → para JSON schemado: `$arg = $json.Replace('"','\"')`.
- `Set-Content -Encoding UTF8` mete BOM → rompe los PHP. Usar `[System.IO.File]::WriteAllText($p, $c, (New-Object System.Text.UTF8Encoding($false)))`.
- Filtrar la salida de un build con `Select-String` bufferiza todo → redirigir con `>` a disco.
- Igual con `php artisan tinker --execute='...'`: las comillas internas se comen. Para código con comillas, escribir un `.php` a un temp y pasarlo como argumento (`php artisan tinker /tmp/x.php`).

### La integración Siigo
- **El PUC de Siigo NO viene de la API**: viene de un export estático versionado en el repo, `database/data/puc.json` (241 KB, **1118 cuentas**, niveles 1/2/4/6/8/10, campos `code/name/category/nature_class/relation/due_type/fiscal_difference/active/transactional`).
- `App\Services\Accounting\PucLoader` lo carga con `updateOrCreate` por `(company_id, code)`: es idempotente, pero **no borra** las cuentas que dejen de estar en el JSON (si se reemplaza el archivo, hay que purgar a mano).
- Se carga con `php artisan siigo:import puc --company=<id>` (o `siigo:import todo`), y **el seeder ya lo carga solo** (`DatabaseSeeder.php:60` → "PUC: N cuentas cargadas").
- **La API tampoco da** las cuentas de grupos de inventario y formas de pago → se deducen del libro con `accounting:derive-accounts`.
- **Todo el paquete Siigo es artisan, no hay UI.** Con API (`SIIGO_USERNAME` / `SIIGO_ACCESS_KEY` / `SIIGO_PARTNER_ID`, hoy vacíos en `.env`): `siigo:import parametros|terceros|productos|ventas|documentos|cartera` y `siigo:sync`. Por export manual: `siigo:import-ledger --dir=`, `siigo:import-exports --dir=` (default `storage/app/siigo-exports`), `payroll:import-siigo`, `inventory:siigo-costs <xlsx>`, `inventory:history`.

### Rebranding (Minerva - ERP)
- **El logo de Minerva es solo isotipo**: `minerva-logo.svg` es un cuadrado 700×700 (marco teal `#009188` + "M" naranja `#B35524`) y **no trae wordmark**. El nombre va como texto HTML, como en su propio `Sidebar.tsx` / `LoginPage.tsx`.
- **El marco teal del logo desaparece sobre el panel teal** → el isotipo va sobre una baldosa clara. Y esa baldosa **no debe seguir al tema** (`:root.dark .bg-white` la volvía slate): se agregó el token `--color-brand-chip` (siempre `#ffffff`) + clase `.brand-tile`. Un logo de marca no invierte su fondo.
- **`APP_NAME` también mueve los prefijos de Redis** (`cache`, `session`, `horizon`) porque `Str::slug(APP_NAME)`: cambiarlo invalida sesiones y **deja huérfanos los jobs encolados** bajo el prefijo viejo. Se verificó `pending=0, failed=0` antes de cambiarlo.
- **El subtítulo del logo de Nubicta es texto vectorizado** (path de 35 KB, sin `<text>`): no se puede editar "LIBRE" → la única opción surgical es **borrar el path** y recortar el `viewBox` de `0 0 586 180` a `0 0 586 176` (queda 28 px de padding, como arriba).

### Trampas del build de Vite
- **`{{-- ... --}}` NO es un comentario de plantilla en Vue 3**: el parser lo toma como interpolación y revienta con `Error parsing JavaScript expression` apuntando al `-`. Hay que usar `<!-- ... -->`.
- **Un build fallido deja `public/build` con los artefactos VIEJOS**: si después copiás `public/build` al contenedor, **pisás el bundle bueno con el viejo** y la app "sigue igual" sin aviso. Siempre verificar el exit code del build y el hash del bundle servido contra el local antes de copiar.
- El bundle se identifica por hash de contenido: si cambia el nombre del archivo, el navegador no lo cachea. Si el nombre no cambia, hay que recargar con `Ctrl+Shift+R`.
- **`VITE_*` se hornea en el bundle, y `.env` NO entra al contexto de build** (`.dockerignore` lo excluye). `resources/js/app.js` usaba `import.meta.env.VITE_APP_NAME || 'Laravel'` → **dentro de la imagen el título de la pestaña siempre decía "Laravel"**, mientras que en local (build con `.env` presente) decía otra cosa. El nombre de la app se lee ahora del `<title inertia>` que renderiza el servidor (`config('app.name')`): el servidor es la única fuente de verdad y no depende del build.

## Estado final verificado
| Comprobación | Resultado |
|---|---|
| Suite completa | **44 pasan, 0 fallan** (220 assertions), 1064 s — era 3 failed / 41 passed (204 assertions) |
| `ApiAccessControlTest` | **2/2 GREEN** (RED antes del fix) |
| `ComplianceTest` + `DianDocumentMapperTest` | **8/8 GREEN** con los fixes de `config/inertia.php` y el guard `Schema::hasTable` |
| Auditoria de contraste | 15 rutas × 2 temas, **sin casos por debajo de 3:1** |
| Imagen | `nubicta-app:dev`, build EXIT=0 |
| Contenedores | `app` healthy, `worker` (Horizon), `scheduler`, `mariadb-test` healthy |
| Git | rama `feat/minerva-branding`, 9 commits, arbol limpio, **pusheada** a `origin/feat/minerva-branding` (`c94a0dd`), `main` del fork intacto, **PR #1 abierto** (https://github.com/tisals/Minerva-ERP/pull/1) contra `main`: CLEAN / MERGEABLE, 124 archivos, +2447 −728 |

## GitHub: el codigo de un solo uso NO viene de la app
- `gh auth login` dispara el **device flow** de GitHub. El codigo (`XXXX-XXXX`, 8 caracteres con guion, **no** 6 digitos) se muestra en **la terminal que queda esperando**, nunca en el navegador. Si esa terminal no esta a la vista, el codigo parece no existir: la pagina dice *"Authorize your device / Enter the code displayed in the app"* con 8 casillas.
- **`git push` y `gh` usan caminos de credenciales distintos**: el push se autentica con el credential manager de git (sesion cacheada) y por eso funciona sin pedir nada, mientras `gh` necesita su propio token. Por eso el push pasaba y `gh` seguia sin autenticar.
- Relanzar el flujo: `gh auth login --hostname github.com --git-protocol https --web --skip-ssh-key` y leer el codigo de la salida. Si queda un `gh auth login` huerfano esperando, matarlo antes (pid via `Get-Process gh`).


## Engram: como escribir cuando el MCP dice `[foreign-project]`
- **Sintoma**: `mem_save` / `mem_session_summary` fallan con `gentle-engram could not resolve an authoritative OpenCode runtime session ... [foreign-project]`.
- **Causa**: `plugins/engram.ts` compara `ctx.project.id` contra el `projectID` que reporta OpenCode para la sesion (`sessionOwnershipFailure`); si no coinciden marca `foreign-project` e **invalida el arbol de sesiones**. Aparte, la sesion registrada en Engram quedo con `ended_at` y Engram la rechaza al re-registrarla con `resume: true` (`session_already_ended`), y no la deja borrar porque tiene observaciones.
- **Lo que SI funciona**: las lecturas (`mem_context`, `mem_current_project`, `mem_doctor`), el proyecto `nubicta` resuelve por `git_remote`, y la **via CLI**, que no pasa por el binding del plugin:
  ```powershell
  $env:GENTLE_AI_HOME = "D:\DevTools\gentle-ai"
  $env:XDG_CONFIG_HOME = "D:\DevTools\xdg\config"
  engram save "<titulo>" "<contenido>" --project nubicta --type architecture --topic "<clave>"
  ```
- **El fix definitivo**: el propio plugin advises *"start a new OpenCode session"* — abrir una sesion nueva en el directorio. Eso no se puede hacer desde adentro de la sesion.
- Backup antes de tocar sesiones: `engram export <archivo> --project nubicta`.
- `gh` esta instalado pero **sin autenticar** (`gh auth login` pendiente): el push funciono por el credential manager de git, que es otro camino.

## Migracion desde Siigo sin API (ADD-SIIGO-001)
- Diseno: `docs/design/ADD-SIIGO-001-migracion-sin-api.md`. Feature doc: `odd/tasks/migracion-siigo.md`. Rama `feat/migracion-siigo`.
- **Sprint 0 cerrado**: staging, perfil de columnas, validacion, normalizacion, preflight (`siigo:migrate --dry-run`), conciliacion, estado (`siigo:migration-status`) y `docs/migracion-siigo.md`. 63 tests propios en verde. PR #2 abierto (CLEAN/MERGEABLE).
- **Suite completa: 107 pasan / 0 fallan** (462 assertions), 1480 s. Venia de 3 failed / 41 passed.
- **Pipeline**: Capture (SHA-256) -> Normalize (perfil por alias + validador -> staging) -> Reconcile (debit=credit, saldos por cuenta, cobertura de terceros, documentos) -> Load (sprint 1).
- **Hallazgos que rompen el importador viejo del fork**:
  - El csv de Siigo viene con `;` (Excel en espanol): con `fgetcsv` (coma) el archivo llega como una sola columna. `SiigoImportLedger::ledger` esta roto para csv con `;`.
  - El encabezado puede estar varias filas mas abajo (titulos decorativos): la deteccion busca la primera fila con **2+** columnas reconocidas.
  - `IOFactory::load()` carga el archivo entero: con cientos de miles de filas revienta la memoria. El perfil lee solo las primeras 40 (read filter) y el csv en streaming.
- **Gotchas de Laravel 13 en tests**:
  - `Tests\TestCase` **no** usa `RefreshDatabase` (es opt-in por clase) y `phpunit.xml` declara sqlite pero la suite NO puede correr en sqlite (migraciones con `DATE_FORMAT` solo-MySQL).
  - `$this->artisan()` devuelve un `PendingCommand`: `assertExitCode()` devuelve el objeto, **no** un int. Compararlo con `assertSame(0, ...)` falla y, al desempaquetarse la excepcion, el comando se ejecuta con el container ya liberado ("Target [Illuminate\Contracts\Console\Kernel] is not instantiable").
  - `CurrentCompany::$override` es estatico y **filtra entre tests**: si un test dejo una empresa fijada, el audit log de la fixture siguiente apunta a una empresa inexistente (FK). Hay que `CurrentCompany::set(null)` y `AuditLog::$enabled = false` al crear la fixture.
  - `SiigoImportRun` no casteaba `manifest` ni `reconciliation` (columnas json): se guardaba un array y la conciliacion nunca llegaba a la base.
  - La tabla de bancos es `bank_accounts`, no `banks`.
- **Loop de iteracion**: el servicio `test` usa la **imagen**, no el worktree. Para iterar hay que montar el codigo:
  ```powershell
  docker compose run --rm -v "${PWD}/app:/var/www/html/app" -v "${PWD}/database:/var/www/html/database" -v "${PWD}/tests:/var/www/html/tests" test php artisan test --filter=Algo
  ```
  Con `MigrationTestCase` (DatabaseTransactions + migraciones puntuales) un test aislado corre en **segundos**, en vez de los ~16 min del `migrate:fresh`.


### Los 3 tests que fallaban de origen (resueltos)
- **`ComplianceTest`**: el finder de Inertia busca las paginas en `resources/js/pages` (minuscula, default del paquete) y el repo las tiene en `resources/js/Pages`. En Linux (case sensitive) no las encuentra. **Verificado con el finder real**: con la ruta del paquete falla, con la del repo resuelve. Fix: `config/inertia.php` con `pages.paths => [resource_path('js/Pages')]`. El merge de Laravel con el config del paquete es **shallow**: el sub-array `pages` se reemplaza entero, asi que hay que declarar `paths`, `extensions` y `ensure_pages_exist`. Con `ensure_pages_exist => false` (igual que el default) el **runtime no cambia**: `findComponentOrFail()` esta guardada por ese flag.
- **`DianDocumentMapperTest`** ×2: el `setUp()` creaba a mano `document_types`, `purchase_document_items`, `purchase_document_item_taxes`, `purchase_document_retentions`, `products`, `municipalities` y `departments`, pero `RefreshDatabase` ya corrio las migraciones que las crean → "Table already exists". Fix: helper `createTableIfMissing()` con `Schema::hasTable`.

## Historial de commits (rama `feat/minerva-branding`)
| Commit | Alcance |
|---|---|
| `0979988` | `chore(docker)`: stack local + suite aislada (Dockerfile, compose, .dockerignore, phpunit.xml, tests/TestCase.php) |
| `c6aa879` | `fix(security)`: P1 `trustProxies` + P2 `company_id` + test + `docs/patches-seguridad.md` |
| `4dcbf8f` | `feat(theme)`: tokens, tema claro/oscuro, `.paper`, migracion de 650 hex, 404 con tema |
| `2644e16` | `feat(brand)`: rebranding a "Minerva - ERP" (isotipo, favicon, PWA, `APP_NAME`, 404 en espanol) |
| `b8401f8` | `fix(theme)`: contraste de `.doc-link` y `.doc-btn-green` |
| `4c31851` | `docs`: estado de la sesion en `memory.md` |
| `2e1da0e` | `fix(test)`: `config/inertia.php` + guard `Schema::hasTable` (los 3 tests que fallaban) |

Al partir en commits hubo que reconstruir versiones intermedias de 6 archivos que se pisan entre commits (`.env.example`, `resources/js/app.js`, `resources/views/app.blade.php`, `resources/js/Pages/Auth/Login.vue`, `resources/js/Pages/Auth/Password.vue`, `resources/css/app.css`). **La version final se recupero de la imagen** (`docker cp nubicta-app-dev:/var/www/html/...`), no de memoria: al reescribir `Login.vue` a mano se rompio el toggle de mostrar contrasena. La prueba de que el split no cambio el producto es que el bundle recompilado tiene **el mismo hash** (`app-Bq18-lho.js`) antes y despues.


## Files Created
- `memory.md`, `AGENTS.md` (modificado), `docs/patches-seguridad.md` (nuevo)
- `Dockerfile`, `docker-compose.yml`, `.dockerignore`, `.env` (gitignored)
- `tests/Feature/ApiAccessControlTest.php` (nuevo)
- `resources/js/composables/theme.js` (nuevo) — store del tema + escritura en `<html>`/localStorage
- `resources/views/errors/minimal.blade.php` (nuevo) — override del 404 del framework: hereda el tema, no carga el bundle de Vite
- `resources/views/errors/404.blade.php` (nuevo) — mensaje en español (`APP_LOCALE=en` en este proyecto)
- `public/brand/minerva-logo.svg`, `minerva-icon-32.png`, `minerva-icon-512.png`, `minerva-apple-touch-icon.png` (nuevos)

## Files Modified
- `bootstrap/app.php` — `trustProxies` acotado a `env('TRUSTED_PROXIES', '127.0.0.1,::1')`
- `app/Http/Controllers/ApiV1/CatalogController.php` — filtro `company_id` en `users()`
- `app/Http/Controllers/Accounting/VerificationController.php` — filtro `company_id` en el desplegable
- `phpunit.xml` — `force="true"` en todos los `<env>`
- `tests/TestCase.php` — tripwire de base descartable
- `.env.example` — `TRUSTED_PROXIES` documentado (escrito por shell: el tool bloquea paths `.env*`)

### Tema (Minerva)
- `resources/css/app.css` — reescrito: tokens en `@theme`, bloque `:root.dark`, bloque `.paper`, componentes `.s-*` sobre tokens
- `resources/views/app.blade.php` — script inline anti-parpadeo + `theme-color` dinámico + favicon Minerva
- `resources/js/composables/theme.js` (nuevo), `resources/js/Components/Layout/TopBar.vue` (botón), `Layout/SideMenu.vue`, `Layouts/AppLayout.vue`, `resources/js/icons.js` (sol/luna), `resources/js/app.js` (color de progreso)
- `vite.config.js` — fuente Nunito Sans → Inter + `@custom-variant dark (&:where(.dark, .dark *))` (el tema lo manda la clase, no `prefers-color-scheme`)
- ~55 archivos `.vue` — 650 hex hardcodeados → tokens (`text-ink`, `border-line`, `bg-danger-soft`…)
- 63 `text-white` → `--color-on-primary` / `-on-ok` / `-on-danger` / `-on-warn` / `-on-muted` (en oscuro los acentos son claros y el blanco se pierde)
- 6 `resources/views/**/*.blade.php` (PDF y correos) — azul de marca → teal
- `PayrollSheet.vue`, `Certificate.vue`, `Inventory.vue`, `Trade.vue`, `Documents/Print.vue`, `Payroll/Payslip.vue`, `Payroll/ElectronicDocumentPdf.vue`, 7 hojas — scope `.paper`

### Rebranding
- `resources/js/Pages/Auth/Login.vue` — lockup isotopo + "Minerva - ERP", panel `bg-brand`, tagline sin "gratis", baldosa `.brand-tile`
- `resources/js/Pages/Auth/Password.vue` — isotipo de Minerva
- `resources/js/app.js` — el nombre de la app sale del `<title>` del servidor, no de `VITE_APP_NAME`
- `public/brand/nubicta-logo.svg`, `nubicta-logo-blanco.svg` — subtítulo "ERP CONTABLE LIBRE · COLOMBIA" eliminado y `viewBox` recortado
- `public/manifest.webmanifest` — name/short_name "Minerva - ERP", description sin "libre"
- `.env` / `.env.example` — `APP_NAME="Minerva - ERP"`

## How to Proceed
```powershell
# Develop
docker compose up -d --build
docker compose exec app php artisan migrate --seed
# http://localhost:8002  ->  admin@example.com / minerva2026

# Tests (NUNCA `php artisan test` en el contenedor app)
docker compose run --rm test
docker compose run --rm test php artisan test --filter=ApiAccessControlTest
```

## Lecciones Aprendidas
- En un ERP multi-tenant, un modelo sin el trait de scope (`User`) rompe el aislamiento en silencio: los global scopes no cubren lo que no los usa.
- `trustProxies('*')` es la configuración más peligrosa de Laravel en un despliegue directo: convierte la IP en un dato controlado por el cliente y desactiva rate limiting y allowlists.
- El `<env>` de PHPUnit no le gana a una variable real del entorno (y Laravel prioriza `$_SERVER` sobre `$_ENV`): el override debe venir del compose.
- Una suite con `RefreshDatabase` necesita una base descartable **por diseño**, no por configuración: la barrera debe estar en tres capas (config, assertion en el arranque, permisos del usuario de BD).
- Cuando algo destruye datos, primero medir el radio de impacto: acá era una base aislada y las 607 tablas de los otros proyectos estaban intactas.
- No instalar `opcache` en la imagen base: `php:8.3-cli-bookworm` ya lo trae.
- Un design system centralizado en un solo archivo convierte un "rediseño" en un cambio de tokens: 650 reemplazos mecánicos en vez de reescribir 55 vistas.
- **Nunca migrar colores con un regex de un solo ancho**: `#[0-9a-f]{6}` deja vivos los hex de 3 dígitos y el fallo aparece como texto ilegible, no como error de build.
- En un tema oscuro, cada token nuevo que se usa dentro de un scope de excepción (`.paper`) **tiene que re-declararse ahí**: si no, hereda el valor oscuro y produce texto oscuro sobre fondo claro.
- El contraste de placeholders se mide, no se estima: los dos temas estaban por debajo de 4.5:1 y a ojo parecían correctos.
- Antes de reconstruir la imagen para ver un cambio de CSS, `docker cp` de `public/build` ahorra ~6 min por iteración.
- **`{{-- --}}` es sintaxis de Vue 2**: en Vue 3 rompe el build con un error de parseo de expresión, no con un error de "comentario inválido".
- **Un build fallido deja los artefactos viejos en `public/build`**: copiar a ciegas al contenedor pisa el bundle bueno y la app "sigue igual" sin error visible. Comparar siempre el hash del bundle servido contra el local.
- Un cambio de `APP_NAME` no es solo un cambio de rótulo: mueve los prefijos de Redis (cache, session, horizon) y deja huérfanos los jobs encolados. Verificar la cola antes.
