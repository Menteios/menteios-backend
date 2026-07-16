import { contextBridge, ipcRenderer } from 'electron'

// Puente seguro entre el renderer (React) y el proceso principal. Con
// contextIsolation: true, el renderer nunca ve `ipcRenderer` ni ningún
// módulo de Node directamente — solo estos tres métodos de
// `window.menteiosAPI`, cada uno mapeado 1:1 a un canal `ipcMain.handle`
// en electron/main.js. `invoke` devuelve una Promise con la respuesta del
// proceso principal (ej. la ruta que eligió el usuario, o null si canceló).
contextBridge.exposeInMainWorld('menteiosAPI', {
  downloadWord: (machoteData) => ipcRenderer.invoke('menteios:download-word', machoteData),
  downloadPdf: (machoteData) => ipcRenderer.invoke('menteios:download-pdf', machoteData),
  bulkExport: (arrayMachotes) => ipcRenderer.invoke('menteios:bulk-export', arrayMachotes),
  // `usuarioId` viaja como segundo argumento en todos estos — es el id
  // del terapeuta logueado (App.jsx lo saca de `usuarioActual.id`), y es
  // lo que database.js usa para filtrar/escribir solo lo que le
  // pertenece a esa cuenta.
  getPacientes: (usuarioId) => ipcRenderer.invoke('menteios:get-pacientes', usuarioId),
  addPaciente: (paciente, usuarioId) => ipcRenderer.invoke('menteios:add-paciente', paciente, usuarioId),
  deletePaciente: (id, usuarioId) => ipcRenderer.invoke('menteios:delete-paciente', id, usuarioId),
  getCitas: (usuarioId) => ipcRenderer.invoke('menteios:get-citas', usuarioId),
  addCita: (cita, usuarioId) => ipcRenderer.invoke('menteios:add-cita', cita, usuarioId),
  deleteCita: (id, usuarioId) => ipcRenderer.invoke('menteios:delete-cita', id, usuarioId),
  exportBackup: () => ipcRenderer.invoke('menteios:export-database-backup'),
  importBackup: () => ipcRenderer.invoke('menteios:import-database-backup'),
  // Firma "aplanada" (argumentos sueltos, no un objeto) para que React
  // llame `authLogin(email, password)` directo desde el submit del
  // formulario — adentro se arma el objeto que espera el canal IPC.
  authSignup: (nombre, email, password) => ipcRenderer.invoke('menteios:auth-signup', { nombre, email, password }),
  authLogin: (email, password) => ipcRenderer.invoke('menteios:auth-login', { email, password }),
})
