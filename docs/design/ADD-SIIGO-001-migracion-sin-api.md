# ADD-SIIGO-001-migracion-sin-api

| Field | Value |
|-------|-------|
| **Status** | Draft |
| **Date** | 2026-12-04 |
| **Author** | equipo Minerva-ERP |
| **Method** | ADD (Attribute-Driven Design) + Utility Tree + vistas 4+1 |
| **Related** | `docs/patches-seguridad.md`, `AGENTS.md`, `memory.md` |
| **Scope** | Migracion desde Siigo Nube **sin API** (extraccion manual del portal web) hacia Minerva - ERP: PUC, libro contable 2025, documentos y maestros, con saldos iniciales al 31-12-2024 |

---

## 1. Drivers categorizados

### 1.1 Constraints (R)

| ID | Constraint | Source |
|----|-----------|--------|
| **R01** | No hay API de Siigo disponible (sin `SIIGO_USERNAME`/`SIIGO_ACCESS_KEY` de partner). Los datos salen de exportaciones manuales del portal web de Siigo. | usuario |
| **R02** | Es un fork de un proyecto externo (`bvr218/nubicta`). Los cambios se hacen quirurgicos, se documentan parche por parche y se pueden revertir. | AGENTS.md |
| **R03** | La migracion **nunca** puede tocar una base de datos real: los comandos de importacion se prueban contra la base descartable `nubicta_test`. | `docs/patches-seguridad.md` (P3) |
| **R04** | No se introduce un vendor nuevo: se reutiliza Laravel 13, MariaDB, PhpSpreadsheet y el horizonte de comandos ya existente. | costo / complejidad |
| **R05** | No se cambia la logica de negocio de contabilidad, ventas, compras ni nomina. La migracion alimenta datos; las reglas del ERP siguen siendo las del ERP. | usuario |
| **R06** | La razon social, NIT, DIAN y la tributacion siguen siendo los de la empresa registrada: la migracion no reescribe identidad fiscal. | R02 + alcance |
| **R07** | El PUC es el de Siigo (formatoPUC 1280). `database/data/puc.json` (1118 cuentas) es la referencia y ya se carga con `siigo:import puc`. | codigo existente |

### 1.2 Architectural Concerns (PA)

| ID | Concern | Justification |
|----|---------|---------------|
| **PA01** | Los archivos de origen tienen formato **semiestructurado y posicional** (CSV y JSON con arrays), y en parte se extrajeron a mano del portal de Siigo (`source: 'siigo-web'`, `siigo_guid`). | el autor original los copio de respuestas de red; no hay exportador oficial con contrato estable |
| **PA02** | Los importadores actuales asumen **posiciones fijas de columna** y no detectan encabezado: si el archivo de Siigo cambia una columna, las filas se saltan en silencio. | `SiigoImportLedger::ledgerExcel()` y `ledger()` |
| **PA03** | No hay forma de saber, antes de escribir, **cuanto entro y que se salteo**. El `SiigoImportRun` existe pero solo lo usan los importadores por API. | `app/Models/SiigoImportRun.php` |
| **PA04** | Cargar dos veces duplica movimientos: la idempotencia hoy depende de la fecha del archivo (ventana de reemplazo) y no de una clave natural. | `SiigoImportLedger::ledgerExcel()` borra por rango de fechas |
| **PA05** | El libro auxiliar se importa **sin contactos**: `contact_id` queda null si el tercero no existia, y el auxiliar por tercero no agrupa. | `SiigoImportLedger` linea 74 |
| **PA06** | El libro auxiliar solo crea `ledger_lines`: **no crea documentos**. Ventas, compras, cartera e impuestos de 2025 quedarian vacios aunque el balance cuadre. | `SiigoImportLedger` inserta solo en `ledger_lines` |
| **PA07** | Un importador que escribe directo en las tablas de dominio hace que cada cambio de formato sea un cambio de codigo y que "quedo bien?" no sea verificable. | consecuencia de PA01+PA02 |

### 1.3 Purpose (PR)

| ID | Purpose |
|----|---------|
| **PR01** | Que la empresa pueda **bajar de Siigo** y operar en Minerva - ERP con su contabilidad de 2025 intacta: balances que coinciden con Siigo, cartera e impuestos con los documentos reales, y sin depender de una API que no tenemos. |
| **PR02** | Dejar la migracion **repetible y auditable**: se puede correr, ver el resultado, corregir el formato y volver a correr sin duplicar ni pisar la base real. |
| **PR03** | Dejar documentado **que exportar de Siigo y como**, para que la extraccion sea reproducible por otra persona y no dependa de que el autor original supiera el formato. |

### 1.4 Functional - Historias de Usuario (HU)

