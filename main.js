import { app, BrowserWindow, shell, ipcMain, dialog } from 'electron'
import crypto from 'node:crypto'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { generateWordBuffer, generatePdfFile } from './documentGenerator.js'
import {
  initDatabase,
  getPacientes,
  addPaciente,
  deletePaciente,
  getCitas,
  addCita,
  deleteCita,
  closeDatabase,
  runAutoBackup,
  generarZipRespaldo,
  restaurarDesdeZip,
  createUsuario,
  autenticarUsuario,
} from './database.js'

const __dirname = path.dirname(fileURLToPath(import.meta.url))

const isDev = !app.isPackaged
const devServerUrl = process.env.VITE_DEV_SERVER_URL ?? 'http://localhost:5173'

function createWindow() {
  const win = new BrowserWindow({
    width: 1280,
    height: 820,
    minWidth: 960,
    minHeight: 640,
    center: true,
    backgroundColor: '#ffffff',
    autoHideMenuBar: true,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      // false para poder usar `import` (ESM) en preload.js, igual que acá.
      // El renderer sigue sin acceso a Node: contextIsolation ya se encarga
      // de eso, que es la protección que realmente importa.
      sandbox: false,
    },
  })

  win.webContents.setWindowOpenHandler(({ url }) => {
    shell.openExternal(url)
    return { action: 'deny' }
  })

  if (isDev) {
    win.loadURL(devServerUrl)
    win.webContents.openDevTools({ mode: 'detach' })
  } else {
    win.loadFile(path.join(__dirname, '../dist/index.html'))
  }
}

// Nombre de archivo "de sistema": espacios a guion bajo para que el
// resultado (ej. "Hoja_de_seguimiento.docx") sea prolijo tanto en
// Descargas como en la carpeta que el usuario elija para la exportación
// en lote.
function nombreDeArchivo(machoteData, extension) {
  const base = (machoteData?.nombreArchivo || 'documento').trim().replace(/\s+/g, '_')
  return `${base}.${extension}`
}

// --- Handlers de IPC para Reportes (machotes clínicos) --------------------
// Cada uno devuelve un objeto { success, ... } — nunca un string/null
// suelto — para que el renderer distinga con claridad éxito de error
// real. La generación del contenido (docx/pdfkit) vive en
// documentGenerator.js; acá solo se coordina la escritura a disco, la
// apertura automática y el manejo de errores.
//
// Word y PDF ya no preguntan dónde guardar: se generan directo en
// Descargas (app.getPath('downloads')) — a diferencia de os.tmpdir(),
// esa carpeta persiste después de cerrar la app, así el usuario puede
// volver a encontrar el archivo aunque ya se haya abierto en Word/
// Vista Previa. Después de escribir el archivo, shell.openPath lo abre
// con la aplicación que macOS tenga asociada, para edición inmediata.
async function handleDownloadWord(_event, machoteData) {
  try {
    const filePath = path.join(app.getPath('downloads'), nombreDeArchivo(machoteData, 'docx'))
    const buffer = await generateWordBuffer(machoteData)
    fs.writeFileSync(filePath, buffer)

    const errorAlAbrir = await shell.openPath(filePath)
    if (errorAlAbrir) {
      console.warn('[menteios:download-word] Documento generado pero no se pudo abrir automáticamente:', errorAlAbrir)
    }

    console.log('[menteios:download-word] Documento generado en:', filePath)
    return { success: true, filePath }
  } catch (error) {
    console.error('[menteios:download-word] Error al generar el documento:', error)
    return { success: false, error: error.message }
  }
}

async function handleDownloadPdf(_event, machoteData) {
  try {
    const filePath = path.join(app.getPath('downloads'), nombreDeArchivo(machoteData, 'pdf'))
    await generatePdfFile(machoteData, filePath)

    const errorAlAbrir = await shell.openPath(filePath)
    if (errorAlAbrir) {
      console.warn('[menteios:download-pdf] Documento generado pero no se pudo abrir automáticamente:', errorAlAbrir)
    }

    console.log('[menteios:download-pdf] Documento generado en:', filePath)
    return { success: true, filePath }
  } catch (error) {
    console.error('[menteios:download-pdf] Error al generar el documento:', error)
    return { success: false, error: error.message }
  }
}

