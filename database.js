import Database from 'better-sqlite3'
// `app` solo existe en el proceso principal (nunca en el renderer) — este
// archivo se importa exclusivamente desde electron/main.js, así que no
// hace falta ningún manejo especial para "el lado que lo llama". No se
// usa `safeStorage`: eso es para cifrar secretos (tokens, contraseñas);
// el archivo .db no lo necesita, better-sqlite3 lo escribe tal cual.
import { app } from 'electron'
import crypto from 'node:crypto'
import fs from 'node:fs'
import path from 'node:path'
// `adm-zip` es puro JavaScript (sin bindings nativos) — a diferencia de
// better-sqlite3, no necesita recompilarse para Electron ni por
// plataforma. Misma API en macOS y Windows.
import AdmZip from 'adm-zip'

// Módulo aislado de persistencia — nadie fuera de este archivo importa
// `better-sqlite3` directamente. `db` vive en memoria del proceso
// principal una vez inicializado; el renderer nunca lo toca directo,
// solo a través de los canales IPC en main.js.
let db = null

// `app.getPath('userData')` solo está garantizado después de que la app
// esté "ready" — por eso la inicialización es explícita (se llama desde
// `app.whenReady()` en main.js) y no un efecto de solo importar este
// archivo.
//
// Por qué no puede vivir en la raíz del proyecto/build: en producción,
// macOS empaqueta la app dentro de /Applications como solo lectura — un
// `new Database('./menteios.db')` relativo a la raíz del bundle fallaría
// al primer intento de escritura. `userData` es la carpeta correcta,
// específica de cada instalación y con permisos de escritura garantizados
// (ej. ~/Library/Application Support/menteios-frontend en Mac,
// %APPDATA%/menteios-frontend en Windows, ~/.config/menteios-frontend en
// Linux).
export function initDatabase() {
  if (db) return db

  const userDataPath = app.getPath('userData')

  // Electron normalmente ya crea esta carpeta sola, pero se verifica de
  // todos modos: en una instalación realmente limpia (primer arranque,
  // perfil de usuario nuevo, contenedor) no hay garantía de que exista
  // todavía antes de que este código corra, y `better-sqlite3` no crea
  // directorios por sí solo — solo el archivo.
  if (!fs.existsSync(userDataPath)) {
    fs.mkdirSync(userDataPath, { recursive: true })
  }

  const dbPath = path.join(userDataPath, 'menteios.db')

  // Log explícito de la ruta real para poder confirmar en la terminal de
  // desarrollo (o en los logs empaquetados) que el .db efectivamente
  // quedó en userData y no en la raíz del proyecto/bundle.
  console.log('[menteios:database] Base de datos SQLite en:', dbPath)

  // Carpeta donde viven los documentos clínicos generados por las/los
  // terapeutas — se asegura acá (igual que userData arriba) para que
  // exista desde el primer arranque, tanto para guardarlos ahí en el
  // futuro como para que el respaldo integral siempre tenga algo que
  // comprimir (aunque esté vacía).
  const documentosPath = getDocumentosPath()
  if (!fs.existsSync(documentosPath)) {
    fs.mkdirSync(documentosPath, { recursive: true })
  }

  db = new Database(dbPath)

  // SQLite trae las foreign keys DESACTIVADAS por default en cada nueva
  // conexión — no es algo que se guarde en el archivo .db, hay que
  // pedirlo cada vez que se abre. Sin este PRAGMA, el ON DELETE CASCADE
  // de `citas` de más abajo quedaría declarado pero nunca se ejecutaría.
  db.pragma('foreign_keys = ON')

  // NOT NULL explícito en `id`: a diferencia de INTEGER PRIMARY KEY (que
  // sí es NOT NULL automáticamente al ser alias del rowid), un TEXT
  // PRIMARY KEY en SQLite NO impone NOT NULL por sí solo — hay que
  // declararlo aparte para que de verdad sea obligatorio.
  //
  // `usuarios` va primero: `pacientes.usuario_id` la referencia, y aunque
  // SQLite no exige que la tabla referenciada exista al momento de crear
  // la que declara la FK, es más claro leerlas en este orden.
  db.exec(`
    CREATE TABLE IF NOT EXISTS usuarios (
      id TEXT PRIMARY KEY NOT NULL,
      nombre TEXT NOT NULL,
      email TEXT NOT NULL UNIQUE,
      password_hash TEXT NOT NULL,
      creado_en TEXT NOT NULL
    );
  `)

  // `pacientes` trae todos los campos que ya usa la pantalla de
  // Pacientes (edad, diagnóstico, área a trabajar, plan de ejecución,
  // estado) — no solo los 4 mínimos del primer esquema — para que
  // `getPacientes()` alimente la tabla real sin perder columnas.
  db.exec(`
    CREATE TABLE IF NOT EXISTS pacientes (
      id TEXT PRIMARY KEY NOT NULL,
      nombre TEXT NOT NULL,
      edad INTEGER,
      diagnostico TEXT,
      areaTrabajar TEXT,
      planesEjecucion TEXT,
      estado TEXT,
      telefono TEXT,
      costoCita REAL,
      usuario_id TEXT REFERENCES usuarios(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS citas (
      id TEXT PRIMARY KEY NOT NULL,
      pacienteId TEXT NOT NULL,
      fecha TEXT NOT NULL,
      hora TEXT,
      tipoTerapia TEXT,
      duracion TEXT,
      estadoSesion TEXT,
      notasClinicas TEXT,
      monto REAL,
      FOREIGN KEY (pacienteId) REFERENCES pacientes(id) ON DELETE CASCADE
    );
  `)

  // Migración liviana: `CREATE TABLE IF NOT EXISTS` no toca una tabla
  // `pacientes` que ya existía de antes de este cambio (instalaciones que
  // ya venían corriendo la app), así que si a esa tabla le falta
  // `usuario_id`, se agrega a mano. Es un no-op en instalaciones nuevas,
  // donde la columna ya nació en el CREATE TABLE de arriba.
  const columnasPacientes = db.prepare('PRAGMA table_info(pacientes)').all()
  const tieneUsuarioId = columnasPacientes.some((columna) => columna.name === 'usuario_id')
  if (!tieneUsuarioId) {
    db.exec('ALTER TABLE pacientes ADD COLUMN usuario_id TEXT REFERENCES usuarios(id) ON DELETE CASCADE')
  }

  return db
}