| ID | HU |
|----|----|
| **HU01** | Como contador que migra desde Siigo, quiero una **guia de que archivos exportar y de donde** para no perder tiempo descubriendo el formato a los golpes. |
| **HU02** | Como contador, quiero un **analisis previo (dry-run)** que me diga cuantas lineas/documentos entran, cuales se saltan y por que, **antes** de que se escriba algo. |
| **HU03** | Como contador, quiero una **conciliacion** que compare mis saldos por cuenta contra los de Siigo y me avise de las diferencias. |
| **HU04** | Como contador, quiero **cargar el PUC** de Siigo con la estructura de cuentas (nivel, naturaleza, padre) para que el plan de cuentas exista completo antes de los movimientos. |
| **HU05** | Como contador, quiero **cargar el libro auxiliar de 2025** y que los balances del 2025 coincidan con los de Siigo. |
| **HU06** | Como contador, quiero **cargar los saldos finales de 2024** como saldos iniciales para que el acumulado a 2025 cuadre. |
| **HU07** | Como contador, quiero **cargar terceros, productos, bancos, empleados, activos fijos y costos de inventario** para que el ERP tenga los maestros con los que operar. |
| **HU08** | Como contador, quiero **cargar facturas de venta y compra, soportes, notas de debito y RADIAN** para que cartera, impuestos y saldos tengan los documentos que los respaldan. |
| **HU09** | Como contador, quiero **re-correr la migracion** sin duplicar movimientos ni documentos. |
| **HU10** | Como administrador, quiero un **estado de la migracion** que diga que hay cargado, que falta y que discrepancies hay. |

### 1.5 Quality Attribute Scenarios (formato QAW)

| ID | Attribute | Imp. | Pri. | Stimulus | Source | Artifact | Environment | Response | Response Measure |
|----|----------|------|------|----------|--------|----------|-------------|----------|------------------|
| **AC01** | Correctitud | H | H | El contador corre la migracion con el libro de 2025 | `siigo:migrate --dry-run` | Reporte de preflight | Docker local, base `nubicta_dev` | Reporte con debit=credit, lineas por archivo, saldos por cuenta y diferencias contra Siigo | **0 diferencias** de debit/credit; diferencias por cuenta **reportadas y explicadas**, nunca silenciosas |
| **AC02** | Trazabilidad | H | H | Se carga un archivo con filas mal formadas | `siigo:migrate` | `siigo_import_runs` + `siigo_import_errors` | Docker local | Cada fila rechazada queda con archivo, numero de fila, motivo y dato crudo | **100%** de las filas descartadas quedan registradas con motivo |
| **AC03** | Idempotencia | H | H | Se corre la migracion dos veces | `siigo:migrate` | Tablas de dominio | Docker local | La segunda corrida deja el mismo numero de registros | Conteo de filas **identico** entre corrida 1 y corrida 2 |
| **AC04** | Tolerancia a formato | H | M | Siigo cambia el encabezado del Excel | `siigo:migrate` | Perfil de columnas | Docker local | El perfil se detecta por nombre de columna (con alias), no por posicion; los cambios de formato son configuracion | Migracion **sin cambios de codigo** ante un cambio de encabezado |
| **AC05** | Rendimiento | M | H | Libro auxiliar con 200.000 lineas | `siigo:migrate` | Lotes de 1000-2000 filas | Docker Desktop, MariaDB compartido | Insercion por lotes, sin una transaccion por fila | Carga de 200k lineas en **< 5 min**; memoria del proceso acotada (streaming, no array completo) |
| **AC06** | Seguridad / Aislamiento | H | H | Alguien corre la migracion por error contra la base de trabajo | cualquier comando de migracion | Guard de base | Docker local | El comando **aborta** si la base no es la descartable o no es una base explicita de migracion | **0 escrituras** sobre `nubicta_dev` sin `--allow-target` explicito |
| **AC07** | Usabilidad | M | M | El contador nunca hizo esta migracion | `siigo:migration-status` + guia | Consola + documento | Docker local | Un comando dice que archivos faltan, que hay cargado y que falta | El contador completa la migracion **siguiendo la guia, sin soporte** |

### 1.6 Derived Constraints (de drivers)

- **DR-1** (de AC01+AC04): la escritura en tablas de dominio solo puede ocurrir **despues** de una etapa de staging que ya normalizo y valido. No hay atajo "del archivo a la base".
- **DR-2** (de AC02): toda fila que no entra a la base queda en una tabla de rechazos consultable, con el motivo.
- **DR-3** (de AC03): cada entidad se identifica por **clave natural** (GUID de Siigo cuando existe; si no, tupla de negocio + fecha) y la carga es *upsert*.
- **DR-4** (de AC04): el mapeo de columnas se persiste como **perfil versionado** (archivo + hash + mapa), no se codifica.
- **DR-5** (de AC05): la lectura de archivos es en **streaming** y la escritura en **lotes**, con transaccion por lote, nunca por archivo completo.
- **DR-6** (de AC06): los comandos de migracion exigen `--company` explicito y verifican el prefijo de la base.

---

## 2. Objetivo del ADD

**Migrar la contabilidad, los documentos y los maestros de Siigo Nube a Minerva - ERP mediante extraccion manual, con preflight y conciliacion obligatorios antes de escribir, de forma repetible e idempotente.**

