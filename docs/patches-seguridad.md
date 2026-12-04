# Parches de seguridad aplicados (fork Minerva-ERP)

Este repositorio es un **fork** de `bvr218/nubicta`. Los cambios de código que
tocan el proyecto original se listan aca como parches separados, cada uno con su
motivo, su verificación y como revertirlo. La idea es que cualquiera pueda:
auditar qué se cambió, subirlo como PR al upstream, o descartarlo sin perder
contexto.

Los cambios de **infraestructura** (Docker, base de pruebas) no son upstream:
viven solo en el fork y estan en la ultima seccion.

Estado: 2 parches de codigo upstream + 1 de infraestructura.

---

## P1 - Proxies de confianza acotados (severidad ALTA)

**Archivo:** `bootstrap/app.php` · **Campo:** `TRUSTED_PROXIES` (nuevo en `.env.example`)

### Que cambia

```php
// antes
$middleware->trustProxies(at: '*');

// despues
$middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1,::1'));
```

### Por que

Con `'*'` Laravel acepta `X-Forwarded-For` de **cualquier** origen, asi que
`$request->ip()` deja de ser la IP real del cliente y pasa a ser la que el
cliente declare. Eso desactiva de un solo golpe cuatro defensas:

| Control | Donde | Efecto del '*' |
|---|---|---|
| Limite de intentos del login (5) | `app/Http/Controllers/Auth/LoginController.php:30` (clave `email\|ip`) | Rotando el header se reinicia el cubo: fuerza bruta ilimitada |
| Lista de IPs permitidas de la API | `app/Http/Middleware/AuthenticateApiToken.php:29` | Bypass total del filtro |
| Throttle de la API (120/min) | `routes/api.php:18` | Se evade cambiando la IP |
| Throttle del enlace publico (60/min) | `routes/web.php:30` | Igual |

### Como queda

Se confian solo los proxies declarados. El default `127.0.0.1,::1` sirve para
el despliegue documentado en `deploy/after_deploy.sh` (Nginx y PHP-FPM en el
mismo host) y es inofensivo cuando la app se expone directo, porque en ese
caso el REMOTE_ADDR nunca es loopback.

`TRUSTED_PROXIES` acepta una lista separada por comas (soporta CIDR). **Vacio**
= no confiar en ninguno. **`*`** = el comportamiento inseguro de antes.

### Verificacion

`tests/Feature/ApiAccessControlTest::test_la_ip_del_cliente_no_se_puede_falsar_con_x_forwarded_for`
manda `X-Forwarded-For: 9.9.9.9` desde un `REMOTE_ADDR` no confiable y verifica
que la IP registrada sea la real.

### Revertir

```bash
git checkout upstream/main -- bootstrap/app.php .env.example
```

---

## P2 - Directorio de usuarios aislado por empresa (severidad ALTA)

**Archivo:** `app/Http/Controllers/ApiV1/CatalogController.php` y
`app/Http/Controllers/Accounting/VerificationController.php`

### Que cambia

```php
// antes (CatalogController::users)
User::query()->where('active', true)->orderBy('name')->get()

// despues
User::query()->where('company_id', CurrentCompany::id())->where('active', true)->orderBy('name')->get()
```

En `VerificationController` el mismo filtro se aplica al desplegable "Creado por".

### Por que

`app/Models/User.php` **no** usa el trait `App\Models\Concerns\BelongsToCompany`
(96 modelos lo usan; `User` no). Sin ese scope global no hay filtro de empresa
automatico, asi que:

- `GET /api/v1/usuarios` devolvia nombre, **identificacion** y **correo** de los
  usuarios de **todas** las empresas de la instalacion. El middleware de API
  fija `CurrentCompany::set($row->company_id)`, pero sin scope ese valor no
  filtra nada.
- El desplegable "Creado por" de Contabilidad listaba usuarios de todas las
  empresas a cualquier usuario autenticado.

### Por que no se agrega el trait a `User`

`BelongsToCompany` aplica el filtro con `CurrentCompany::id()`, que sale de
`Auth::user()?->company_id`. Durante el login no hay usuario autenticado: el
scope no filtraria nada y la autenticacion se romperia. Ademas el scope **falla
abierto** (ver "Hallazgos documentados sin cambiar"). Por eso el filtro va
explicito en los dos puntos donde se consulta `User`.

### Verificacion

`tests/Feature/ApiAccessControlTest::test_el_directorio_de_usuarios_solo_expone_la_empresa_de_la_llave`
crea dos empresas con un usuario cada una y comprueba que la API de la llave
de la empresa A no devuelve los usuarios de la empresa B.

### Revertir

```bash
git checkout upstream/main -- app/Http/Controllers/ApiV1/CatalogController.php \
                             app/Http/Controllers/Accounting/VerificationController.php
```

---

## P3 - La suite no puede tocar una base real (severidad ALTA, infraestructura)

Este no es un parche upstream: es infraestructura del fork. Nacio de un
incidente: la suite corrio `migrate:fresh` contra `nubicta_dev` y la dejo vacia.

**Causa raiz:** `phpunit.xml` declaraba `DB_CONNECTION=sqlite`, pero un `<env>`
de PHPUnit **no** reemplaza una variable de entorno que ya existe salvo que
lleve `force="true"`. El `env_file` del compose inyecta `DB_CONNECTION=mysql`
real, y Laravel prioriza `$_SERVER` sobre `$_ENV`, asi que la suite terminaba
con la base de trabajo.

**Las tres capas:**

