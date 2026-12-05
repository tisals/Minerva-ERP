# Migracion desde Siigo sin API

| | |
|---|---|
| **Objetivo** | Migrar PUC, libro contable 2025, documentos y maestros desde Siigo Nube (extraccion manual del portal web) hacia Minerva - ERP, con dry-run y conciliacion bloqueantes antes de escribir |
| **Rama** | `feat/migracion-siigo` (desde `feat/minerva-branding`) |
| **Estrategia de entrega** | `ask-on-risk`: slices de ~400 lineas, PR encadenado sobre el PR #1 |
| **Test runner** | `docker compose run --rm test` (suite sobre `nubicta_test`, jamas la base de trabajo) |
| **Diseno** | `docs/design/ADD-SIIGO-001-migracion-sin-api.md` |

---

## Specs

### S1 - Pipeline de tres etapas
La migracion **nunca** escribe del archivo crudo a las tablas de dominio. El flujo obligatorio es:
`Capture` (inventario + SHA-256) -> `Normalize` (perfil de columnas + adapter + validador, escribe en staging) -> `Reconcile` (conciliacion) -> `Load` (carga al dominio).

**Criterio de aceptacion**: no existe camino de codigo que escriba en `accounts`, `ledger_lines`, `contacts`, `products` o documentos sin pasar por `siigo_staging_records`.

### S2 - Dry-run bloqueante
"**Dry-run + conciliacion obligatoria**" (respuesta del usuario a "Que nivel de garantia queres antes de que se escriba en la base?").

`siigo:migrate --dry-run` normaliza, valida y reporta, y **no escribe una sola fila en el dominio**. `siigo:migrate --apply` solo carga si la conciliacion no tiene diferencias bloqueantes; si las tiene, aborta con codigo de salida distinto de 0.

**Criterio de aceptacion**: un test verifica que tras un `--dry-run` con un archivo valido, las tablas de dominio quedan con el mismo conteo que antes.

### S3 - Conciliacion antes de cargar
La conciliacion calcula, como minimo: debit vs credito del libro, saldos por cuenta, cobertura de terceros (lineas con `contact_id` resuelto), y documentos sin contraparte en el libro y viceversa.

**Criterio de aceptacion**: el reporte de preflight muestra las cuatro cifras, y una diferencia no explicada en debit/credit marca el veredicto `BLOQUEADO`.