### 2.1 Top 3 drivers H-H / H-M

1. **AC01 Correctitud (H, H)** - la migracion tiene que cuadrar con Siigo; de lo contrario no sirve para nada.
2. **AC03 Idempotencia (H, H)** - se va a correr mas de una vez; duplicar movimientos es el peor fallo posible.
3. **HU01 + AC04 Tolerancia a formato / guia de exportacion (H, M)** - el formato de origen no esta garantizado y todavia no se descargaron los archivos.

---

## 3. Elementos a refinar

| Componente | Estado actual | Accion en la iteracion | Por que |
|-----------|----------------|------------------------|---------|
| `app/Console/Commands/SiigoImportLedger.php` | Lee CSV y Excel por **posiciones fijas**, sin encabezado, sin dry-run, sin reporte; crea cuentas al vuelo | **Reescribir** para consumir el pipeline (staging + lote + reporte). Se conserva el contrato CLI actual como alias | PA02, PA03, AC01, AC03 |
| `app/Console/Commands/SiigoImportExports.php` | 11 archivos JSON/XLSX posicionales, import directo | **Reescribir** igual que el ledger; se conserva el CLI actual | PA01, PA07 |
| `app/Console/Commands/SiigoImport.php` (`siigo:import puc`) | Llama `PucLoader` sobre `database/data/puc.json` | **Conservar** y agregar conciliacion del PUC contra las cuentas que aparecen en el libro | R07, AC01 |
| `app/Services/Accounting/PucLoader.php` | `updateOrCreate` por `(company_id, code)`, no borra cuentas ausentes del JSON | **Conservar**; documentar que no borra y agregar opcion explicita `--purgar` | AC02 |
| `app/Console/Commands/DeriveAccounts.php` | Deduce cuentas de inventario y formas de pago desde `ledger_lines` | **Conservar**; se ejecuta despues de la carga del libro y su resultado entra al reporte | PA06, HU07 |
| `app/Services/Accounting/OpeningBalances.php` | Carga saldos iniciales de un Excel, postea contra CC-999 | **Extender** con un cargador masivo desde el export de saldos 2024 de Siigo | HU06 |
| `app/Services/Accounting/FinanceReports.php` | Lee de `ledger_lines` | **No tocar**. Es la prueba de que AC01 se cumple | R05 |
| `app/Models/SiigoImportRun.php` / `SiigoImportError.php` | Existen; los usan los importadores por API | **Extender** con modo, manifiesto de archivos, totales y conciliacion | PA03, AC02 |
| `database/migrations/*_create_ledger_and_fixed_assets_tables.php` | `ledger_lines` sin origen de archivo ni lote | **Agregar** columnas `import_run_id`, `source_file`, `source_row` | AC02, AC03 |
| **Nuevo** `database/migrations/*_create_siigo_staging_tables.php` | No existe | **Crear** staging por entidad + rechazos | DR-1, DR-2 |
| **Nuevo** `app/Services/SiigoMigration/` | No existe | **Crear** pipeline Capture -> Normalize -> Load | PA07 |
| **Nuevo** `docs/migracion-siigo.md` | No existe | **Crear** guia de extraccion desde el portal de Siigo | HU01, PR03 |
| **Nuevo** `app/Console/Commands/SiigoMigrationStatus.php` | No existe | **Crear** estado de migracion | HU10, AC07 |

---

## 4. Conceptos de dise├▒o seleccionados

### 4.1 Estructuras

- **Module decomposition**: `app/Services/SiigoMigration/` con submodulos
  - `Capture/` - inventario de archivos con SHA-256, sin interpretar
  - `Profile/` - deteccion de encabezado y mapa de columnas -> perfil persistido
  - `Normalize/` - un normalizador por archivo -> registros canonicos en staging
  - `Load/` - carga idempotente a tablas de dominio, por lote y por entidad
  - `Reconcile/` - calculo de conciliacion y saldos esperados
  - `Report/` - render de preflight, errores y estado
- **Process structure**: comandos artisan (CLI) como proceso principal; la UI queda como vista del estado, no como flujo de carga.
- **Data structure**: staging en MariaDB (`siigo_staging_*`), dominio en las tablas existentes, archivos crudos en `storage/app/siigo-exports/` (inmutables, versionados por SHA-256).

### 4.2 Estilos arquitectonicos

| Estilo | Si/No | Justificacion |
|--------|-------|---------------|
| **Layered** | **Si** | Captura -> Normalizacion -> Carga: cada capa conoce solo la de abajo. Permite que el formato cambie en la capa de normalizacion sin tocar la de carga. |
| **Pipe-and-filter (Pipeline)** | **Si** | El flujo archivo -> perfil -> normalizacion -> validacion -> carga es una secuencia de filtros con salidaUtil para el siguiente. Es el eje del dise├▒o. |
| **Shared-data** | **Si** | Un solo MariaDB con staging y dominio. Sin servicios nuevos ni colas para la carga (R04). |
| **Client-server** | Parcial | El portal de Siigo es el "servidor" del que se extrae a mano; no hay integracion automatica (R01). |
| Event-driven / Message-driven | **No** | La migracion es un proceso por lotes, no un flujo continuo. Una cola no aporta y agrega un consumidor mas que mantener. |
| Microservices | **No** | Un solo VPS, un solo repo. Partir la migracion en servicios seria overhead puro. |
| Event Sourcing | **No** | Siigo es el sistema de registro; el ERP guarda estado actual. Overkill y riesgo de reescribir la contabilidad. |
| CQRS | **No** | Los reportes ya leen de `ledger_lines`; no hay un modelo de lectura que Separate. |