1. **`phpunit.xml`** - todos los `<env>` llevan `force="true"`.
2. **`tests/TestCase.php`** - tripwire: antes de migrar, falla si la base no es
   descartable (sqlite `:memory:` o un MySQL cuyo nombre termine en `_test`).
3. **`docker-compose.yml`** - servicios `mariadb-test` y `test` (perfil `test`):
   base propia, efimera, con un usuario que **solo** tiene permisos sobre
   `nubicta_test`. Aunque se salte el tripwire, la base de trabajo no esta
   al alcance del usuario de pruebas.

**Suite de pruebas:**

```bash
docker compose run --rm test                                        # toda la suite
docker compose run --rm test php artisan test --filter=ApiAccessControlTest
```

Ojo: la suite **no puede** correr en sqlite porque hay migraciones con SQL
solo-MySQL (`DATE_FORMAT` en `2026_10_21_100007_add_electronic_payroll_fields.php`).
Por eso usa MySQL, pero una base propia.

**Revertir:** `git checkout upstream/main -- phpunit.xml tests/TestCase.php` y
sacar del compose los servicios `mariadb-test` y `test`.

---

## Hallazgos documentados sin cambiar

Se detectaron y se dejan escritos a proposito: tocarlos seria un cambio de
alcance grande en un repo externo, con mas riesgo que beneficio.

| # | Severidad | Hallazgo | Por que no se cambio |
|---|---|---|---|
| 1 | MEDIA | `BelongsToCompany` **falla abierto**: `if ($companyId !== null)` -> sin empresa activa no filtra nada (96 modelos afectados) | Cambiarlo rompe el login (no hay `Auth::user()` todavia) y los comandos de consola. Necesita un diseno aparte: fallar cerrado por defecto y abrir explicitamente en consola. |
| 2 | MEDIA | `AuditLog` no usa el trait; hoy `AuditController.php:16` filtra por `company_id` a mano | Compensado hoy, pero cualquier consulta nueva a `AuditLog` sin ese filtro filtra la auditoria de otras empresas (nombres, IPs, valores old/new). |
| 3 | MEDIA | Adjuntos sin allowlist de tipo (`DocumentController.php:219`: solo `file` + `max:10240`) | No es explotable: se guardan en disco privado (`storage/app/private`) y se sirven con `Storage::download()`, que fuerza `Content-Disposition: attachment`. No hay XSS almacenado ni ejecucion. Una allowlist podria cortar un flujo legitimo (el usuario adjunta .p12, .doc, .xlsx). |
| 4 | MEDIA | 21 modelos con `company_id` sin el trait (hijos: `SalesDocumentItem`, `PurchaseDocumentItem`, `ReceiptItem`, `JournalLine`, `WarehouseStock`, `ProductPrice`...) | Se llegan por relaciones desde el padre, que si tiene scope. El riesgo es latente: una consulta directa a uno de ellos sin `company_id` filtraria entre empresas. |
| 5 | BAJA | DNS rebinding en webhooks: `Webhooks::safeUrl()` valida al registrar y `DeliverWebhook.php:50` revalida al enviar, pero la resolucion DNS ocurre dos veces | La ventana es pequena y el resto del control es correcto (solo https, rechaza redes privadas, `allow_redirects: false`, firma HMAC-SHA256). |
| 6 | BAJA | `$guarded = []` en `Attachment`, `AuditLog`, `Department`, `Municipality` | Hoy ninguno toma entrada cruda del request. El patron es fragil, pero cambiarlo es refactor. |
| 7 | BAJA | `APP_DEBUG=true` filtra stack traces con `APP_KEY` y `DB_PASSWORD` | Es el `.env` local de pruebas. Debe ser `false` en cualquier despliegue reachable. |

### Lo que se verifico que ya esta bien

- Sin `{!!` en las vistas Blade: no hay XSS por salida sin escapar.
- Todo el SQL crudo de `app/Reports/ReportRegistry.php` usa bindings `?`.
- Los tokens de API se guardan como hash SHA-256, no en claro
  (`AuthenticateApiToken.php:20`).
- Los campos DIAN sensibles usan el cast `encrypted`: `technical_key`,
  `software_pin`, `payroll_software_pin`, `support_software_pin`,
  `certificate_password`.
- El restablecimiento de contrasena usa el facade `Password` (throttled, tokens
  hasheados) y `throttle:5,1`.
- `proc_open` del certificado DIAN usa la forma de array (sin shell) y valida
  `is_executable`.
- Los webhooks se firman con HMAC-SHA256 y no siguen redirecciones.
- Las rutas de la aplicacion van bajo `auth` y con `can:` por modulo.
- `UserController::store` fuerza `company_id` y `validated()` no lo incluye, asi
  que no hay escalamiento de tenant por mass assignment.

---

## Fallos de test preexistentes (no causedos por estos parches)

En la rama original, con la suite completa contra MySQL:

| Test | Causa |
|---|---|
| `ComplianceTest > compliance page renders for accountants` | El finder de paginas de Inertia no resuelve `Accounting/Compliance` (`config/inertia.testing.ensure_pages_exist`). El `.vue` esta en el repo. |
| `DianDocumentMapperTest` (2 tests) | Son tests Unit que crean tablas (`document_types`) sin `RefreshDatabase`: chocan con el esquema que ya creo la suite Feature. Falla por orden de ejecucion. |

Los dos tests de `DianDocumentMapperTest` pasan si se corren solos (sin la suite
Feature que ya creo el esquema). El de `ComplianceTest` falla siempre, por el
finder de Inertia. Ninguno toca lo que estos parches cambian.
