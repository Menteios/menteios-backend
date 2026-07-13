# menteios-backend

Proceso principal de Electron y capa de persistencia (SQLite vía
`better-sqlite3`) de Menteios: `main.js`, `preload.js`, `database.js` y
`documentGenerator.js`.

Este repo se consume como submódulo de git dentro de
[menteios-frontend](https://github.com/Menteios/menteios-frontend), montado
en la ruta `electron/`. Las dependencias de npm (`electron`, `better-sqlite3`,
`docx`, `pdfkit`) viven en el `package.json` de menteios-frontend — Node
resuelve `node_modules` subiendo por los directorios padre, así que el código
de acá los encuentra sin necesitar su propio `package.json`.

## Actualizar el submódulo en menteios-frontend

```bash
cd menteios-frontend/electron
git pull origin main
cd ..
git add electron
git commit -m "Actualiza el submódulo de backend"
```