### 4.3 Patrones de diseno

| Patron | Donde | Por que |
|--------|-------|---------|
| **Staging Area** | tablas `siigo_staging_*` | DR-1: normalizar y validar **antes** de tocar el dominio. Es el patron clasico de ETL y el que permite el dry-run. |
| **Adapter** | un normalizador por tipo de archivo (`LedgerXlsxAdapter`, `ContactsJsonAdapter`, ...) | PA01: cada formato tiene su idiosyncraticidad aislada en su clase. |
| **Facade** | `siigo:migrate` | Un solo comando que orquesta captura -> perfil -> normalizacion -> dry-run -> carga. El usuario no aprende 11 comandos. |
| **Profile (Strategy)** | `SiigoColumnProfile` | DR-4: el mapa de columnas se resuelve por **nombre con alias** y se persiste; un cambio de formato es configuracion, no codigo. |
| **Idempotent Upsert** | `Load/` | DR-3: clave natural + upsert. Permite re-correr sin duplicar. |
| **Transactional Script** | `Load/` por lote | DR-5: transaccion por lote de 1000-2000 filas; un lote fallido no deja la base a medias. |
| **Reconciliation Gate** | `Reconcile/` + `Report/` | AC01: la carga solo procede si el preflight no detecta diferencias bloqueantes. |
| **Repository** | acceso a `ledger_lines`, `accounts`, documentos | El codigo existente ya mezcla Eloquent y `DB::table`; un repositorio por entidad en la capa Load evita duplicar ese mixing en los normalizadores. |
| **Specification (reglas de aceptacion)** | `SiigoRowValidator` | PA03: cada fila se evalua contra reglas declarativas; el motivo del rechazo sale de la regla, no de un `if` suelto. |
| **Circuit Breaker** | No aplica | No hay dependencia externa en runtime: no hay API (R01). |
| **Cache-Aside** | No aplica al alcance | No hay lectura caliente que cachear. |

### 4.4 Tacticas de diseno (cadena causal)

| AC | Tactica | Patron | Estilo |
|----|---------|--------|--------|
| **AC01** Correctitud | Preflight obligatorio + gate que bloquea la carga ante diferencias | Reconciliation Gate + Facade | Pipeline + Layered |
| **AC01** Correctitud | Deteccion de encabezado por alias y no por posicion | Profile (Strategy) + Adapter | Pipeline |
| **AC02** Trazabilidad | Tabla de staging + log de rechazos por fila + manifiesto de archivos (SHA-256) | Staging Area + Specification | Layered |
| **AC03** Idempotencia | Clave natural + upsert + reemplazo por ventana | Idempotent Upsert | Layered |
| **AC04** Tolerancia a formato | Perfil de columnas persistido y versionado | Profile (Strategy) | Pipeline |
| **AC05** Rendimiento | Lectura en streaming + insercion por lotes + indices | Transactional Script por lote | Layered |
| **AC06** Seguridad | Guard de base + `--company` explicito + verificacion de prefijo | Facade | Layered |
| **AC07** Usabilidad | Comando de estado + guia de extraccion | Facade + Report | Layered |

### 4.5 Eleccion de tecnologias

| Tecnologia | Version | Tactica que soporta | Nota |
|-----------|---------|----------------------|------|
| Laravel 13 | la del repo | AC06 (artisan, transactions, queues) | ya esta |
| MariaDB 10.6+ | la compartida | AC05 (lotes, indices) | staging en tablas normales, no MOTHER |
| PhpSpreadsheet | la del repo | AC04 (lectura de xlsx) | ya esta; no se agrega reader de CSV nuevo (`fgetcsv` alcanza) |
| Redis | indice 2 (colas) / 3 (cache) | - | el cache sirve para el lock de ejecucion, como el `siigo:import` actual |
| Horizon | la del repo | - | la migracion es batch, no hace falta worker dedicado |
| **Sin vendor nuevo** | - | R04 | ni parser de CSV, ni library de normalizacion, ni UI kit |

### 4.6 Resumen de la cadena causal