// Ruta del .db activo — la usan los handlers de respaldo/restauración en
// main.js para copiar el archivo real sin duplicar aquí la lógica de
// `path.join(app.getPath('userData'), ...)`.
export function getDbPath() {
  return path.join(app.getPath('userData'), 'menteios.db')
}

// Carpeta donde se guardan los documentos clínicos generados (hojas de
// seguimiento, formatos, etc.) — se respalda junto con el .db para que el
// backup integral no pierda esos archivos.
export function getDocumentosPath() {
  return path.join(app.getPath('userData'), 'documentos')
}

// --- Autenticación local (usuarios + contraseñas) --------------------------
// Todo con el módulo `crypto` nativo de Node — sin bcrypt ni ninguna otra
// dependencia externa, para no sumar peso ni módulos nativos que recompilar
// (a diferencia de better-sqlite3, que si necesita ese paso extra).
//
// PBKDF2-HMAC-SHA256 con 210,000 iteraciones — el mínimo recomendado por
// OWASP (2023) para este esquema. `scryptSync` sería la alternativa
// "memory-hard" (más cara de atacar con GPUs), pero para una app 100%
// local sin superficie de ataque remota, PBKDF2 con suficientes
// iteraciones ya es una defensa razonable y más simple de calibrar.
const PBKDF2_ITERACIONES = 210_000
const PBKDF2_KEYLEN = 64
const PBKDF2_DIGEST = 'sha256'

// Salt único de 16 bytes por usuario — se guarda junto con el hash (no en
// una columna aparte) como "saltHex:hashHex", separados por ":". Así dos
// personas con la misma contraseña nunca terminan con el mismo
// password_hash, y no hace falta un esquema de columnas más elaborado.
function hashPassword(password) {
  const salt = crypto.randomBytes(16)
  const hash = crypto.pbkdf2Sync(password, salt, PBKDF2_ITERACIONES, PBKDF2_KEYLEN, PBKDF2_DIGEST)
  return `${salt.toString('hex')}:${hash.toString('hex')}`
}