async function handleBulkExport(_event, arrayMachotes) {
  try {
    const result = await dialog.showOpenDialog({
      title: 'Selecciona la carpeta destino para exportar',
      properties: ['openDirectory', 'createDirectory'],
    })

    if (result.canceled || result.filePaths.length === 0) {
      console.log('[menteios:bulk-export] Cancelado por el usuario.')
      return { success: false, canceled: true }
    }

    const carpetaDestino = result.filePaths[0]

    // Exportación en lote genera un .docx por machote — el formato "oficial
    // editable" tiene más sentido para varios documentos a la vez que un
    // PDF por archivo; se puede sumar la versión PDF más adelante sin
    // tocar el resto de este handler.
    for (const machote of arrayMachotes) {
      const filePath = path.join(carpetaDestino, nombreDeArchivo(machote, 'docx'))
      const buffer = await generateWordBuffer(machote)
      fs.writeFileSync(filePath, buffer)
    }

    console.log(`[menteios:bulk-export] ${arrayMachotes.length} documento(s) exportado(s) a:`, carpetaDestino)
    return { success: true, folderPath: carpetaDestino, count: arrayMachotes.length }
  } catch (error) {
    console.error('[menteios:bulk-export] Error al exportar en lote:', error)
    return { success: false, error: error.message }
  }
}

// --- Handlers de IPC para Pacientes (persistencia real en SQLite) ---------
// Mismo formato de respuesta { success, ... } que el resto de canales: el
// renderer siempre distingue éxito real de error, nunca recibe un throw
// crudo por IPC. Todos reciben `usuarioId` — el terapeuta logueado — y lo
// pasan tal cual a database.js, que es quien de verdad filtra/escribe con
// ese id (acá no se toma ninguna decisión de seguridad, solo se reenvía).
async function handleGetPacientes(_event, usuarioId) {
  try {
    return { success: true, pacientes: getPacientes(usuarioId) }
  } catch (error) {
    console.error('[menteios:get-pacientes] Error al leer pacientes:', error)
    return { success: false, error: error.message }
  }
}

async function handleAddPaciente(_event, paciente, usuarioId) {
  try {
    addPaciente(paciente, usuarioId)
    return { success: true }
  } catch (error) {
    console.error('[menteios:add-paciente] Error al insertar paciente:', error)
    return { success: false, error: error.message }
  }
}

async function handleDeletePaciente(_event, id, usuarioId) {
  try {
    deletePaciente(id, usuarioId)
    return { success: true }
  } catch (error) {
    console.error('[menteios:delete-paciente] Error al eliminar paciente:', error)
    return { success: false, error: error.message }
  }
}

// --- Handlers de IPC para Citas (persistencia real en SQLite) -------------
async function handleGetCitas(_event, usuarioId) {
  try {
    return { success: true, citas: getCitas(usuarioId) }
  } catch (error) {
    console.error('[menteios:get-citas] Error al leer citas:', error)
    return { success: false, error: error.message }
  }
}

async function handleAddCita(_event, cita, usuarioId) {
  try {
    addCita(cita, usuarioId)
    return { success: true }
  } catch (error) {
    console.error('[menteios:add-cita] Error al insertar cita:', error)
    return { success: false, error: error.message }
  }
}

async function handleDeleteCita(_event, id, usuarioId) {
  try {
    deleteCita(id, usuarioId)
    return { success: true }
  } catch (error) {
    console.error('[menteios:delete-cita] Error al eliminar cita:', error)
    return { success: false, error: error.message }
  }
}

// Nombre por defecto del respaldo, con la fecha de hoy en formato
// YYYY-MM-DD para que varios respaldos del mismo día no se pisen entre sí
// sin preguntar (el diálogo de guardado igual deja elegir otro nombre).
function nombreDeBackupCompleto() {
  const fecha = new Date().toISOString().slice(0, 10)
  return `menteios_backup_completo_${fecha}.zip`
}

// --- Handlers de IPC para Respaldo/Restauración integral (DB + documentos) ---
// Ambos delegan la parte de compresión/descompresión en database.js
// (generarZipRespaldo/restaurarDesdeZip) — acá solo se coordina el diálogo
// nativo y el manejo de errores, igual que el resto de los canales.
async function handleExportDatabaseBackup() {
  try {
    const result = await dialog.showSaveDialog({
      title: 'Guardar Copia de Seguridad de Menteios',
      defaultPath: nombreDeBackupCompleto(),
      filters: [{ name: 'Copia de seguridad Menteios', extensions: ['zip'] }],
    })

    if (result.canceled || !result.filePath) {
      console.log('[menteios:export-database-backup] Cancelado por el usuario.')
      return { success: false, canceled: true }
    }

    // El archivo activo sigue abierto durante la copia — exportar es de
    // solo lectura sobre menteios.db y documentos/, no necesita cerrar la
    // conexión (a diferencia de importar, que sí sobreescribe el original).
    generarZipRespaldo(result.filePath)

    console.log('[menteios:export-database-backup] Copia de seguridad guardada en:', result.filePath)
    return { success: true, path: result.filePath }
  } catch (error) {
    console.error('[menteios:export-database-backup] Error al exportar el respaldo:', error)
    return { success: false, error: error.message }
  }
}