```
AC01 Correctitud
  -> T├íctica: preflight + gate de conciliaci├│n
     -> Patr├│n: Reconciliation Gate + Facade
        -> Estilo: Pipeline + Layered
           -> Tecnolog├¡a: comandos artisan + MariaDB staging + PhpSpreadsheet

Ejemplo completo de una fila del libro:
  AC01 (cuadra)  ->  Preflight compara debit vs credit  ->  Reconciliation Gate
  ->  Pipeline (filtros encadenados)  ->  Layered (captura/normaliza/carga)
  ->  MariaDB (siigo_staging_lines)  ->  MariaDB (ledger_lines)

Ejemplo del hueco que cierra PA02:
  AC04 (formato)  ->  T├íctica: perfil por nombre de columna  ->  Patr├│n: Profile (Strategy)
  ->  Estilo: Pipeline  ->  PhpSpreadsheet + perfil persistido en siigo_import_profiles
```

---

## 5. Instancias + responsabilidades + interfaces

```mermaid
flowchart TB
    subgraph CAP["1. Capture - storage/app/siigo-exports/"]
        F1["archivos crudos<br/>(xlsx, csv, json)"]
    end

    subgraph NOR["2. Normalize - staging"]
        P1["SiigoColumnProfile<br/>detecta encabezado y alias"]
        P2["Adapter por archivo<br/>normalizador"]
        P3["SiigoRowValidator<br/>reglas y rechazos"]
        S1[("siigo_staging_lines<br/>siigo_staging_docs<br/>siigo_staging_masters")]
        S2[("siigo_import_errors")]
    end

    subgraph REC["3. Reconcile"]
        R1["SiigoReconciler<br/>debit=credit, saldos por cuenta,<br/>cobertura de terceros, docs vs lineas"]
    end

    subgraph LOA["4. Load - tablas de dominio"]
        L1["SiigoLoader<br/>upsert por clave natural, lotes"]
        L2[("accounts, ledger_lines,<br/>contacts, products, documents")]
    end

    F1 --> P1 --> P2 --> P3
    P3 --> S1
    P3 --> S2
    S1 --> R1
    R1 -->|"dry-run: solo reporte"| REP["Reporte de preflight"]
    R1 -->|"--apply: si no hay diferencias bloqueantes"| L1
    L1 --> L2
```

| Componente | Responsabilidad | Interfaz |
|-----------|-----------------|----------|
| `SiigoCapture` | Inventariar archivos, calcular SHA-256, detectar duplicados | `scan(string $dir): array` |
| `SiigoColumnProfile` | Detectar la fila de encabezado, mapear columnas a nombres canonicos con alias, persistir el perfil | `detect(string $path): ColumnProfile` |
| `SiigoNormalizer` (por archivo) | Convertir una fila cruda en registro canonico | `normalize(array $raw): CanonicalRecord` |
| `SiigoRowValidator` | Aplicar reglas y decidir `ok` / `rejected` con motivo | `validate(CanonicalRecord): Verdict` |
| `SiigoStaging` | Escribir registros canonicos y rechazos | `push(iterable $records): int` |
| `SiigoReconciler` | Calcular debit=credit, saldos por cuenta, cobertura de terceros, documentos sin lineas y viceversa | `reconcile(int $companyId): ReconciliationReport` |
| `SiigoLoader` | Cargar por entidad con clave natural, lotes y transaccion por lote | `load(string $entity, iterable $records): LoadResult` |
| `SiigoMigrationReport` | Renderizar preflight, errores y estado en consola y JSON | `toConsole(): string`, `toArray(): array` |
| `SiigoMigrationStatus` | Estado: que hay cargado, que falta, que discrepancies | `status(int $companyId): array` |

---

## 6. Vistas 4+1

### 6.1 Vista Logica

- **Nucleo**: `SiigoMigration` (orquesta), `SiigoColumnProfile`, `SiigoReconciler`, `SiigoLoader`.
- **Adaptadores**: un `SiigoNormalizer` por tipo de archivo (libro xlsx, libro csv, maestro json, documento json, bancos xlsx, nomina xlsx).
- **Soporte**: `SiigoCapture`, `SiigoStaging`, `SiigoRowValidator`, `SiigoMigrationReport`.
- **Frontera**: comandos artisan `siigo:migrate`, `siigo:migration-status`. El API de Siigo (R01) no participa.

### 6.2 Vista de Procesos

**Flujo de preflight (por defecto, no escribe en dominio):**
1. `siigo:migrate --dry-run` valida la base destino (AC06).
2. `SiigoCapture` inventaria los archivos y hashea.
3. Por cada archivo: `SiigoColumnProfile` detecta el perfil; si no hay perfil guardado, se propone y **se detiene pidiendo confirmacion** (AC04 + HU02).
4. `SiigoNormalizer` + `SiigoRowValidator` escriben en staging y en `siigo_import_errors`.
5. `SiigoReconciler` calcula la conciliacion.
6. `SiigoMigrationReport` imprime: por archivo, filas leidas/aceptadas/rechazadas, debit/credit, saldos por cuenta, diferencias vs Siigo, y el veredicto `BLOQUEADO` o `OK PARA CARGAR`.