// Vuelve a derivar el hash con el mismo salt guardado y compara en TIEMPO
// CONSTANTE (`crypto.timingSafeEqual`) en vez de con `===` — comparar
// strings byte a byte con `===` corta apenas encuentra la primera
// diferencia, lo que en teoría permite a un atacante inferir el hash
// correcto midiendo cuánto tarda cada intento (timing attack).
function verifyPassword(password, storedHash) {
  const [saltHex, hashHex] = storedHash.split(':')
  const salt = Buffer.from(saltHex, 'hex')
  const hashGuardado = Buffer.from(hashHex, 'hex')
  const hashIngresado = crypto.pbkdf2Sync(password, salt, PBKDF2_ITERACIONES, PBKDF2_KEYLEN, PBKDF2_DIGEST)

  return crypto.timingSafeEqual(hashGuardado, hashIngresado)
}

// Crea el usuario con la contraseña ya encriptada — nunca se guarda ni se
// devuelve la contraseña en texto plano, ni siquiera en el objeto de
// retorno (por eso arma `usuario` a mano en vez de hacer `...row`, así un
// futuro campo nuevo en la tabla no se filtra por accidente al frontend).
export function createUsuario({ id, nombre, email, password }) {
  const passwordHash = hashPassword(password)
  const creadoEn = new Date().toISOString()

  db.prepare(
    'INSERT INTO usuarios (id, nombre, email, password_hash, creado_en) VALUES (@id, @nombre, @email, @passwordHash, @creadoEn)',
  ).run({ id, nombre, email, passwordHash, creadoEn })

  return { id, nombre, email }
}

// Devuelve el usuario (sin el hash) si el email existe y la contraseña es
// correcta; `null` en cualquier otro caso. A propósito no se distingue
// entre "no existe ese email" y "contraseña incorrecta" en el valor de
// retorno — hacerlo le daría a quien intenta entrar una forma de
// averiguar qué emails están registrados.
export function autenticarUsuario(email, password) {
  const usuario = db.prepare('SELECT * FROM usuarios WHERE email = ?').get(email)
  if (!usuario) return null

  const esValida = verifyPassword(password, usuario.password_hash)
  if (!esValida) return null

  return { id: usuario.id, nombre: usuario.nombre, email: usuario.email }
}

// Cierra la conexión activa. Necesario antes de sobrescribir menteios.db
// al restaurar un respaldo: better-sqlite3 mantiene el archivo (y su
// WAL/SHM si aplica) abierto mientras `db` vive, y copiar encima de un
// archivo con descriptores abiertos puede corromperlo. `initDatabase()`
// ya sabe reabrir después (su guarda `if (db) return db` deja de aplicar
// en cuanto `db` vuelve a `null`).
export function closeDatabase() {
  if (db) {
    db.close()
    db = null
  }
}

// --- Respaldo integral (DB + documentos) en ZIP ----------------------------
// Un solo .zip con `menteios.db` y toda la carpeta `documentos/` — tanto el
// respaldo manual (botón "Respaldar Datos") como el automático al iniciar
// usan esta misma función, así el formato del archivo es siempre el mismo
// y cualquiera de los dos se puede restaurar con `restaurarDesdeZip`.
export function generarZipRespaldo(rutaDestino) {
  const zip = new AdmZip()

  const dbPath = getDbPath()
  if (fs.existsSync(dbPath)) {
    zip.addLocalFile(dbPath)
  }

  const documentosPath = getDocumentosPath()
  if (fs.existsSync(documentosPath)) {
    // Segundo argumento: carpeta destino DENTRO del zip — así al
    // descomprimir, los documentos vuelven a quedar en su propia carpeta
    // "documentos/" y no sueltos junto al .db.
    zip.addLocalFolder(documentosPath, 'documentos')
  }

  zip.writeZip(rutaDestino)
}