async function handleImportDatabaseBackup() {
  try {
    const result = await dialog.showOpenDialog({
      title: 'Selecciona la copia de seguridad de Menteios a restaurar',
      filters: [{ name: 'Copia de seguridad Menteios', extensions: ['zip'] }],
      properties: ['openFile'],
    })

    if (result.canceled || result.filePaths.length === 0) {
      console.log('[menteios:import-database-backup] Cancelado por el usuario.')
      return { success: false, canceled: true }
    }

    const origenZip = result.filePaths[0]

    // Paso crítico: cerrar la conexión activa ANTES de sobrescribir el
    // archivo. better-sqlite3 mantiene el descriptor (y su WAL/SHM si
    // aplica) abierto mientras `db` vive — pisarlo sin cerrar primero
    // puede corromper el archivo restaurado.
    closeDatabase()

    try {
      restaurarDesdeZip(origenZip)
    } finally {
      // Se reabre pase lo que pase, incluso si la restauración falló
      // (zip corrupto, disco lleno, permisos) — la app no puede quedarse
      // sin conexión a la base de datos.
      initDatabase()
    }

    console.log('[menteios:import-database-backup] Base de datos y documentos restaurados desde:', origenZip)
    return { success: true }
  } catch (error) {
    console.error('[menteios:import-database-backup] Error al restaurar el respaldo:', error)
    return { success: false, error: error.message }
  }
}

// --- Handlers de IPC para Autenticación local ------------------------------
// El id lo genera acá (no en database.js) para seguir el mismo patrón que
// pacientes/citas: la capa de persistencia recibe el registro ya armado,
// no decide identificadores por su cuenta.
async function handleAuthSignup(_event, { nombre, email, password }) {
  try {
    const id = crypto.randomUUID()
    const usuario = createUsuario({ id, nombre, email, password })
    return { success: true, user: usuario }
  } catch (error) {
    console.error('[menteios:auth-signup] Error al registrar usuario:', error)
    // La violación de UNIQUE en `email` es el caso esperable (ya existe
    // una cuenta con ese correo) — vale la pena distinguirlo del resto
    // para que el frontend pueda mostrar un mensaje claro en vez de uno
    // genérico de "algo salió mal".
    if (error.code === 'SQLITE_CONSTRAINT_UNIQUE') {
      return { success: false, error: 'Ya existe una cuenta con ese correo.' }
    }
    return { success: false, error: error.message }
  }
}

async function handleAuthLogin(_event, { email, password }) {
  try {
    const usuario = autenticarUsuario(email, password)
    if (!usuario) {
      return { success: false, error: 'Correo o contraseña incorrectos.' }
    }
    return { success: true, user: usuario }
  } catch (error) {
    console.error('[menteios:auth-login] Error al iniciar sesión:', error)
    return { success: false, error: error.message }
  }
}

app.whenReady().then(() => {
  initDatabase()

  // Sin `await`: corre en segundo plano y no retrasa la apertura de la
  // ventana. Sus propios errores ya quedan contenidos en su try/catch
  // interno — no hace falta un .catch() acá.
  runAutoBackup()

  createWindow()

  ipcMain.handle('menteios:download-word', handleDownloadWord)
  ipcMain.handle('menteios:download-pdf', handleDownloadPdf)
  ipcMain.handle('menteios:bulk-export', handleBulkExport)
  ipcMain.handle('menteios:get-pacientes', handleGetPacientes)
  ipcMain.handle('menteios:add-paciente', handleAddPaciente)
  ipcMain.handle('menteios:delete-paciente', handleDeletePaciente)
  ipcMain.handle('menteios:get-citas', handleGetCitas)
  ipcMain.handle('menteios:add-cita', handleAddCita)
  ipcMain.handle('menteios:delete-cita', handleDeleteCita)
  ipcMain.handle('menteios:export-database-backup', handleExportDatabaseBackup)
  ipcMain.handle('menteios:import-database-backup', handleImportDatabaseBackup)
  ipcMain.handle('menteios:auth-signup', handleAuthSignup)
  ipcMain.handle('menteios:auth-login', handleAuthLogin)

  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow()
  })
})

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit()
})