**Flujo de carga (`--apply`):**
1. Se repite 1-5 (o se reutiliza el staging de la corrida de preflight, validado por hash de archivos).
2. Gate: si hay diferencias bloqueantes, **no se carga** y se sale con codigo != 0.
3. `SiigoLoader` carga entidad por entidad en lotes, con transaccion por lote (AC05).
4. Se corre `DeriveAccounts` (grupos de inventario y formas de pago).
5. Se reporta el resultado por entidad y se escribe `siigo_import_runs`.

### 6.3 Vista Fisica / Deployment

- Todo corre en el contenedor `app` de Docker Desktop (stack existente, sin servicios nuevos).
- Archivos crudos en `storage/app/siigo-exports/` (volumen montado desde el host) ÔåÆ el host ve los archivos tal cual los baja el usuario.
- Staging y dominio en MariaDB compartido, base `nubicta_dev`.
- La **suite** corre en `nubicta_test` con su propio usuario de BD; los tests de migracion usan fixtures sinteticos, nunca los archivos reales del cliente.

### 6.4 Vista de Implementacion

```
app/Services/SiigoMigration/
  Capture/SiigoCapture.php
  Profile/SiigoColumnProfile.php  Profile/ColumnAliases.php
  Normalize/SiigoNormalizer.php (contrato)
             LedgerXlsxNormalizer.php  LedgerCsvNormalizer.php
             ContactsJsonNormalizer.php  ProductsJsonNormalizer.php
             DocumentsJsonNormalizer.php  BanksXlsxNormalizer.php
             EmployeesXlsxNormalizer.php  PayrollJsonNormalizer.php
             FixedAssetsJsonNormalizer.php  RadIANJsonNormalizer.php
  Validate/SiigoRowValidator.php  Validate/Rule.php
  Staging/SiigoStaging.php
  Reconcile/SiigoReconciler.php  Reconcile/ReconciliationReport.php
  Load/SiigoLoader.php  Load/LoadResult.php
  Report/SiigoMigrationReport.php
app/Console/Commands/SiigoMigrate.php
app/Console/Commands/SiigoMigrationStatus.php
app/Models/SiigoImportProfile.php
app/Models/SiigoStagingLine.php (o tabla generica)
docs/migracion-siigo.md
tests/Feature/SiigoMigration/  (fixtures sinteticos, no archivos reales)
```

### 6.5 Vista de Datos (schema delta)

```sql
-- Perfil de columnas por archivo: DR-4 / AC04
CREATE TABLE siigo_import_profiles (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id    BIGINT UNSIGNED NOT NULL,
  entity        VARCHAR(40)  NOT NULL,   -- ledger, contacts, sales_docs, ...
  file_name     VARCHAR(160) NOT NULL,
  file_sha256   CHAR(64)     NOT NULL,
  header_row    SMALLINT UNSIGNED NOT NULL,
  column_map    JSON         NOT NULL,   -- {indice_hoja: nombre_canonico}
  mapping_source VARCHAR(20) NOT NULL DEFAULT 'alias', -- alias | manual
  created_at    TIMESTAMP    NOT NULL,
  UNIQUE KEY (company_id, entity, file_sha256)
);

-- Staging generico: DR-1 / DR-2
CREATE TABLE siigo_staging_records (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id   BIGINT UNSIGNED NOT NULL,
  entity       VARCHAR(40)  NOT NULL,
  run_id       BIGINT UNSIGNED NULL,
  source_file  VARCHAR(160) NOT NULL,
  source_row   INT UNSIGNED NOT NULL,
  natural_key  VARCHAR(191) NULL,   -- clave natural para el upsert
  status       VARCHAR(16)  NOT NULL DEFAULT 'ok', -- ok | rejected
  raw          JSON         NOT NULL,
  normalized   JSON         NULL,
  errors       JSON         NULL,
  created_at   TIMESTAMP    NOT NULL,
  KEY (company_id, entity, status),
  KEY (company_id, entity, natural_key)
);

-- Trazabilidad en el dominio: AC02 / AC03
ALTER TABLE ledger_lines
  ADD COLUMN import_run_id  BIGINT UNSIGNED NULL,
  ADD COLUMN source_file    VARCHAR(160) NULL,
  ADD COLUMN source_row     INT UNSIGNED NULL,
  ADD COLUMN natural_key    VARCHAR(191) NULL,
  ADD KEY (company_id, source, import_run_id);

-- Corridas: extender la existente
ALTER TABLE siigo_import_runs
  ADD COLUMN mode          VARCHAR(16) NOT NULL DEFAULT 'apply', -- dry_run | apply
  ADD COLUMN manifest      JSON NULL,       -- [{file, sha256, entity, rows}]
  ADD COLUMN reconciliation JSON NULL,      -- saldos y diferencias
  ADD COLUMN entity        VARCHAR(40) NULL;
```

### 6.6 Vista de Escenarios