// Restaura un .zip de respaldo: lo descomprime directo en `userData`,
// reemplazando `menteios.db` y la carpeta `documentos/`. Quien llama a
// esta función es responsable de cerrar la conexión activa ANTES (con
// `closeDatabase()`) y reabrirla después — acá solo se maneja el archivo.
export function restaurarDesdeZip(rutaZip) {
  const zip = new AdmZip(rutaZip)
  // `overwrite: true` — sin esto, adm-zip no pisa archivos existentes.
  zip.extractAllTo(app.getPath('userData'), true)
}

// --- Auto-respaldo al iniciar la app ---------------------------------------
const MAX_RESPALDOS_AUTOMATICOS = 5

// Corre en segundo plano justo después de que la conexión abre con éxito
// (se llama sin `await` desde `app.whenReady()` en main.js) — un respaldo
// fallido (disco lleno, permisos) nunca debe tumbar el arranque de la app,
// por eso todo el cuerpo va en un solo try/catch que solo loguea el error.
export async function runAutoBackup() {
  try {
    const dbPath = getDbPath()

    // Instalación recién creada: todavía no hay .db que respaldar.
    if (!fs.existsSync(dbPath)) return

    const carpetaBackups = path.join(app.getPath('userData'), 'backups')
    if (!fs.existsSync(carpetaBackups)) {
      fs.mkdirSync(carpetaBackups, { recursive: true })
    }

    // Fecha + hora (no solo la fecha) en el nombre: si la app se abre más
    // de una vez el mismo día, cada arranque genera su propio respaldo en
    // vez de pisar el anterior.
    const ahora = new Date()
    const fecha = ahora.toISOString().slice(0, 10)
    const hora = ahora.toTimeString().slice(0, 8).replace(/:/g, '-')
    const rutaBackup = path.join(carpetaBackups, `menteios_backup_completo_${fecha}_${hora}.zip`)

    generarZipRespaldo(rutaBackup)
    console.log('[Auto-Backup] Copia generada exitosamente en', rutaBackup)

    rotarBackupsAutomaticos(carpetaBackups)
  } catch (error) {
    console.error('[Auto-Backup] Error al generar la copia automática:', error)
  }
}

// Mantiene como máximo `MAX_RESPALDOS_AUTOMATICOS` archivos en la carpeta,
// eliminando los más viejos primero. Ordena por fecha de creación real del
// archivo (`birthtime`), no por nombre — así es robusto ante cualquier
// cambio futuro en el formato del nombre del respaldo.
function rotarBackupsAutomaticos(carpetaBackups) {
  const archivos = fs
    .readdirSync(carpetaBackups)
    .filter((nombre) => nombre.endsWith('.zip'))
    .map((nombre) => {
      const rutaCompleta = path.join(carpetaBackups, nombre)
      return { rutaCompleta, creado: fs.statSync(rutaCompleta).birthtime }
    })
    .sort((a, b) => a.creado - b.creado)

  const sobrantes = archivos.length - MAX_RESPALDOS_AUTOMATICOS
  if (sobrantes <= 0) return

  for (const { rutaCompleta } of archivos.slice(0, sobrantes)) {
    fs.unlinkSync(rutaCompleta)
    console.log('[Auto-Backup] Respaldo antiguo eliminado:', rutaCompleta)
  }
}

// --- Pacientes ------------------------------------------------------------
// Todo filtrado/escrito por `usuarioId` (el terapeuta logueado) — nadie ve
// ni toca pacientes de otra cuenta, ni siquiera adivinando un id por fuera
// de la UI, porque el WHERE/AND vive acá, en el único lugar que toca la
// base de datos.
export function getPacientes(usuarioId) {
  return db.prepare('SELECT * FROM pacientes WHERE usuario_id = ?').all(usuarioId)
}

