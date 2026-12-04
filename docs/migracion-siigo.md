# Migracion desde Siigo Nube (sin API)

Guia de extraccion y carga para bajar de Siigo a Minerva - ERP cuando **no se tiene acceso a la API** de Siigo (sin token de partner).

Diseno completo: [`design/ADD-SIIGO-001-migracion-sin-api.md`](design/ADD-SIIGO-001-migracion-sin-api.md) - especificacion y tareas: [`../odd/tasks/migracion-siigo.md`](../odd/tasks/migracion-siigo.md).

---

## 1. Que exporta Siigo y donde

Siigo **no** tiene un "exportar todo" que sirva para una migracion contable. Lo que hay son exportaciones por reporte, y el contenido util para una migracion esta repartido entre varias pantallas. Ademas, varios de los archivos que espera el importador **no son exportaciones del portal sino respuestas de red** (el navegador), porque Siigo no ofrece descarga de esos listados.

> **OQ-01 (bloqueante para el Sprint 1)**: los nombres exactos de los archivos y las rutas de menu se confirman contra el portal. Lo de abajo es lo que el codigo espera hoy; si tu export se llama distinto, se renombra el archivo y listo (ver seccion 4).

| Entidad | Archivo en el directorio | Origen en Siigo | Formato |
|---------|--------------------------|------------------|---------|
| Libro auxiliar | `libro_auxiliar.csv` o cualquier `*auxiliar*.xlsx` | Reportes > Contabilidad > **Movimiento auxiliar de tercero por cuenta contable** | Excel o CSV |
| Activos fijos | `activos_fijos.json` | Activos fijos > cada ficha (datos crudos) | JSON (respuesta de red) |
| Terceros | export de terceros | Contactos > listado | JSON |
| Productos | export de productos | Inventario > listado | JSON |
| Bancos | `bancos_saldos.xlsx` | Bancos > saldos | Excel |
| Empleados | `nomina_empleados.xlsx` | Nomina > empleados | Excel |
| Nominas | `nomina_nominas.json` | Nomina > nominas corridas | JSON (respuesta de red) |
| Documentos de nomina | `nomina_documentos.json` / `nomina_documentos_api.json` | Nomina > documentos | JSON (respuesta de red) |
| Resoluciones DIAN | `dian_resoluciones.json` | Configuracion > numeracion | JSON |
| RADIAN | `radian_eventos.json` | Compras > eventos RADIAN | JSON (respuesta de red) |
| Costeo mensual | `costeo_mensual.json` | Inventario > costeo | JSON |
| Documento soporte | `compras_documento_soporte.json` | Compras > documento soporte | JSON (respuesta de red) |
| Notas de debito / ajuste | `compras_nota_debito_nota_de_ajuste.json` | Compras > notas | JSON (respuesta de red) |
| Cargos de configuracion | `config_cargos.json` | Configuracion > cargos | JSON |
| Saldos 2024 | export de saldos por cuenta | Reportes > balances | Excel |

## 2. Donde se dejan los archivos

Todos en una sola carpeta. Por defecto el importador mira `storage/app/siigo-exports/` (dentro del contenedor), pero se puede indicar otra con `--dir`.

```
storage/app/siigo-exports/
├── libro_auxiliar.xlsx
├── bancos_saldos.xlsx
├── nomina_empleados.xlsx
├── ...
```

Si el directorio no existe, el comando lo dice y termina sin error.

## 3. Como corre la migracion

### Preflight (no escribe en el dominio)

```bash
docker compose exec app php artisan siigo:migrate --company=1 --dry-run
```

Hace cuatro cosas, en este orden:

1. **Captura**: inventaria los archivos y calcula su SHA-256.
2. **Perfil**: detecta la fila de encabezado de cada archivo y mapea cada columna **por nombre** (no por posicion), asi que el orden de las columnas no importa.
3. **Normalizacion y validacion**: cada fila se convierte a un registro canonico y se valida. Las que no pasan quedan en `siigo_staging_records` con `status = rejected` y el motivo.
4. **Conciliacion**: debito vs credito, saldos por cuenta, cobertura de terceros y documentos distintos. El **veredicto** es `OK PARA CARGAR` o `BLOQUEADO`.

El preflight **nunca** escribe en `accounts`, `ledger_lines`, `contacts` ni documentos: solo en el area de staging.

### Carga al dominio

```bash
docker compose exec app php artisan siigo:migrate --company=1 --apply
```

*(Llega en el Sprint 1. Hoy `--apply` responde que todavia no esta implementado y no escribe nada.)*

### Estado

```bash
docker compose exec app php artisan siigo:migration-status --company=1
```

Muestra, por entidad: filas en staging, filas descartadas, filas en el dominio, perfiles de columna detectados y que archivos faltan.

## 4. Si tu export tiene otro nombre

El perfil se resuelve por el **nombre de la columna**, no por la posicion, asi que:

- Si el archivo se llama distinto, renombralo con el nombre de la tabla (columna 1). El patron de busqueda del libro auxiliar es `*auxiliar*`.
- Si las columnas estan en otro orden, no hay nada que hacer: el perfil las reconoce igual.
- Si una columna tiene un nombre que el codigo no conoce, el preflight lo dice (`columnas no reconocidas`) y **no** adivina. Se agrega el alias a `EntitySpec::ledger()` y se vuelve a correr.

Los alias de columnas accepted viven en `app/Services/SiigoMigration/Profile/EntitySpec.php`.

## 5. Que columnas espera el libro auxiliar

| Canonica | Se acepta como | Tipo | Requerida |
|----------|-----------------|------|-----------|
| `date` | Fecha, Fecha de movimiento, Fecha operacion | fecha `d-m-Y` | si |
| `account_code` | Codigo cuenta, Codigo, Cuenta | texto | si |
| `account_name` | Nombre cuenta, Descripcion de la cuenta | texto | no |
| `document` | Documento, Numero de documento, Consecutivo | texto | si |
| `identification` | Identificacion, NIT | texto | no |
| `branch` | Sucursal, Oficina | texto | no |
| `contact_name` | Tercero, Nombre tercero, Razon social | texto | no |
| `debit` | Debito, Valor debito | numero | si |
| `credit` | Credito, Valor credito | numero | si |

**Los numeros** se aceptan en formato colombiano (`1.234,56`) y en ingles (`1234.56`): si hay coma y punto, el ultimo separador es el decimal.

## 6. Reglas de seguridad

- La migracion **solo** corre sobre una base descartable (nombre que termine en `_test`). Contra otra base aborta y pide `--allow-target` explicito.
- La migracion **no borra** informacion del dominio en el Sprint 0 (solo escribe en staging).
- `PucLoader` **no borra** cuentas que dejen de estar en `puc.json`: si se reemplaza el archivo del PUC, las cuentas viejas quedan y hay que purgar a mano.

## 7. Estado actual

| Sprint | Que entrega | Estado |
|--------|-------------|--------|
| 0 | Staging, perfil de columnas, validacion, preflight, conciliacion, estado, guia | en curso |
| 1 | Carga de PUC, libro 2025 y saldos iniciales 2024 + conciliacion contra Siigo | pendiente |
| 2 | Maestros: terceros, productos, bancos, empleados, activos fijos, costos | pendiente |
| 3 | Documentos: ventas, compras, soportes, notas, RADIAN, nomina | pendiente |
| 4 | Reporte end-to-end, guion de operacion, suite en verde | pendiente |