| Escenario | Entrada | Resultado esperado |
|-----------|---------|--------------------|
| **Carga limpia** | libro xlsx de 2025 con encabezado reconocible | dry-run: debit=credit, 0 rechazadas, saldos coinciden con Siigo -> `--apply` carga 100% |
| **Encabezado corrido** | mismo archivo con columnas reordenadas | el perfil se detecta por alias y **no cambia el resultado**; si una columna no se reconoce, el dry-run lo dice y para |
| **Archivo con filas malas** | 5.000 filas, 12 con fecha invalida | 12 filas en `siigo_import_errors` con motivo `fecha_invalida`; 4.988 cargan |
| **Re-carga** | se corre `--apply` dos veces | conteo de filas identico; `natural_key` evita duplicados |
| **Base equivocada** | `--company=1` contra `nubicta_dev` sin `--allow-target` | el comando **aborta antes de escribir** y explica como hacerlo |
| **Sin contactos** | libro importado antes que los terceros | las lineas quedan con `identification` y `contact_id` null; el reporte lo marca como cobertura incompleta |
| **Diferencia contra Siigo** | el libro no cuadra con el balance de Siigo | el dry-run marca `BLOQUEADO` y **no** se carga hasta resolver |

---

## 7. Plan de implementacion por sprints

### Sprint 0 - Fundamentos (el que desbloquea todo)

- [ ] Tablas de staging, perfiles y extension de `siigo_import_runs` + columnas de trazabilidad en `ledger_lines`
- [ ] `SiigoCapture` (inventario + SHA-256) y `SiigoColumnProfile` (deteccion de encabezado + alias)
- [ ] `SiigoRowValidator` + `SiigoStaging` + tabla de rechazos
- [ ] `siigo:migrate --dry-run` que **solo** normaliza y reporta
- [ ] `siigo:migration-status`
- [ ] `docs/migracion-siigo.md`: que exportar de Siigo, de donde, en que formato y con que nombre
- [ ] Tests: fixtures sinteticos que reproducen encabezado corrido, fila invalida y re-carga
- Acceptance: con un archivo de muestra (sintetico), `siigo:migrate --dry-run` produce reporte con conteos, rechazos con motivo y veredicto; **no escribe una sola fila en el dominio**.

### Sprint 1 - Contabilidad (PUC + libro + saldos 2024)

- [ ] `LedgerXlsxNormalizer` y `LedgerCsvNormalizer` sobre el pipeline
- [ ] `SiigoLoader` para `accounts` y `ledger_lines` con clave natural y lotes
- [ ] Migrar `SiigoImportLedger` al pipeline, conservando el CLI viejo como alias
- [ ] Carga de saldos iniciales 2024: extension de `OpeningBalances` con cargador masivo
- [ ] Conciliacion contra los saldos que reporta Siigo
- [ ] Re-carga idempotente verificada sobre `nubicta_test`
- Acceptance: los balances 2025 de `FinanceReports` coinciden con los de Siigo, con diferencia 0; correr dos veces no cambia el conteo.

### Sprint 2 - Maestros

- [ ] Terceros (JSON), productos (JSON), bancos (xlsx), empleados (xlsx), activos fijos (JSON), costos de inventario (xlsx)
- [ ] `inventory:siigo-costs` y `inventory:history` sobre el pipeline
- [ ] `accounting:derive-accounts` post-carga, con resultado en el reporte
- Acceptance: el 100% de las lineas del libro queda con `contact_id` resuelto; cobertura de terceros reportada.

### Sprint 3 - Documentos

- [ ] Facturas de venta, facturas de compra, documento soporte, notas de debito/ajuste, RADIAN, nominas
- [ ] Cada documento: sus items, impuestos y retenciones
- [ ] Consecutivos: el numero de Siigo se conserva y no colisiona con los consecutivos propios
- Acceptance: cartera e impuestos de 2025 muestran los mismos saldos que Siigo; documentos sin contraparte en el libro quedan reportados.

### Sprint 4 - Cierre y entrega

- [ ] Reporte final de conciliacion end-to-end (por cuenta, por tercero, por documento)
- [ ] Guion de operacion: como repetir la migracion, como corregir un formato, como revertir
- [ ] `docs/migracion-siigo.md` final con el caso real y sus excepciones
- [ ] Tests de regresion: la suite completa sigue en verde
- Acceptance: migracion reproducible desde cero con la guia, en una maquina limpia, sin la API de Siigo.

---

## 8. Metricas de exito

| KPI | Baseline | Target | Como se mide |
|-----|----------|--------|-------------|
| Diferencia de saldos por cuenta contra Siigo | desconocido | **0** cuentas con diferencia no explicada | `siigo:migrate --dry-run` |
| debit vs credit del libro importado | n/a | **0** de diferencia | reporte de preflight |
| Filas descartadas sin motivo registrado | hoy 100% silenciosas | **0** | `siigo_import_errors` |
| Correccion de una fila descartada | rehacer el archivo a mano | **regla de rechazo** visible | reporte |
| Re-carga | duplica movimientos | **conteo identico** | comparar conteos entre corridas |
| Tiempo de carga de 200.000 lineas | n/a | **< 5 min** | cronometro del comando |
| Contactos resueltos en el libro | hoy 0 (sin `contact_id`) | **> 95%** de las lineas | reporte de cobertura |
| Migracion completada sin soporte | requiere el autor original | **siguiendo la guia** | dry run de otra persona |
| Suite completa | 44/44 verde | **44/44 verde** | `docker compose run --rm test` |