export function addPaciente(paciente, usuarioId) {
  db.prepare(
    `INSERT INTO pacientes (id, nombre, edad, diagnostico, areaTrabajar, planesEjecucion, estado, telefono, costoCita, usuario_id)
     VALUES (@id, @nombre, @edad, @diagnostico, @areaTrabajar, @planesEjecucion, @estado, @telefono, @costoCita, @usuarioId)`,
  ).run({
    id: paciente.id,
    nombre: paciente.nombre,
    edad: paciente.edad ?? null,
    diagnostico: paciente.diagnostico ?? null,
    areaTrabajar: paciente.areaTrabajar ?? null,
    planesEjecucion: paciente.planesEjecucion ?? null,
    estado: paciente.estado ?? 'Activo',
    telefono: paciente.telefono ?? null,
    costoCita: paciente.costoCita ?? null,
    usuarioId,
  })
  return paciente
}

// El DELETE FROM pacientes dispara el ON DELETE CASCADE de `citas` — no
// hace falta borrar las citas del paciente a mano acá. El `AND usuario_id`
// es lo que evita que el id de un paciente ajeno borre algo aunque
// alguien lo mande a mano (bug o intento malicioso): si no es tuyo, el
// DELETE no encuentra filas y no hace nada.
export function deletePaciente(id, usuarioId) {
  db.prepare('DELETE FROM pacientes WHERE id = ? AND usuario_id = ?').run(id, usuarioId)
}

// --- Citas ------------------------------------------------------------------
// `citas` no tiene su propia columna `usuario_id` — pertenece a un
// paciente, y el paciente ya sabe de quién es. Filtrar/verificar siempre
// pasa por ese JOIN, así la propiedad de una cita nunca se puede
// desincronizar de la propiedad de su paciente.
//
// `pacienteNombre` y `telefono` no se guardan en `citas` (serían datos
// duplicados que podrían desincronizarse si el paciente cambia de nombre
// o de teléfono) — se traen con un JOIN a `pacientes` en cada lectura,
// igual que espera la UI (AgendaPanel usa `cita.telefono` para el botón
// de WhatsApp, las tablas usan `cita.pacienteNombre`).
export function getCitas(usuarioId) {
  return db
    .prepare(
      `SELECT
         citas.id,
         citas.pacienteId,
         citas.fecha,
         citas.hora,
         citas.tipoTerapia,
         citas.duracion,
         citas.estadoSesion,
         citas.notasClinicas,
         citas.monto,
         pacientes.nombre AS pacienteNombre,
         pacientes.telefono AS telefono
       FROM citas
       JOIN pacientes ON pacientes.id = citas.pacienteId
       WHERE pacientes.usuario_id = ?
       ORDER BY citas.fecha, citas.hora`,
    )
    .all(usuarioId)
}

export function addCita(cita, usuarioId) {
  // El paciente de la cita tiene que ser del mismo usuario que la está
  // creando — si no, ni se intenta el INSERT. Sin esto, alguien podría
  // agendar una cita para un pacienteId de otro terapeuta con solo
  // conocer/adivinar ese id.
  const paciente = db
    .prepare('SELECT id FROM pacientes WHERE id = ? AND usuario_id = ?')
    .get(cita.pacienteId, usuarioId)
  if (!paciente) {
    throw new Error('El paciente no existe o no pertenece a este usuario.')
  }

  db.prepare(
    `INSERT INTO citas (id, pacienteId, fecha, hora, tipoTerapia, duracion, estadoSesion, notasClinicas, monto)
     VALUES (@id, @pacienteId, @fecha, @hora, @tipoTerapia, @duracion, @estadoSesion, @notasClinicas, @monto)`,
  ).run({
    id: cita.id,
    pacienteId: cita.pacienteId,
    fecha: cita.fecha,
    hora: cita.hora ?? null,
    tipoTerapia: cita.tipoTerapia ?? null,
    duracion: cita.duracion ?? '50 min',
    estadoSesion: cita.estadoSesion ?? 'Pendiente',
    notasClinicas: cita.notasClinicas ?? '',
    monto: cita.monto ?? null,
  })
  return cita
}

export function deleteCita(id, usuarioId) {
  db.prepare(
    `DELETE FROM citas
     WHERE id = ?
       AND pacienteId IN (SELECT id FROM pacientes WHERE usuario_id = ?)`,
  ).run(id, usuarioId)
}