### S4 - Formato tolerado por perfil, no por posicion
"El archivo de Siigo cambia" es el riesgo mas probable (riesgo #1 del ADD). El mapeo de columnas se resuelve **por nombre de columna con alias**, se persiste como perfil versionado (archivo + SHA-256 + mapa) y **no** se codifica la posicion.

**Criterio de aceptacion**: un archivo con las mismas columnas en otro orden produce el mismo resultado; una columna desconocida se reporta y detiene el dry-run.

### S5 - Toda fila descartada queda registrada
Cada fila que no entra a la base queda con archivo, numero de fila, motivo y dato crudo.

**Criterio de aceptacion**: 100% de las filas descartadas aparecen en la tabla de rechazos con un motivo de una regla nombrada.

### S6 - Idempotencia
"Quiero **re-correr la migracion** sin duplicar movimientos ni documentos" (HU09).

Cada entidad se identifica por **clave natural** (GUID de Siigo cuando existe; si no, tupla de negocio + fecha) y la carga es *upsert*. El ledger conserva la semantica actual de reemplazo por ventana de fechas.

**Criterio de aceptacion**: correr la carga dos veces sobre el mismo archivo deja el mismo conteo de filas en el dominio.

### S7 - Aislamiento de base
"La migracion **nunca** puede tocar una base de datos real" (R03, AC06).

Los comandos exigen `--company` explicito, verifican el nombre de la base destino y exigen `--allow-target` explicito para escribir en una base que no sea la descartable.

**Criterio de aceptacion**: un test verifica que el comando aborta **antes de escribir** si la base no es la esperada.

### S8 - Reporte de preflight util
El reporte dice, por archivo: filas leidas, aceptadas, rechazadas y por que motivo; mas el total de debit/credit, los saldos por cuenta, la cobertura de terceros y el veredicto (`OK PARA CARGAR` / `BLOQUEADO`).

**Criterio de aceptacion**: el comando imprime el reporte completo y devuelve exit code 0 en `--dry-run` con archivo valido.

### S9 - Estado de la migracion
"Quiero un **estado de la migracion** que diga que hay cargado, que falta y que discrepancias hay" (HU10).

`siigo:migration-status` muestra, por entidad: cuantos archivos se detectaron, cuantos se cargaron, cuantas filas hay en el dominio y que falta.

**Criterio de aceptacion**: el comando responde sin escribir nada y lista los archivos esperados que no estan en el directorio.

### S10 - Guia de extraccion desde Siigo
"Una **guia de que archivos exportar y de donde**" (HU01).

`docs/migracion-siigo.md` documenta: que archivo.exportar, de que menu del portal de Siigo, en que formato, con que nombre en el directorio de entrada, y que columnas se esperan.

**Criterio de aceptacion**: el documento lista los 11 archivos que espera `siigo:import-exports` mas el libro auxiliar y los saldos 2024, con su origen y su formato.

### S11 - Rendimiento acotado
Leer en streaming, escribir en lotes de 1000-2000 con transaccion por lote.

**Criterio de aceptacion**: un lote de 200.000 filas sinteticas se procesa sin agotar memoria y sin una transaccion por fila.

### S12 - No cambiar la logica de negocio
No se toca `FinanceReports`, `AccountResolver`, `JournalRegistrar` ni las reglas contables, tributarias o de inventario.

**Criterio de aceptacion**: `git diff` del sprint no toca `app/Services/Accounting/` ni `app/Services/Documents/`.

---

## Contrato de API (fuente de verdad para el trabajo delegado)

Todas las clases viven en `app/Services/SiigoMigration/`. Los `Model` de Eloquent (tablas `siigo_import_profiles`, `siigo_staging_records`) los provee el padre (T1/T2).

```php
namespace App\Services\SiigoMigration\Profile;

/** Columnas canonicas de una entidad + alias aceptados para cada una. */
final class EntitySpec
{
    public function __construct(
        public readonly string $entity,                 // 'ledger'
        public readonly array $columns,                  // canonico => ['type'=>..., 'required'=>bool, 'aliases'=>[...]]
    ) {}

    public static function ledger(): self;              // atajo al spec del libro auxiliar
    public function canonicalColumns(): array;          // lista de nombres canonicos
    public function aliasesFor(string $canonical): array;
}

final class ColumnProfile            // value object
{
    public readonly int $headerRow;      // indice (1-based) de la fila de encabezado
    public readonly array $map;          // indice_hoja => nombre_canonico
    public readonly array $unmapped;     // encabezados de hoja que no se reconocieron
    public readonly array $missing;      // canonicos requeridos que no aparecieron
    public function isUsable(): bool;    // !missing
}

final class SiigoColumnProfile
{
    /** Detecta la fila de encabezado y mapea columnas por alias. */
    public function detect(string $path, EntitySpec $spec): ColumnProfile;
}

namespace App\Services\SiigoMigration\Capture;

final class CapturedFile { public readonly string $path; public readonly string $name; public readonly string $sha256; public readonly int $bytes; }

final class SiigoCapture
{
    public function __construct(private string $dir) {}
    /** @return CapturedFile[] ordenado por nombre */
    public function scan(): array;
    public function sha256(string $path): string;
}

namespace App\Services\SiigoMigration\Validate;

final class Rule
{
    public static function required(): self;
    public static function date(string $format = 'd-m-Y'): self;
    public static function decimal(): self;
    public static function maxLength(int $n): self;
    public static function oneOf(array $values): self;
    /** null = ok; string = motivo del rechazo (snake_case, sin acentos) */
    public function check(mixed $value): ?string;
    public function name(): string;
}

final class SiigoRowValidator
{
    public function __construct(private EntitySpec $spec) {}
    /** @return array<int, array{field:string, rule:string, message:string}> vacio = ok */
    public function validate(array $normalized): array;
}

namespace App\Services\SiigoMigration\Normalize;

final class CanonicalRecord
{
    public function __construct(
        public readonly array $data,          // canonico => valor (null si falto y no era requerido)
        public readonly ?string $naturalKey,  // clave natural para el upsert, null si no se pudo construir
        public readonly array $errors = [],   // [{field, rule, message}]
    ) {}
    public function isValid(): bool;
}

interface SiigoNormalizer
{
    /** @return CanonicalRecord */
    public function normalize(array $raw, ColumnProfile $profile): CanonicalRecord;
}

final class TabularNormalizer implements SiigoNormalizer
{
    public function __construct(private EntitySpec $spec, private SiigoRowValidator $validator) {}
}

namespace App\Services\SiigoMigration\Staging;   // lo hace el padre (T8)

final class SiigoStaging
{
    public function pushAccepted(int $companyId, ?int $runId, string $entity, string $sourceFile, int $sourceRow, CanonicalRecord $record): void;
    public function pushRejected(int $companyId, ?int $runId, string $entity, string $sourceFile, int $sourceRow, array $raw, array $errors): void;
    public function countAccepted(int $companyId, string $entity): int;
    public function countRejected(int $companyId, string $entity): int;
}
```

**Convenciones obligatorias**
- Namespaces `App\Services\SiigoMigration\<Carpeta>`.
- Mensajes de rechazo en espanol **sin acentos** y en `snake_case` (`fecha_invalida`, `campo_requerido`, `codigo_no_numerico`, `valor_no_numerico`).
- Fechas en `d-m-Y` (formato del export de Siigo) internamente; se normalizan a `Y-m-d` al escribir en staging.
- Nada de acentos en los nombres de clase, metodo, archivo ni columna.
- Sin vendor nuevo (R04).

### Comandos de trabajo (obligatorios para todos)

El servicio `test` usa la **imagen**, no el worktree: sin montar, los archivos nuevos no existen en el contenedor. Para iterar hay que montar el codigo:

```powershell
docker compose run --rm `
  -v "${PWD}/app:/var/www/html/app" `
  -v "${PWD}/database:/var/www/html/database" `
  -v "${PWD}/tests:/var/www/html/tests" `
  -v "${PWD}/resources:/var/www/html/resources" `
  test php artisan test --filter=NombreDelTest
```

- **Los tests de migracion extienden `Tests\Feature\SiigoMigration\MigrationTestCase`** (ya creado): usa `DatabaseTransactions` y asegura el esquema de staging con migraciones puntuales, asi que **no paga** el `migrate:fresh` de ~16 min. Un test aislado corre en segundos.
- Los tests que no tocan la base pueden extender `Tests\TestCase` directamente.
- Para la suite completa (la que vale como evidencia): `docker compose run --rm test` **sin** montajes, contra la imagen.
- Test-first: ver **RED** antes de implementar, **GREEN** despues. El RED se observa con el comando de arriba.

### Reparto de superficies (sin solapamiento)

| Unidad | Archivos | Worker |
|--------|----------|--------|
| A | `app/Services/SiigoMigration/Capture/**`, `app/Services/SiigoMigration/Profile/SiigoColumnProfile.php`, `app/Services/SiigoMigration/Profile/ColumnProfile.php` + sus tests | delegado |
| B | `app/Services/SiigoMigration/Validate/**`, `app/Services/SiigoMigration/Normalize/**` + sus tests | delegado |
| padre | `app/Services/SiigoMigration/Staging/**`, `Report/**`, `app/Console/Commands/SiigoMigrate.php`, `SiigoMigrationStatus.php`, `docs/migracion-siigo.md`, test de contrato end-to-end | inline |

Los workers **no tocan** migraciones, modelos, `Staging`, `Report` ni comandos: son del padre.

---

## Tasks

| ID | Task | Specs | Ruta | Commit | Estado |
|----|------|-------|------|--------|--------|
| T1 | Migraciones: `siigo_import_profiles`, `siigo_staging_records`, extension de `siigo_import_runs`, columnas de trazabilidad en `ledger_lines` | S1 S4 S5 S6 | inline | `5e8f565` | hecho |
| T2 | Modelos `SiigoImportProfile` y `SiigoStagingRecord` | S1 S4 S5 | inline | `5e8f565` | hecho |
| T3 | Contrato: `EntitySpec` + `ColumnAliases` (columnas canonicas, alias y reglas por entidad) | S4 S5 | inline | `5e8f565` | hecho |
| T4 | Test de contrato end-to-end (RED) del dry-run | S1 S2 S3 S8 | inline | `144feca` | hecho |
| T5 | `SiigoCapture`: inventario de archivos + SHA-256 + deteccion de duplicados | S1 S4 | delegado | `ae997ab` | hecho |
| T6 | `SiigoColumnProfile`: deteccion de fila de encabezado + mapeo por alias + persistencia del perfil | S4 | delegado | `ae997ab` | hecho |
| T7 | `SiigoRowValidator` + `Rule`: reglas declarativas y motivo de rechazo | S5 | delegado | `ae997ab` | hecho |
| T8 | `SiigoStaging`: escritura de registros canonicos y rechazos | S1 S5 | inline | `144feca` | hecho |
| T9 | `SiigoNormalizer` (contrato) + `TabularNormalizer`: archivo tabular -> registros canonicos | S4 | delegado | `ae997ab` | hecho |
| T10 | `SiigoMigrationReport`: render de preflight, errores y estado | S3 S8 | inline | `144feca` | hecho |
| T11 | `siigo:migrate` (dry-run y apply) con guard de base | S2 S3 S7 | inline | `144feca` | hecho (apply llega en el Sprint 1) |
| T12 | `siigo:migration-status` | S9 | inline | `144feca` | hecho |
| T13 | `docs/migracion-siigo.md` | S10 | inline | `144feca` | hecho |
| T14 | Suite de tests del sprint + verificacion de que la suite completa sigue en verde | todas | inline | `ae997ab` `99951ea` `0968bf5` | hecho |

**Pendiente del Sprint 0**: el comando `siigo:migrate` todavia no carga al dominio (eso es el Sprint 1). El Sprint 0 cierra con el preflight, la conciliacion y el estado.


---

## Log

### L1 - 2026-12-04 - Peticion original (verbatim)

> "vale ahora necesito bajar de siigo sin API y cargar a minerva ERP, planifiezmos este feature, para cargar cuentas, y movimientos de 2025"

### L2 - 2026-12-04 - Respuestas del usuario al intake (verbatim)

> "Contabilidad + documentos + maestros (Recomendado)"

> "Saldos iniciales al 31-12-2024 (Recomendado)"

> "Todavia no los he bajado"

> "Dry-run + conciliacion obligatoria (Recomendado)"

### L3 - 2026-12-04 - Alcance del Sprint 0 (verbatim)

> "si arranca"

Decision: se arranca por el **Sprint 0** (fundamentos). Los Sprints 1-4 quedan planificados en el ADD y se arrancan cuando existan los archivos reales de Siigo (OQ-01, OQ-02 son bloqueantes para el Sprint 1).

### L4 - 2026-12-04 - Analisis del codigo existente

- `siigo:import-ledger` (Excel y CSV) asume **posiciones fijas de columna**, no detecta encabezado y salta filas invalidas en silencio (`SiigoImportLedger::ledgerExcel` linea 103).
- `siigo:import-exports` espera 11 archivos: `config_cargos.json`, `bancos_saldos.xlsx`, `nomina_empleados.xlsx`, `nomina_nominas.json`, `nomina_documentos.json`, `nomina_documentos_api.json`, `dian_resoluciones.json`, `radian_eventos.json`, `costeo_mensual.json`, `compras_documento_soporte.json`, `compras_nota_debito_nota_de_ajuste.json`. Los JSON son **posicionales** o semiestructurados, extraidos del portal web (`source: 'siigo-web'`, `siigo_guid`).
- El libro auxiliar importa **solo** `ledger_lines`: no crea documentos (PA06) y deja `contact_id` null si el tercero no existe (PA05).
- `FinanceReports` lee de `ledger_lines`: con el libro cargado, los balances funcionan (es la prueba de S3).
- `PucLoader` carga `database/data/puc.json` (1118 cuentas) con `updateOrCreate` por `(company_id, code)`; no borra cuentas ausentes del JSON.
- `OpeningBalances` postea contra el CC-999 y ya acepta Excel.
- `SiigoImportRun` y `SiigoImportError` existen pero solo los usan los importadores por API.
- `DeriveAccounts` deduce del libro las cuentas de inventario y formas de pago.

### L5 - 2026-12-04 - Los dos workers swaggeron el limite de tokens del plan

Los dos workersEZ (delegados para A y B) cortaron con "The Token Plan usage limit has been reached" a mitad de la iteracion. Su codigo quedo en disco y el padre termino lo que faltaba.

Lo que quedo a medio hacer y se termino a mano:
- El test de "orden de columnas" invertia el mapa con `array_reverse($mapa, true)`, que **preserva las claves**: no reordenaba nada y el test fallaba. El mapa correcto se arma con `array_combine(range(0, n-1), array_reverse(array_values($mapa)))`. (`array_flip` tampoco sirve: devuelve canonico=>indice, la direccion contraria.)
- El preflight normalizaba **todas** las filas del archivo, incluyendo el titulo decorativo y la fila de encabezado. Ahora se saltean las filas previas al encabezado y el numero de fila registrado es el del archivo original.
- `SiigoImportRun` no casteaba `manifest` ni `reconciliation`: se guardaba un array en una columna json y la conciliacion nunca llegaba a la base.
- `SiigoMigrationStatus` contaba filas de `banks`, que no existe (es `bank_accounts`).
- El test de contrato hacia `assertSame(0, $exit)` sobre el `PendingCommand` que devuelve `assertExitCode()`: es un objeto, no un int. La asercion fallaba y, al desempaquetarse la excepcion, el comando se ejecutaba con el container ya liberado ("Target [Illuminate\Contracts\Console\Kernel] is not instantiable").

### L6 - 2026-12-04 - Hallazgos que cambian el diseno

- **Excel en espanol exporta csv con `;`, no con `,`.** Con el `fgetcsv` de siempre el archivo llega como una sola columna y no se puede mapear nada: **esto tambien rompe el importador csv que ya traia el fork** (`SiigoImportLedger::ledger`). Se agrego `SiigoMigration\Support\Csv`, que detecta el delimitador leyendo las primeras 10 lineas (la primera es un titulo sin separadores) y lee en streaming.
- **El encabezado del archivo puede estar varias filas mas abajo**: Siigo mete titulos decorativos antes. La deteccion busca la primera fila con **2+ columnas reconocidas** (con una sola no hay evidencia: los titulos tambien traen texto).
- **El perfil no puede cargar el archivo entero**: el libro de un ano puede tener cientos de miles de filas. La deteccion lee solo las primeras 40 (con un read filter de PhpSpreadsheet) y el csv en streaming.