---

## 9. Riesgos & mitigaciones

| Riesgo | P | I | Mitigacion |
|--------|---|---|------------|
| El formato real de los exports de Siigo difiere de lo que asumen los importadores actuales | **Alta** | **Alta** | Perfil de columnas por alias + preflight que se detiene si no reconoce una columna (AC04). El primer dry-run es, de hecho, el.descubrimiento del formato. |
| El archivo de 2025 es enorme y la carga se traba o se queda sin memoria | Media | Alta | Streaming en lectura + lotes de 1000-2000 con transaccion por lote (AC05). Probar con un archivo grande sintetico antes del real. |
| Duplicar movimientos al re-cargar | Media | **Alta** | Clave natural + upsert + ventana de reemplazo; test que corre la carga dos veces y compara conteos (AC03). |
| Se toca la base equivocada | Baja | **Alta** | Guard de base + `--company` explicito + `--allow-target` para la base real (AC06). Mismo esquema de tres capas que P3. |
| Los saldos no cuadran porque falta algo de 2024 | Media | Alta | Saldos iniciales al 31-12-2024 (HU06) + conciliacion que compara contra Siigo y bloquea la carga ante diferencias no explicadas. |
| Los contactos no cargan y el auxiliar por tercero no agrupa | Media | Media | Orden de sprints: maestros antes que documentos; reporte de cobertura de terceros. |
| El mapeo de numeros de documento choca con los consecutivos propios | Media | Media | Preservar el numero de Siigo como `supplier_number`/`name` y dejar el consecutivo propio en otro campo; el sprint 3 lo resuelve explicitamente. |
| Que el sistema quede a medio migrar (contabilidad si, documentos no) y se opere asi | Media | **Alta** | El estado (`siigo:migration-status`) muestra etapas faltantes; el gate del dry-run puede exigir completitud si se pide. |
| Sobra tiempo y el proyecto se estanca | Media | Media | Sprint 0 y 1 son los de mayor valor (contabilidad que cuadra). Los sprints 2-4 son incrementales y se pueden pausar sin dejar la app inutilizable. |

---

## 10. Decisiones ya tomadas con el usuario

| Decision | Respuesta | Impacto en el diseno |
|----------|-----------|----------------------|
| Alcance de la migracion | Contabilidad + documentos + maestros | Sprints 1, 2 y 3 completos; no se puede hacer solo el sprint 1 |
| Balance previo a 2025 | Saldos iniciales al 31-12-2024 | Se extiende `OpeningBalances`; no se importa el historico completo (menos datos, archivo mas chico) |
| Archivos | **Todavia no est├ín descargados** | La guia de extraccion (HU01) es entregable del Sprint 0, y el perfil de columnas resuelve la incertidumbre en vez de codificarla |
| Garantia | Dry-run + conciliacion obligatorios | El Reconciliation Gate es bloqueante; no hay modo "cargar y revisar despues" |

## 11. Preguntas abiertas

| OQ | Pregunta | Owner | Bloqueante | Resolver en |
|----|----------|-------|-----------|-------------|
| OQ-01 | ┬┐Que archivos concretos se pueden exportar del portal de Siigo y en que formato? (el plan asume los 11 del `siigo:import-exports` + libro auxiliar + saldos 2024) | usuario | **Si** | Sprint 0, al bajar el primer archivo |
| OQ-02 | ┬┐El saldo final de 2024 se puede exportar por cuenta desde Siigo, o hay que armarlo a mano? | usuario | **Si** | Sprint 1 |
| OQ-03 | ┬┐Hay que migrar la nomina electronica de 2025 o solo el historico contable de nomina? | usuario | No | Sprint 3 |
| OQ-04 | ┬┐Los consecutivos de documento de Siigo se conservan como numero propio en Minerva, o Minerva numeraria desde 1? | usuario | No | Sprint 3 |
| OQ-05 | ┬┐Se migran los retenciones Practicadas de clientes (ya hay `CustomerWithholdingsTest` en la suite)? | usuario | No | Sprint 3 |
| OQ-06 | ┬┐El costo promedio de inventario se recalcula en Minerva (`inventory:average-cost`) o se trae el de Siigo? | usuario | No | Sprint 2 |

---

## 12. Aprobacion

- [ ] Drivers revisados y aceptados (R, PA, PR, HU, AC)
- [ ] Pipeline de tres etapas aprobado (Capture -> Normalize -> Load)
- [ ] Reconciliation Gate aprobado como bloqueante
- [ ] Alcance por sprint aceptado
- [ ] OQ-01 y OQ-02 resueltos antes de arrancar el Sprint 1
- [ ] Sin vendor nuevo (R04)
- [ ] La migracion no puede escribir en la base real sin `--allow-target` (AC06)
