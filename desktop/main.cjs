'use strict';

/**
 * KasBOS — Electron main process.
 *
 * Tugas:
 *  - Menyiapkan backend Laravel yang writable di %APPDATA%\KasBOS (mode terpasang)
 *  - Menjalankan migrasi database lokal
 *  - Menjalankan runtime PHP bawaan sebagai server HTTP lokal (127.0.0.1, port acak)
 *  - Menampilkan aplikasi di BrowserWindow dan mematikan server saat keluar
 *
 * Data ARKAS tetap aman dan tidak diubah oleh proses ini.
 */

const { app, BrowserWindow, Menu, dialog, shell, ipcMain, screen } = require('electron');
const { spawn, spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const http = require('http');
const https = require('https');
const net = require('net');
const os = require('os');
const path = require('path');
const { buildZip, readZip } = require('./zip.cjs');

const APP_FOLDER = 'KasBOS';
const LEGACY_APP_FOLDER = 'LAPBOS';
const isDev = !app.isPackaged;

app.setName(APP_FOLDER);
// Pindahkan data dari folder versi lama (LAPBOS) bila folder KasBOS belum ada.
try {
  const appDataRoot = app.getPath('appData');
  const newUserData = path.join(appDataRoot, APP_FOLDER);
  const legacyUserData = path.join(appDataRoot, LEGACY_APP_FOLDER);
  if (!fs.existsSync(newUserData) && fs.existsSync(legacyUserData)) {
    try {
      fs.renameSync(legacyUserData, newUserData);
    } catch {
      fs.cpSync(legacyUserData, newUserData, { recursive: true });
    }
  }
} catch {
  // abaikan kegagalan migrasi; aplikasi tetap berjalan dengan data baru
}
app.setPath('userData', path.join(app.getPath('appData'), APP_FOLDER));

// Aplikasi hanya memuat 127.0.0.1. Deteksi proxy sistem (WPAD/PAC) pada start
// pertama bisa menahan permintaan 20-30 detik sebelum gagal, jadi proxy dimatikan.
app.commandLine.appendSwitch('no-proxy-server');
app.commandLine.appendSwitch('proxy-bypass-list', '<-loopback>');

/** @type {import('child_process').ChildProcess | null} */
let phpChild = null;
/** @type {number | null} */
let phpLogFd = null;
/** @type {BrowserWindow | null} */
let mainWindow = null;
/** @type {BrowserWindow | null} */
let splashWindow = null;

// ---------------------------------------------------------------------------
// Lokasi berkas
// ---------------------------------------------------------------------------

function resolvePaths() {
  const userData = app.getPath('userData');
  const backendSource = isDev
    ? path.join(__dirname, '..', 'backend')
    : path.join(process.resourcesPath, 'backend');

  let phpExe;
  let phpIniArgs = [
    '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.memory_consumption=128',
    '-d', 'opcache.interned_strings_buffer=16',
    '-d', 'opcache.max_accelerated_files=20000',
    '-d', 'realpath_cache_size=4096K',
    '-d', 'realpath_cache_ttl=600',
  ];
  if (isDev) {
    const candidates = [
      process.env.KasBOS_PHP,
      path.join(__dirname, 'php-runtime', 'php.exe'),
    ].filter(Boolean);
    phpExe = candidates.find((candidate) => fs.existsSync(candidate)) || 'php';
  } else {
    phpExe = path.join(process.resourcesPath, 'php', 'php.exe');
  }

  const backendDir = isDev ? backendSource : path.join(userData, 'app');
  const logDir = path.join(userData, 'logs');
  const dbPath = path.join(backendDir, 'database', 'database.sqlite');

  return { userData, backendSource, phpExe, phpIniArgs, backendDir, dbPath, logDir };
}

function ensureStorageDirs(backendDir) {
  const dirs = [
    'bootstrap/cache',
    'database',
    'public/uploads',
    'storage/app/private',
    'storage/app/public',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/testing',
    'storage/framework/views',
    'storage/logs',
  ];
  for (const dir of dirs) {
    fs.mkdirSync(path.join(backendDir, dir), { recursive: true });
  }
}

function clearCompiledFiles(backendDir) {
  for (const dir of ['bootstrap/cache', 'storage/framework/views']) {
    const full = path.join(backendDir, dir);
    if (!fs.existsSync(full)) continue;
    for (const name of fs.readdirSync(full)) {
      if (name.endsWith('.php')) {
        try {
          fs.unlinkSync(path.join(full, name));
        } catch {
          // abaikan berkas yang sedang terkunci
        }
      }
    }
  }
}

/**
 * Sidik jari isi backend (path + ukuran + waktu ubah) agar pembaruan berkas
 * backend pada versi aplikasi yang sama tetap memicu penyalinan ulang.
 */
function backendFingerprint(root) {
  const hash = crypto.createHash('sha1');
  const entries = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'artisan', 'composer.json'];
  const skipDirs = new Set(['node_modules', 'storage', 'uploads', '.git']);

  const add = (full) => {
    try {
      const st = fs.statSync(full);
      hash.update(path.relative(root, full).split(path.sep).join('/'));
      hash.update('\0' + st.size + ':' + Math.floor(st.mtimeMs) + '\n');
    } catch {
      // lewati berkas yang tidak dapat dibaca
    }
  };

  const walk = (dir) => {
    let list;
    try {
      list = fs.readdirSync(dir, { withFileTypes: true });
    } catch {
      return;
    }
    list.sort((a, b) => a.name.localeCompare(b.name));
    for (const item of list) {
      if (item.name.startsWith('.')) continue;
      const full = path.join(dir, item.name);
      if (item.isDirectory()) {
        if (!skipDirs.has(item.name)) walk(full);
      } else if (item.isFile()) {
        add(full);
      }
    }
  };

  for (const rel of entries) {
    const full = path.join(root, rel);
    try {
      if (fs.statSync(full).isDirectory()) walk(full);
      else add(full);
    } catch {
      // bagian tidak ada pada build ini
    }
  }

  return hash.digest('hex').slice(0, 16);
}

/**
 * Salin backend ke folder writable saat pertama kali / setelah versi berubah.
 * Data lokal (database.sqlite, logo upload, storage) tidak ditimpa.
 */
function seedStamp() {
  let stamp = app.getVersion();
  if (!isDev) {
    const source = path.join(process.resourcesPath, 'backend');
    try {
      stamp += '-' + fs.statSync(path.join(source, 'composer.lock')).mtimeMs;
    } catch {
      // composer.lock tidak ditemukan; pakai versi aplikasi saja
    }
    stamp += '-' + backendFingerprint(source);
  }
  return stamp;
}

function backendNeedsSeed(backendDir) {
  try {
    return fs.readFileSync(path.join(backendDir, '.seed-version'), 'utf8').trim() !== seedStamp();
  } catch {
    return true;
  }
}

/**
 * Salin backend ke folder writable saat pertama kali / setelah versi berubah.
 * Data lokal (database.sqlite, logo upload, storage) tidak ditimpa.
 */
function seedBackend(paths) {
  const markerPath = path.join(paths.backendDir, '.seed-version');
  const stamp = seedStamp();

  if (!backendNeedsSeed(paths.backendDir)) {
    return false;
  }

  const preservePrefixes = [
    '.env',
    'database/database.sqlite',
    'public/uploads',
    'storage/logs',
    'storage/framework/cache',
    'storage/framework/sessions',
    'storage/framework/views',
    'node_modules',
    'vendor',
    'tests',
    '.git',
  ];

  fs.mkdirSync(paths.backendDir, { recursive: true });
  fs.cpSync(paths.backendSource, paths.backendDir, {
    recursive: true,
    force: true,
    filter: (src) => {
      const rel = path.relative(paths.backendSource, src).split(path.sep).join('/');
      if (rel === '') return true;
      if (rel === 'phpunit.xml' || rel.startsWith('.env')) return false;
      return !preservePrefixes.some((prefix) => rel === prefix || rel.startsWith(prefix + '/'));
    },
  });

  // Folder vendor (ribuan berkas) dipakai bersama lewat junction agar proses
  // penyalinan backend saat instalasi/pembaruan jauh lebih cepat.
  const sourceVendor = path.join(paths.backendSource, 'vendor');
  const destVendor = path.join(paths.backendDir, 'vendor');
  if (fs.existsSync(sourceVendor)) {
    try {
      let existing = null;
      try {
        existing = fs.lstatSync(destVendor);
      } catch {
        existing = null;
      }
      if (existing) {
        if (existing.isSymbolicLink()) {
          try {
            fs.unlinkSync(destVendor);
          } catch {
            fs.rmdirSync(destVendor);
          }
        } else {
          fs.rmSync(destVendor, { recursive: true, force: true, maxRetries: 3, retryDelay: 100 });
        }
      }
      fs.symlinkSync(sourceVendor, destVendor, 'junction');
    } catch {
      // Bila junction tidak diizinkan sistem, salin vendor sekali saja.
      try {
        fs.rmSync(destVendor, { recursive: true, force: true, maxRetries: 3, retryDelay: 100 });
      } catch {
        // abaikan
      }
      fs.cpSync(sourceVendor, destVendor, { recursive: true, force: true });
    }
  }

  ensureStorageDirs(paths.backendDir);
  clearCompiledFiles(paths.backendDir);
  fs.writeFileSync(markerPath, stamp, 'utf8');

  return true;
}

function getAppKey(userData) {
  const keyPath = path.join(userData, 'app.key');
  try {
    const existing = fs.readFileSync(keyPath, 'utf8').trim();
    if (existing !== '') return existing;
  } catch {
    // buat baru
  }
  const key = 'base64:' + crypto.randomBytes(32).toString('base64');
  fs.mkdirSync(userData, { recursive: true });
  fs.writeFileSync(keyPath, key, { encoding: 'utf8', mode: 0o600 });
  return key;
}

function buildEnv(paths, baseUrl) {
  return {
    ...process.env,
    APP_NAME: 'KasBOS',
    APP_ENV: 'production',
    APP_KEY: getAppKey(paths.userData),
    APP_DEBUG: 'false',
    APP_URL: baseUrl,
    APP_LOCALE: 'id',
    APP_FALLBACK_LOCALE: 'en',
    APP_TIMEZONE: 'Asia/Jakarta',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: paths.dbPath,
    SESSION_DRIVER: 'file',
    SESSION_LIFETIME: '480',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    BROADCAST_CONNECTION: 'log',
    MAIL_MAILER: 'log',
    FILESYSTEM_DISK: 'local',
    LOG_CHANNEL: 'single',
    LOG_LEVEL: 'warning',
  };
}

// ---------------------------------------------------------------------------
// Server PHP
// ---------------------------------------------------------------------------

function findFreePort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer();
    server.unref();
    server.once('error', reject);
    server.listen(0, '127.0.0.1', () => {
      const address = server.address();
      const port = typeof address === 'object' && address ? address.port : 0;
      server.close(() => (port ? resolve(port) : reject(new Error('Gagal mendapatkan port lokal.'))));
    });
  });
}

function waitForInstalledBackend(paths) {
  const uiLog = path.join(paths.logDir, 'ui.log');
  const ready = () =>
    fs.existsSync(paths.phpExe) &&
    fs.existsSync(path.join(paths.backendSource, 'artisan')) &&
    fs.existsSync(path.join(paths.backendSource, 'vendor', 'autoload.php'));
  if (ready()) return Promise.resolve(true);

  appendLog(uiLog, `[${new Date().toISOString()}] berkas aplikasi belum lengkap; menunggu installer/pembaruan selesai`);
  const deadline = Date.now() + 10 * 60 * 1000;
  return new Promise((resolve) => {
    const timer = setInterval(() => {
      if (ready()) {
        clearInterval(timer);
        appendLog(uiLog, `[${new Date().toISOString()}] berkas aplikasi lengkap`);
        resolve(true);
      } else if (Date.now() >= deadline) {
        clearInterval(timer);
        appendLog(uiLog, `[${new Date().toISOString()}] menunggu berkas aplikasi melewati batas waktu`);
        resolve(false);
      }
    }, 1000);
  });
}

function appendLog(logPath, text) {
  try {
    fs.appendFileSync(logPath, String(text) + '\n', 'utf8');
  } catch {
    // abaikan kegagalan penulisan log
  }
}

function tailFile(file, maxLines = 25) {
  try {
    const content = fs.readFileSync(file, 'utf8').trim();
    if (content === '') return '';
    return content.split(/\r?\n/).slice(-maxLines).join('\n');
  } catch {
    return '';
  }
}

function runMigrations(paths, env) {
  const logPath = path.join(paths.logDir, 'migrate.log');
  const result = spawnSync(
    paths.phpExe,
    ['artisan', 'migrate', '--force', '--no-interaction'],
    {
      cwd: paths.backendDir,
      env,
      encoding: 'utf8',
      windowsHide: true,
      timeout: 90000,
    }
  );

  const output = `${result.stdout || ''}${result.stderr || ''}`.trim();
  appendLog(logPath, `\n[${new Date().toISOString()}] migrate (status ${result.status})\n${output}`);

  if (result.error) {
    throw new Error('Gagal menjalankan migrasi database lokal: ' + result.error.message);
  }
  if (result.status !== 0) {
    throw new Error(
      'Migrasi database lokal gagal (kode ' + result.status + ').\n' + output.slice(-800)
    );
  }
}

function migrationsStamp(backendDir) {
  const hash = crypto.createHash('sha1');
  const dir = path.join(backendDir, 'database', 'migrations');
  let files = [];
  try {
    files = fs.readdirSync(dir).filter((name) => name.endsWith('.php')).sort();
  } catch {
    files = [];
  }
  for (const name of files) {
    try {
      const st = fs.statSync(path.join(dir, name));
      hash.update(name + ':' + st.size + ':' + Math.floor(st.mtimeMs) + '\n');
    } catch {
      // lewati berkas migrasi yang tidak terbaca
    }
  }
  return app.getVersion() + '-' + hash.digest('hex').slice(0, 16);
}

function migrationsUpToDate(paths) {
  try {
    if (!fs.existsSync(paths.dbPath) || fs.statSync(paths.dbPath).size === 0) return false;
    const marker = fs.readFileSync(path.join(paths.userData, 'migrate-stamp'), 'utf8').trim();
    return marker === migrationsStamp(paths.backendDir);
  } catch {
    return false;
  }
}

function markMigrationsDone(paths) {
  try {
    fs.writeFileSync(path.join(paths.userData, 'migrate-stamp'), migrationsStamp(paths.backendDir), 'utf8');
  } catch {
    // abaikan kegagalan penanda; migrasi akan diperiksa lagi saat aplikasi dibuka
  }
}

function startPhpServer(paths, port, env) {
  ensureStorageDirs(paths.backendDir);

  const phpLog = path.join(paths.logDir, 'php.log');
  try {
    const stat = fs.statSync(phpLog);
    if (stat.size > 3 * 1024 * 1024) fs.truncateSync(phpLog, 0);
  } catch {
    // log belum ada
  }
  phpLogFd = fs.openSync(phpLog, 'a');

  const serverScript = path.join(
    paths.backendDir,
    'vendor',
    'laravel',
    'framework',
    'src',
    'Illuminate',
    'Foundation',
    'resources',
    'server.php'
  );

  const args = [
    ...paths.phpIniArgs,
    '-S',
    `127.0.0.1:${port}`,
    '-t',
    path.join(paths.backendDir, 'public'),
    serverScript,
  ];

  phpChild = spawn(paths.phpExe, args, {
    cwd: path.join(paths.backendDir, 'public'),
    env,
    stdio: ['ignore', phpLogFd, phpLogFd],
    windowsHide: true,
  });

  phpChild.on('error', (error) => {
    appendLog(path.join(paths.logDir, 'php.log'), `[spawn error] ${error.message}`);
  });
  phpChild.on('exit', (code, signal) => {
    appendLog(path.join(paths.logDir, 'php.log'), `[exit] code=${code} signal=${signal}`);
    phpChild = null;
  });

  return phpLog;
}

function waitForServer(port, paths, timeoutMs) {
  const deadline = Date.now() + timeoutMs;

  return new Promise((resolve, reject) => {
    let settled = false;

    const fail = (error) => {
      if (settled) return;
      settled = true;
      reject(error);
    };
    const succeed = () => {
      if (settled) return;
      settled = true;
      resolve();
    };

    const attempt = () => {
      if (settled) return;
      if (phpChild === null) {
        fail(new Error('Server PHP berhenti sebelum siap.\n' + tailFile(path.join(paths.logDir, 'php.log'))));
        return;
      }

      let done = false;
      const retry = () => {
        if (done || settled) return;
        done = true;
        socket.destroy();
        if (Date.now() > deadline) {
          fail(new Error('Server lokal tidak merespons dalam batas waktu.\n' + tailFile(path.join(paths.logDir, 'php.log'))));
          return;
        }
        setTimeout(attempt, 80);
      };

      const socket = net.createConnection({ host: '127.0.0.1', port });
      socket.setTimeout(1000, retry);
      socket.once('connect', () => {
        if (done || settled) return;
        done = true;
        socket.end();
        succeed();
      });
      socket.once('error', retry);
    };

    attempt();
  });
}

function stopPhpServer() {
  if (phpChild && phpChild.pid) {
    const pid = phpChild.pid;
    try {
      spawnSync('taskkill', ['/pid', String(pid), '/T', '/F'], { windowsHide: true });
    } catch {
      try {
        phpChild.kill();
      } catch {
        // proses sudah berhenti
      }
    }
  }
  phpChild = null;

  if (phpLogFd !== null) {
    try {
      fs.closeSync(phpLogFd);
    } catch {
      // abaikan
    }
    phpLogFd = null;
  }
}

// ---------------------------------------------------------------------------
// Pembaruan aplikasi (kanal rilis resmi KasBOS)
// ---------------------------------------------------------------------------

const UPDATE_USER_AGENT = 'KasBOS-Updater';
const UPDATE_MANIFEST_ASSET = 'kasbos-update.json';

function updatePaths() {
  const userData = app.getPath('userData');
  return {
    statusFile: path.join(userData, 'update-status.json'),
    channelFile: path.join(userData, 'update-channel.json'),
    tempDir: path.join(os.tmpdir(), 'kasbos-update'),
  };
}

function updateRepo() {
  const envRepo = (process.env.KasBOS_UPDATE_REPO || '').trim();
  if (envRepo) return envRepo;
  try {
    const pkg = require(path.join(__dirname, 'package.json'));
    const configured = pkg && pkg.kasbos && typeof pkg.kasbos.updateRepo === 'string' ? pkg.kasbos.updateRepo.trim() : '';
    if (configured) return configured;
  } catch {
    // pakai bawaan
  }
  return 'Mukhamadirfan1997/KasBOS';
}

function updateChannel() {
  const envChannel = (process.env.KasBOS_UPDATE_CHANNEL || '').trim().toLowerCase();
  if (envChannel === 'beta' || envChannel === 'stable') return envChannel;
  try {
    const saved = JSON.parse(fs.readFileSync(updatePaths().channelFile, 'utf8'));
    if (saved && (saved.channel === 'beta' || saved.channel === 'stable')) return saved.channel;
  } catch {
    // gunakan default
  }
  return 'stable';
}

function readUpdateStatus() {
  try {
    return JSON.parse(fs.readFileSync(updatePaths().statusFile, 'utf8'));
  } catch {
    return null;
  }
}

function writeUpdateStatus(patch) {
  const file = updatePaths().statusFile;
  const next = { ...(readUpdateStatus() || {}), ...patch, updatedAt: new Date().toISOString() };
  try {
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, JSON.stringify(next, null, 2), 'utf8');
  } catch {
    // abaikan kegagalan penulisan status
  }
  return next;
}

function broadcastUpdateProgress(payload) {
  for (const win of BrowserWindow.getAllWindows()) {
    if (!win.isDestroyed()) {
      try {
        win.webContents.send('kasbos:update-progress', payload);
      } catch {
        // abaikan jendela yang sudah tertutup
      }
    }
  }
}

// Bila proses sebelumnya berhenti di tahap "installing" (mis. peluncur
// installer ikut tertutup bersama aplikasi), jangan biarkan status menggantung.
function reconcileStaleUpdateStatus() {
  const status = readUpdateStatus();
  if (!status || status.stage !== 'installing') return;
  const current = app.getVersion();
  if (status.latestVersion && compareVersions(current, status.latestVersion) >= 0) {
    writeUpdateStatus({
      stage: 'done',
      currentVersion: current,
      message: 'Pembaruan selesai dipasang.',
    });
    return;
  }
  writeUpdateStatus({
    stage: 'failed',
    currentVersion: current,
    message: 'Pembaruan sebelumnya tidak selesai dijalankan. Silakan periksa pembaruan lagi untuk mencoba memasang ulang.',
  });
}

function compareVersions(a, b) {
  const parse = (v) => String(v || '').replace(/^v/i, '').split(/[.+-]/).map((n) => parseInt(n, 10) || 0);
  const pa = parse(a);
  const pb = parse(b);
  for (let i = 0; i < 3; i++) {
    const da = pa[i] || 0;
    const db = pb[i] || 0;
    if (da !== db) return da > db ? 1 : -1;
  }
  return 0;
}

function httpGetBuffer(url, redirectsLeft = 6, timeoutMs = 30000) {
  return new Promise((resolve, reject) => {
    let parsed;
    try {
      parsed = new URL(url);
    } catch {
      reject(new Error('URL tidak valid: ' + url));
      return;
    }
    if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
      reject(new Error('Protokol URL tidak didukung: ' + parsed.protocol));
      return;
    }

    const req = https.get(
      url,
      {
        headers: { 'User-Agent': UPDATE_USER_AGENT, Accept: 'application/vnd.github+json, application/octet-stream, */*' },
        timeout: timeoutMs,
      },
      (res) => {
        const status = res.statusCode || 0;
        if (status >= 300 && status < 400 && res.headers.location) {
          res.resume();
          if (redirectsLeft <= 0) {
            reject(new Error('Terlalu banyak pengalihan saat mengunduh.'));
            return;
          }
          const nextUrl = new URL(res.headers.location, url).toString();
          httpGetBuffer(nextUrl, redirectsLeft - 1, timeoutMs).then(resolve, reject);
          return;
        }
        if (status !== 200) {
          res.resume();
          const error = new Error('Permintaan gagal (HTTP ' + status + ') untuk ' + url);
          error.status = status;
          reject(error);
          return;
        }
        const chunks = [];
        let received = 0;
        res.on('data', (chunk) => {
          chunks.push(chunk);
          received += chunk.length;
        });
        res.on('end', () => resolve({ buffer: Buffer.concat(chunks), received }));
      }
    );
    req.on('timeout', () => {
      req.destroy(new Error('Waktu permintaan habis.'));
    });
    req.on('error', reject);
  });
}

async function fetchJson(url) {
  const { buffer } = await httpGetBuffer(url);
  try {
    return JSON.parse(buffer.toString('utf8'));
  } catch {
    throw new Error('Respons bukan JSON yang valid dari ' + url);
  }
}

function downloadToFile(url, dest, expectedSize, onProgress) {
  return new Promise((resolve, reject) => {
    let parsed;
    try {
      parsed = new URL(url);
    } catch {
      reject(new Error('URL unduhan tidak valid.'));
      return;
    }
    if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
      reject(new Error('Protokol unduhan tidak didukung.'));
      return;
    }

    let redirectsLeft = 6;
    let received = 0;

    const request = (target) => {
      const req = https.get(
        target,
        { headers: { 'User-Agent': UPDATE_USER_AGENT, Accept: 'application/octet-stream, */*' }, timeout: 60000 },
        (res) => {
          const status = res.statusCode || 0;
          if (status >= 300 && status < 400 && res.headers.location) {
            res.resume();
            if (redirectsLeft <= 0) {
              reject(new Error('Terlalu banyak pengalihan saat mengunduh.'));
              return;
            }
            redirectsLeft -= 1;
            request(new URL(res.headers.location, target).toString());
            return;
          }
          if (status !== 200) {
            res.resume();
            reject(new Error('Unduhan gagal (HTTP ' + status + ').'));
            return;
          }

          fs.mkdirSync(path.dirname(dest), { recursive: true });
          const output = fs.createWriteStream(dest);
          res.on('data', (chunk) => {
            received += chunk.length;
            if (onProgress) onProgress(received, expectedSize);
          });
          res.pipe(output);
          output.on('finish', () => {
            output.close(() => resolve(received));
          });
          output.on('error', reject);
          res.on('error', reject);
        }
      );
      req.on('timeout', () => req.destroy(new Error('Waktu unduhan habis.')));
      req.on('error', reject);
    };

    request(url);
  });
}

function sha256File(file) {
  return new Promise((resolve, reject) => {
    const hash = crypto.createHash('sha256');
    const stream = fs.createReadStream(file);
    stream.on('data', (chunk) => hash.update(chunk));
    stream.on('error', reject);
    stream.on('end', () => resolve(hash.digest('hex')));
  });
}

async function pickRelease(repo, channel) {
  if (channel === 'beta') {
    const list = await fetchJson(`https://api.github.com/repos/${repo}/releases?per_page=20`);
    if (!Array.isArray(list)) throw new Error('Daftar rilis beta tidak valid.');
    const found = list.find((r) => r && !r.draft && r.assets && r.assets.length > 0);
    if (!found) throw new Error('Belum ada rilis beta yang tersedia.');
    return found;
  }
  return fetchJson(`https://api.github.com/repos/${repo}/releases/latest`);
}

async function checkForUpdate() {
  const currentVersion = app.getVersion();
  const repo = updateRepo();
  const channel = updateChannel();

  writeUpdateStatus({ stage: 'checking', currentVersion, channel });
  broadcastUpdateProgress({ stage: 'checking' });

  let release;
  try {
    release = await pickRelease(repo, channel);
  } catch (error) {
    const status = Number(error && error.status) || 0;
    const raw = error && error.message ? error.message : String(error);
    const belumAdaRilis = status === 404 || /Belum ada rilis beta/.test(raw);

    if (belumAdaRilis) {
      const pesan = 'Belum ada pembaruan yang tersedia saat ini. Anda sudah menggunakan versi terbaru KasBOS.';
      writeUpdateStatus({
        stage: 'up-to-date',
        currentVersion,
        latestVersion: currentVersion,
        message: pesan,
      });
      broadcastUpdateProgress({ stage: 'up-to-date', latestVersion: currentVersion });
      return {
        available: false,
        currentVersion,
        latestVersion: currentVersion,
        tag: '',
        notes: pesan,
        channel,
        repo,
        asset: { name: '', url: '', sha256: '', size: 0 },
      };
    }

    let pesan = 'Tidak dapat memeriksa pembaruan. Periksa koneksi internet Anda lalu coba lagi.';
    if (status === 403 || status === 429) {
      pesan = 'Layanan pembaruan sedang sibuk. Silakan coba beberapa saat lagi.';
    } else if (status >= 500) {
      pesan = 'Layanan pembaruan sedang mengalami gangguan. Silakan coba beberapa saat lagi.';
    }

    writeUpdateStatus({ stage: 'failed', message: pesan });
    broadcastUpdateProgress({ stage: 'failed', message: pesan });
    throw new Error(pesan);
  }

  if (!release || !Array.isArray(release.assets)) {
    const message = 'Data pembaruan belum lengkap. Silakan coba lagi beberapa saat lagi.';
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  const assets = release.assets;
  const findAsset = (name) => assets.find((a) => String(a.name || '').toLowerCase() === String(name).toLowerCase());
  const tag = String(release.tag_name || '').replace(/^v/i, '');
  let manifest = null;
  let manifestAsset = findAsset(UPDATE_MANIFEST_ASSET) || findAsset('lapbos-update.json');
  if (manifestAsset && manifestAsset.browser_download_url) {
    try {
      const { buffer } = await httpGetBuffer(manifestAsset.browser_download_url);
      manifest = JSON.parse(buffer.toString('utf8'));
    } catch {
      manifest = null;
    }
  }

  let targetVersion = '';
  let coreAsset = null;
  let sha256 = '';
  let size = 0;
  let notes = String(release.body || '').trim();

  if (manifest && manifest.schema === 1 && manifest.core && manifest.assets && manifest.assets.core) {
    targetVersion = String(manifest.core).replace(/^v/i, '');
    const meta = manifest.assets.core;
    coreAsset = findAsset(meta.name) || assets.find((a) => /^(KasBOS|LAPBOS)-Setup-.*\.exe$/i.test(String(a.name || '')));
    sha256 = String(meta.sha256 || '').toLowerCase();
    size = Number(meta.size) || (coreAsset ? Number(coreAsset.size) || 0 : 0);
  } else {
    // Mode legacy: hanya installer KasBOS-Setup-*.exe (tanpa manifest).
    targetVersion = tag;
    coreAsset = assets.find((a) => /^(KasBOS|LAPBOS)-Setup-.*\.exe$/i.test(String(a.name || '')));
    if (coreAsset) {
      size = Number(coreAsset.size) || 0;
      const sums = assets.find((a) => /SHA256SUMS/i.test(String(a.name || '')));
      if (sums && sums.browser_download_url) {
        try {
          const { buffer } = await httpGetBuffer(sums.browser_download_url);
          const line = buffer
            .toString('utf8')
            .split(/\r?\n/)
            .find((l) => l.toLowerCase().includes(String(coreAsset.name).toLowerCase()));
          if (line) sha256 = (line.match(/[a-f0-9]{64}/i) || [''])[0].toLowerCase();
        } catch {
          // checksum tidak tersedia
        }
      }
    }
  }

  if (!coreAsset || !coreAsset.browser_download_url) {
    const message = 'Pembaruan yang tersedia belum siap dipasang. Silakan coba lagi beberapa saat lagi.';
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  const available = targetVersion !== '' && compareVersions(targetVersion, currentVersion) > 0;
  const result = {
    available,
    currentVersion,
    latestVersion: targetVersion || currentVersion,
    tag: String(release.tag_name || ''),
    notes,
    channel,
    repo,
    asset: {
      name: String(coreAsset.name),
      url: String(coreAsset.browser_download_url),
      sha256,
      size,
    },
  };

  writeUpdateStatus({
    stage: available ? 'available' : 'up-to-date',
    currentVersion,
    latestVersion: result.latestVersion,
    message: available ? 'Pembaruan tersedia.' : 'Aplikasi sudah versi terbaru.',
  });
  broadcastUpdateProgress({ stage: available ? 'available' : 'up-to-date', latestVersion: result.latestVersion });
  return result;
}

async function installUpdate() {
  const info = await checkForUpdate();
  if (!info.available) {
    throw new Error('Aplikasi sudah menggunakan versi terbaru. Tidak ada pembaruan yang perlu dipasang.');
  }
  if (!info.asset.sha256) {
    throw new Error('Pembaruan belum dapat dipasang karena informasi keamanan berkas belum tersedia. Silakan coba lagi nanti.');
  }

  const paths = updatePaths();
  const target = path.join(paths.tempDir, info.asset.name);
  fs.mkdirSync(paths.tempDir, { recursive: true });

  writeUpdateStatus({
    stage: 'downloading',
    currentVersion: info.currentVersion,
    latestVersion: info.latestVersion,
    message: 'Mengunduh installer...',
  });
  broadcastUpdateProgress({ stage: 'downloading', latestVersion: info.latestVersion });

  let lastPercent = -1;
  const received = await downloadToFile(info.asset.url, target, info.asset.size, (done, total) => {
    if (total > 0) {
      const percent = Math.min(100, Math.round((done / total) * 100));
      if (percent !== lastPercent && (percent % 2 === 0 || percent === 100)) {
        lastPercent = percent;
        broadcastUpdateProgress({ stage: 'downloading', percent, latestVersion: info.latestVersion });
      }
    }
  });

  writeUpdateStatus({ stage: 'verifying', message: 'Memverifikasi installer...' });
  broadcastUpdateProgress({ stage: 'verifying' });

  if (info.asset.size > 0 && received !== info.asset.size) {
    try { fs.unlinkSync(target); } catch { /* abaikan */ }
    const message = `Ukuran berkas pembaruan tidak sesuai (${received} dari ${info.asset.size} byte). Silakan ulangi pemeriksaan pembaruan.`;
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  const digest = await sha256File(target);
  if (digest !== info.asset.sha256) {
    try { fs.unlinkSync(target); } catch { /* abaikan */ }
    const message = 'Berkas pembaruan tidak lolos verifikasi keamanan. Pemasangan dibatalkan.';
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  // Cadangkan data lokal sebelum memasang pembaruan.
  writeUpdateStatus({ stage: 'backing-up', message: 'Mencadangkan data sebelum pembaruan...' });
  broadcastUpdateProgress({ stage: 'backing-up' });
  try {
    stopPhpServer();
    createAutoBackup('pre-update');
  } catch (error) {
    const message = 'Data belum berhasil dicadangkan sehingga pembaruan dibatalkan: ' +
      (error && error.message ? error.message : String(error));
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  const scriptPath = path.join(paths.tempDir, 'install-update.ps1');
  const script = [
    'param([string]$Installer, [int]$ProcessId, [string]$AppExe, [string]$StatusFile, [string]$Version)',
    '$ErrorActionPreference = "SilentlyContinue"',
    '$deadline = (Get-Date).AddMinutes(2)',
    'while ((Get-Process -Id $ProcessId -ErrorAction SilentlyContinue) -and (Get-Date) -lt $deadline) { Start-Sleep -Milliseconds 400 }',
    '$proc = Start-Process -FilePath $Installer -ArgumentList "/S" -PassThru',
    '$exited = $false',
    'if ($proc) {',
    '  $waitUntil = (Get-Date).AddMinutes(30)',
    '  while (-not $proc.HasExited -and (Get-Date) -lt $waitUntil) { Start-Sleep -Milliseconds 500 }',
    '  $exited = $proc.HasExited',
    '}',
    '$phpExe = Join-Path (Split-Path -Parent $AppExe) "resources\\php\\php.exe"',
    '$backendFiles = Join-Path (Split-Path -Parent $AppExe) "resources\\backend\\artisan"',
    '$ok = $exited -and (Test-Path -LiteralPath $AppExe) -and (Test-Path -LiteralPath $phpExe) -and (Test-Path -LiteralPath $backendFiles)',
    '$message = if (-not $exited) { "Installer masih berjalan setelah 30 menit. Tunggu hingga selesai lalu buka aplikasi kembali." } elseif ($ok) { "Pembaruan selesai dipasang." } else { "Installer selesai tetapi berkas aplikasi tidak lengkap." }',
    '$payload = @{ stage = $(if ($ok) { "done" } else { "failed" }); version = $Version; message = $message; finishedAt = (Get-Date).ToString("o") }',
    '$payload | ConvertTo-Json | Set-Content -LiteralPath $StatusFile -Encoding UTF8',
    'if ($ok) { Start-Process -FilePath $AppExe }',
  ].join('\r\n');
  fs.writeFileSync(scriptPath, script, 'utf8');

  writeUpdateStatus({
    stage: 'installing',
    currentVersion: info.currentVersion,
    latestVersion: info.latestVersion,
    message: 'Menjalankan installer...',
  });
  broadcastUpdateProgress({ stage: 'installing', latestVersion: info.latestVersion });

  // Jalankan peluncur melalui `cmd start` agar proses anak tidak ikut
  // dihentikan Windows saat aplikasi Electron tertutup (job object).
  const quoted = (value) => '"' + String(value).replace(/"/g, '') + '"';
  const psCommand = [
    '-NoProfile',
    '-ExecutionPolicy', 'Bypass',
    '-WindowStyle', 'Hidden',
    '-File', quoted(scriptPath),
    '-Installer', quoted(target),
    '-ProcessId', String(process.pid),
    '-AppExe', quoted(process.execPath),
    '-StatusFile', quoted(paths.statusFile),
    '-Version', quoted(info.latestVersion),
  ].join(' ');
  const startCommand = 'start "" /min powershell.exe ' + psCommand;
  const launch = spawnSync(
    'cmd.exe',
    ['/d', '/s', '/c', '"' + startCommand + '"'],
    { windowsVerbatimArguments: true, windowsHide: true, encoding: 'utf8' }
  );
  if (launch.error || launch.status !== 0) {
    const message = 'Gagal menjalankan pemasang pembaruan: ' +
      (launch.error ? launch.error.message : (launch.stderr || ('kode keluar ' + launch.status)));
    writeUpdateStatus({ stage: 'failed', message });
    broadcastUpdateProgress({ stage: 'failed', message });
    throw new Error(message);
  }

  setTimeout(() => {
    try {
      app.quit();
    } catch {
      // abaikan
    }
  }, 700);

  return { started: true, version: info.latestVersion, asset: info.asset.name };
}

function registerUpdateIpc() {
  ipcMain.handle('kasbos:update:check', async () => {
    try {
      return { ok: true, data: await checkForUpdate() };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:update:install', async () => {
    try {
      return { ok: true, data: await installUpdate() };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:update:status', () => ({
    ok: true,
    data: {
      currentVersion: app.getVersion(),
      channel: updateChannel(),
      repo: updateRepo(),
      status: readUpdateStatus(),
    },
  }));
}

// ---------------------------------------------------------------------------
// Backup & pulihkan data lokal
// ---------------------------------------------------------------------------

const BACKUP_SCHEMA = 1;
const BACKUP_KEEP_AUTO = 5;

function dataTimestamp(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return (
    `${date.getFullYear()}${pad(date.getMonth() + 1)}${pad(date.getDate())}-` +
    `${pad(date.getHours())}${pad(date.getMinutes())}${pad(date.getSeconds())}`
  );
}

function listFilesRecursive(dir) {
  const out = [];
  const walk = (current) => {
    let list;
    try {
      list = fs.readdirSync(current, { withFileTypes: true });
    } catch {
      return;
    }
    for (const item of list) {
      const full = path.join(current, item.name);
      if (item.isDirectory()) walk(full);
      else if (item.isFile()) out.push(full);
    }
  };
  walk(dir);
  return out;
}

function backupsDir() {
  return path.join(app.getPath('userData'), 'backups');
}

function buildBackupEntries(paths, reason) {
  const entries = [];
  const addFile = (rel) => {
    const full = path.join(paths.userData, rel);
    try {
      const st = fs.statSync(full);
      if (!st.isFile()) return;
      entries.push({ name: rel.split(path.sep).join('/'), data: fs.readFileSync(full), date: st.mtime });
    } catch {
      // berkas tidak ada
    }
  };

  addFile('app.key');
  addFile('app/database/database.sqlite');
  for (const suffix of ['-wal', '-shm', '-journal']) {
    addFile('app/database/database.sqlite' + suffix);
  }
  for (const relDir of ['app/public/uploads', 'app/storage/app/private', 'app/storage/app/public']) {
    for (const full of listFilesRecursive(path.join(paths.userData, relDir))) {
      const rel = path.relative(paths.userData, full).split(path.sep).join('/');
      try {
        const st = fs.statSync(full);
        entries.push({ name: rel, data: fs.readFileSync(full), date: st.mtime });
      } catch {
        // lewati berkas yang terkunci
      }
    }
  }

  if (!entries.some((e) => e.name === 'app/database/database.sqlite')) {
    throw new Error('Database lokal belum ditemukan sehingga backup tidak dapat dibuat.');
  }

  const manifest = {
    schema: BACKUP_SCHEMA,
    app: 'KasBOS',
    appVersion: app.getVersion(),
    createdAt: new Date().toISOString(),
    reason: reason || 'manual',
    files: entries.map((e) => e.name),
  };
  return [
    { name: 'manifest.json', data: Buffer.from(JSON.stringify(manifest, null, 2), 'utf8') },
    ...entries,
  ];
}

function createBackupArchive(destPath, reason) {
  const paths = resolvePaths();
  const entries = buildBackupEntries(paths, reason);
  const buffer = buildZip(entries);
  fs.mkdirSync(path.dirname(destPath), { recursive: true });
  fs.writeFileSync(destPath, buffer);
  return {
    path: destPath,
    size: buffer.length,
    files: entries.length - 1,
    createdAt: new Date().toISOString(),
  };
}

function pruneAutoBackups() {
  const dir = backupsDir();
  let files = [];
  try {
    files = fs.readdirSync(dir).filter((name) => /^auto-(pre-update|pre-restore)-.+\.zip$/i.test(name));
  } catch {
    return;
  }
  files.sort((a, b) => {
    try {
      return fs.statSync(path.join(dir, b)).mtimeMs - fs.statSync(path.join(dir, a)).mtimeMs;
    } catch {
      return 0;
    }
  });
  for (const name of files.slice(BACKUP_KEEP_AUTO)) {
    try { fs.unlinkSync(path.join(dir, name)); } catch { /* abaikan */ }
  }
}

function createAutoBackup(reason) {
  const dest = path.join(backupsDir(), `auto-${reason}-${dataTimestamp()}.zip`);
  const info = createBackupArchive(dest, reason);
  pruneAutoBackups();
  return info;
}

function backupInfo() {
  const paths = resolvePaths();
  const dir = backupsDir();
  let last = null;
  try {
    for (const name of fs.readdirSync(dir).filter((n) => n.toLowerCase().endsWith('.zip'))) {
      const full = path.join(dir, name);
      const st = fs.statSync(full);
      if (!last || st.mtimeMs > last.mtimeMs) {
        last = { name, mtimeMs: st.mtimeMs, size: st.size };
      }
    }
  } catch {
    // belum ada folder backup
  }
  let dbSize = 0;
  try { dbSize = fs.statSync(paths.dbPath).size; } catch { /* belum ada */ }
  return {
    currentVersion: app.getVersion(),
    dbExists: fs.existsSync(paths.dbPath),
    dbSize,
    backupsDir: dir,
    lastBackup: last
      ? { name: last.name, size: last.size, modifiedAt: new Date(last.mtimeMs).toISOString() }
      : null,
  };
}

function validateBackupEntries(entries) {
  const names = entries.map((e) => e.name);
  if (!names.includes('app/database/database.sqlite')) {
    throw new Error('Berkas backup tidak memuat database KasBOS.');
  }
  const manifestEntry = entries.find((e) => e.name === 'manifest.json');
  if (manifestEntry) {
    let parsed;
    try {
      parsed = JSON.parse(manifestEntry.data.toString('utf8'));
    } catch {
      throw new Error('Manifest backup tidak valid.');
    }
    if (!parsed || parsed.schema !== BACKUP_SCHEMA || parsed.app !== 'KasBOS') {
      throw new Error('Format backup tidak dikenali atau berasal dari versi yang tidak didukung.');
    }
  }
  const allowed = (name) =>
    name === 'manifest.json' ||
    name === 'app.key' ||
    /^app\/database\/database\.sqlite(-wal|-shm|-journal)?$/.test(name) ||
    name.startsWith('app/public/uploads/') ||
    name.startsWith('app/storage/app/private/') ||
    name.startsWith('app/storage/app/public/');
  for (const name of names) {
    const segments = name.split('/');
    if (name.includes('\\') || name.startsWith('/') || segments.some((s) => s === '..' || s === '.' || s === '')) {
      throw new Error('Nama berkas di dalam backup tidak aman: ' + name);
    }
    if (!allowed(name)) {
      throw new Error('Backup memuat berkas yang tidak diizinkan: ' + name);
    }
  }
}

function removeDirContents(dir) {
  try {
    for (const item of fs.readdirSync(dir, { withFileTypes: true })) {
      fs.rmSync(path.join(dir, item.name), { recursive: true, force: true, maxRetries: 3, retryDelay: 80 });
    }
  } catch {
    // folder belum ada
  }
}

function applyBackupEntries(paths, entries) {
  for (const rel of [
    'app.key',
    'app/database/database.sqlite',
    'app/database/database.sqlite-wal',
    'app/database/database.sqlite-shm',
    'app/database/database.sqlite-journal',
  ]) {
    try { fs.rmSync(path.join(paths.userData, rel), { force: true }); } catch { /* abaikan */ }
  }
  removeDirContents(path.join(paths.userData, 'app', 'public', 'uploads'));
  removeDirContents(path.join(paths.userData, 'app', 'storage', 'app', 'private'));
  removeDirContents(path.join(paths.userData, 'app', 'storage', 'app', 'public'));

  const root = path.resolve(paths.userData);
  for (const entry of entries) {
    if (entry.name === 'manifest.json') continue;
    const resolved = path.resolve(path.join(root, ...entry.name.split('/')));
    if (!resolved.startsWith(root + path.sep)) {
      throw new Error('Tujuan ekstraksi tidak aman: ' + entry.name);
    }
    fs.mkdirSync(path.dirname(resolved), { recursive: true });
    fs.writeFileSync(resolved, entry.data);
  }
  try { fs.rmSync(path.join(paths.userData, 'migrate-stamp'), { force: true }); } catch { /* abaikan */ }
  ensureStorageDirs(paths.backendDir);
}

// ---------------------------------------------------------------------------
// Diagnostik & ekspor log
// ---------------------------------------------------------------------------

function sanitizeLogText(text) {
  return String(text)
    .replace(/((?:password|passphrase|secret|token|authorization|api[_-]?key|app[_-]?key|encrypted|pin)\s*["']?\s*[=:]\s*["']?)([^\s"',;]+)/gi, '$1[disensor]')
    .replace(/("(?:password|passphrase|secret|token|authorization|api_key|app_key)"\s*:\s*)"[^"]*"/gi, '$1"[disensor]"')
    .replace(/Bearer\s+[A-Za-z0-9._~+\/-]+=*/gi, 'Bearer [disensor]')
    .replace(/base64:[A-Za-z0-9+/=]{20,}/g, 'base64:[disensor]');
}

function readTailText(file, maxBytes = 1024 * 1024) {
  try {
    const st = fs.statSync(file);
    const start = Math.max(0, st.size - maxBytes);
    const fd = fs.openSync(file, 'r');
    try {
      const buf = Buffer.alloc(st.size - start);
      fs.readSync(fd, buf, 0, buf.length, start);
      return buf.toString('utf8');
    } finally {
      fs.closeSync(fd);
    }
  } catch {
    return '';
  }
}

function diagnosticsInfo() {
  const paths = resolvePaths();
  const logs = [];
  const addLog = (name, full) => {
    try {
      const st = fs.statSync(full);
      logs.push({ name, size: st.size, modifiedAt: new Date(st.mtimeMs).toISOString() });
    } catch {
      // log belum ada
    }
  };
  addLog('logs/ui.log', path.join(paths.logDir, 'ui.log'));
  addLog('logs/php.log', path.join(paths.logDir, 'php.log'));
  addLog('logs/migrate.log', path.join(paths.logDir, 'migrate.log'));
  for (const full of listFilesRecursive(path.join(paths.backendDir, 'storage', 'logs'))) {
    if (full.toLowerCase().endsWith('.log')) {
      addLog('laravel/' + path.basename(full), full);
    }
  }
  let dbSize = 0;
  try { dbSize = fs.statSync(paths.dbPath).size; } catch { /* belum ada */ }
  const info = backupInfo();
  return {
    currentVersion: app.getVersion(),
    electron: process.versions.electron || '',
    chrome: process.versions.chrome || '',
    node: process.versions.node || '',
    platform: process.platform,
    arch: process.arch,
    osRelease: os.release(),
    userData: paths.userData,
    backendDir: paths.backendDir,
    dbExists: fs.existsSync(paths.dbPath),
    dbSize,
    appKeyExists: fs.existsSync(path.join(paths.userData, 'app.key')),
    backupsDir: info.backupsDir,
    lastBackup: info.lastBackup,
    logs,
  };
}

function registerMaintenanceIpc() {
  ipcMain.handle('kasbos:backup:info', () => {
    try {
      return { ok: true, data: backupInfo() };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:backup:create', async () => {
    try {
      const parent = mainWindow && !mainWindow.isDestroyed() ? mainWindow : undefined;
      const picked = await dialog.showSaveDialog(parent, {
        title: 'Simpan Backup KasBOS',
        defaultPath: path.join(app.getPath('documents'), `KasBOS-Backup-${dataTimestamp()}.zip`),
        filters: [{ name: 'Backup KasBOS (*.zip)', extensions: ['zip'] }],
      });
      if (picked.canceled || !picked.filePath) {
        return { ok: true, data: { canceled: true } };
      }
      const info = createBackupArchive(picked.filePath, 'manual');
      return { ok: true, data: info };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:backup:restore', async () => {
    try {
      const parent = mainWindow && !mainWindow.isDestroyed() ? mainWindow : undefined;
      const picked = await dialog.showOpenDialog(parent, {
        title: 'Pilih Berkas Backup KasBOS',
        defaultPath: app.getPath('documents'),
        filters: [{ name: 'Backup KasBOS (*.zip)', extensions: ['zip'] }],
        properties: ['openFile'],
      });
      if (picked.canceled || !picked.filePaths || !picked.filePaths[0]) {
        return { ok: true, data: { canceled: true } };
      }
      const source = picked.filePaths[0];
      const entries = readZip(fs.readFileSync(source));
      validateBackupEntries(entries);
      let meta = null;
      const manifestEntry = entries.find((e) => e.name === 'manifest.json');
      if (manifestEntry) {
        try { meta = JSON.parse(manifestEntry.data.toString('utf8')); } catch { meta = null; }
      }
      const dibuat = meta && meta.createdAt ? new Date(meta.createdAt).toLocaleString('id-ID') : '-';
      const confirm = await dialog.showMessageBox(parent, {
        type: 'warning',
        buttons: ['Batal', 'Pulihkan'],
        defaultId: 0,
        cancelId: 0,
        title: 'Pulihkan Backup',
        message: 'Pulihkan data KasBOS dari backup ini?',
        detail:
          'Berkas: ' + path.basename(source) +
          '\nDibuat: ' + dibuat +
          '\n\nData saat ini akan dicadangkan otomatis terlebih dahulu, lalu aplikasi dimulai ulang.',
      });
      if (confirm.response !== 1) {
        return { ok: true, data: { canceled: true } };
      }

      stopPhpServer();
      const paths = resolvePaths();
      const safety = createAutoBackup('pre-restore');
      applyBackupEntries(paths, entries);
      setTimeout(() => {
        try { app.relaunch(); } catch { /* abaikan */ }
        app.exit(0);
      }, 900);
      return {
        ok: true,
        data: { restored: true, restarting: true, source, autoBackup: safety.path },
      };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:diagnostics:info', () => {
    try {
      return { ok: true, data: diagnosticsInfo() };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });

  ipcMain.handle('kasbos:diagnostics:export', async () => {
    try {
      const parent = mainWindow && !mainWindow.isDestroyed() ? mainWindow : undefined;
      const picked = await dialog.showSaveDialog(parent, {
        title: 'Simpan Log & Diagnostik KasBOS',
        defaultPath: path.join(app.getPath('documents'), `KasBOS-Diagnostik-${dataTimestamp()}.zip`),
        filters: [{ name: 'Arsip ZIP (*.zip)', extensions: ['zip'] }],
      });
      if (picked.canceled || !picked.filePath) {
        return { ok: true, data: { canceled: true } };
      }

      const info = diagnosticsInfo();
      const paths = resolvePaths();
      const entries = [];
      const seen = new Set();
      const addLogEntry = (name, full) => {
        if (seen.has(name)) return;
        const raw = readTailText(full, 1024 * 1024);
        if (raw === '' && !fs.existsSync(full)) return;
        seen.add(name);
        entries.push({ name, data: Buffer.from(sanitizeLogText(raw), 'utf8') });
      };
      addLogEntry('logs/ui.log', path.join(paths.logDir, 'ui.log'));
      addLogEntry('logs/php.log', path.join(paths.logDir, 'php.log'));
      addLogEntry('logs/migrate.log', path.join(paths.logDir, 'migrate.log'));
      for (const full of listFilesRecursive(path.join(paths.backendDir, 'storage', 'logs'))) {
        if (full.toLowerCase().endsWith('.log')) {
          addLogEntry('laravel/' + path.basename(full), full);
        }
      }

      const ringkasan = [
        'KasBOS — Ringkasan Diagnostik',
        'Dibuat: ' + new Date().toISOString(),
        'Versi aplikasi: ' + info.currentVersion,
        'Electron: ' + info.electron,
        'Chrome: ' + info.chrome,
        'Node: ' + info.node,
        'Platform: ' + info.platform + ' ' + info.arch,
        'OS: ' + info.osRelease,
        'Database lokal: ' + (info.dbExists ? info.dbSize + ' byte' : 'tidak ditemukan'),
        'Kunci aplikasi: ' + (info.appKeyExists ? 'ada' : 'tidak ada'),
        'Backup terakhir: ' + (info.lastBackup ? info.lastBackup.name : '-'),
        'Log: ' + (info.logs.length ? info.logs.map((l) => l.name + ' (' + l.size + ' B)').join(', ') : 'belum ada'),
        '',
        'Catatan: nilai sensitif (passphrase, token, kunci) telah disensor otomatis.',
      ].join('\n');
      entries.unshift({ name: 'ringkasan.txt', data: Buffer.from(ringkasan + '\n', 'utf8') });
      entries.push({ name: 'diagnostics.json', data: Buffer.from(JSON.stringify(info, null, 2), 'utf8') });

      const buffer = buildZip(entries);
      fs.mkdirSync(path.dirname(picked.filePath), { recursive: true });
      fs.writeFileSync(picked.filePath, buffer);
      return {
        ok: true,
        data: { path: picked.filePath, size: buffer.length, files: entries.length },
      };
    } catch (error) {
      return { ok: false, error: error && error.message ? error.message : String(error) };
    }
  });
}

// ---------------------------------------------------------------------------
// Jendela aplikasi
// ---------------------------------------------------------------------------

function showSplash() {
  let markHtml = '<div class="mark">K</div>';
  try {
    const markPath = isDev
      ? path.join(__dirname, '..', 'backend', 'public', 'img', 'kasbos-mark.png')
      : path.join(process.resourcesPath, 'backend', 'public', 'img', 'kasbos-mark.png');
    const markBase64 = fs.readFileSync(markPath).toString('base64');
    markHtml = '<img class="mark" src="data:image/png;base64,' + markBase64 + '" alt="KasBOS">';
  } catch {
    // pakai lambang huruf bila gambar tidak tersedia
  }

  splashWindow = new BrowserWindow({
    width: 460,
    height: 250,
    frame: false,
    resizable: false,
    movable: false,
    center: true,
    show: true,
    backgroundColor: '#0f172a',
    webPreferences: { sandbox: true },
  });
  splashWindow.loadURL(
    'data:text/html;charset=utf-8,' +
      encodeURIComponent(
        '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>' +
          'html,body{height:100%;margin:0}body{display:flex;flex-direction:column;align-items:center;justify-content:center;' +
          'background:#0f172a;color:#e2e8f0;font-family:Segoe UI,system-ui,sans-serif;text-align:center;padding:20px;box-sizing:border-box}' +
          '.mark{width:64px;height:64px;border-radius:16px;color:#fff;font-weight:800;' +
          'font-size:30px;display:flex;align-items:center;justify-content:center;margin-bottom:14px;object-fit:contain}' +
          'h1{font-size:20px;margin:0 0 6px;letter-spacing:.4px}p{font-size:12.5px;color:#94a3b8;margin:0;line-height:1.5}' +
          '</style></head><body>' + markHtml + '<h1>KasBOS</h1>' +
          '<p>Menyiapkan aplikasi...<br>Data ARKAS tetap aman dan tidak diubah.</p></body></html>'
      )
  );
  splashWindow.on('closed', () => {
    splashWindow = null;
  });
}

function closeSplash() {
  if (splashWindow && !splashWindow.isDestroyed()) {
    splashWindow.destroy();
  }
  splashWindow = null;
}

function createWindow(baseUrl, paths) {
  const uiLog = path.join(paths.logDir, 'ui.log');
  appendLog(uiLog, `[${new Date().toISOString()}] membuat jendela utama untuk ${baseUrl}`);

  let area = { width: 1366, height: 768 };
  try {
    area = screen.getPrimaryDisplay().workAreaSize;
  } catch {
    // gunakan ukuran bawaan
  }
  const winWidth = Math.max(960, Math.min(1360, area.width));
  const winHeight = Math.max(600, Math.min(860, area.height));

  mainWindow = new BrowserWindow({
    width: winWidth,
    height: winHeight,
    minWidth: Math.min(960, area.width),
    minHeight: Math.min(620, area.height),
    center: true,
    show: false,
    title: 'KasBOS — Laporan BOS K7B & K7C',
    backgroundColor: '#f1f5f9',
    autoHideMenuBar: true,
    webPreferences: {
      preload: path.join(__dirname, 'preload.cjs'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
      spellcheck: false,
    },
  });

  let attempts = 0;
  const maxAttempts = 30;
  let retryTimer = null;
  let recoveryTimer = null;

  // Pulihkan tampilan bila proses GPU/renderer Chromium crash (mis. gejalanya
  // jendela putih kosong setelah aplikasi baru dipasang).
  const scheduleRecovery = (reason) => {
    if (recoveryTimer) return;
    recoveryTimer = setTimeout(() => {
      recoveryTimer = null;
      if (mainWindow && !mainWindow.isDestroyed()) {
        appendLog(uiLog, `[${new Date().toISOString()}] memuat ulang jendela untuk memulihkan tampilan (${reason})`);
        try {
          mainWindow.webContents.reload();
        } catch {
          // abaikan
        }
      }
    }, 800);
  };
  const onChildProcessGone = (_event, details) => {
    if (details && details.type === 'GPU' && details.reason !== 'clean-exit') {
      appendLog(uiLog, `[${new Date().toISOString()}] gpu-process-gone reason=${details.reason} exit=${details.exitCode}`);
      scheduleRecovery('gpu-process-gone');
    }
  };
  app.on('child-process-gone', onChildProcessGone);

  const load = () => {
    if (!mainWindow || mainWindow.isDestroyed()) return;
    mainWindow.loadURL(baseUrl).catch((error) => {
      const reason = (error && error.message ? error.message : String(error));
      appendLog(uiLog, `[${new Date().toISOString()}] loadURL percobaan ${attempts + 1} gagal: ${reason}`);
      scheduleRetry(reason);
    });
  };

  const scheduleRetry = (reason) => {
    // did-fail-load dan penolakan loadURL dapat terpicu bersamaan untuk satu
    // navigasi yang sama, jadi jangan menjadwalkan retry ganda.
    if (retryTimer) return;

    attempts += 1;

    if (attempts > maxAttempts) {
      appendLog(uiLog, `[${new Date().toISOString()}] menyerah setelah ${maxAttempts} percobaan (${reason})`);
      closeSplash();
      dialog.showErrorBox(
        'KasBOS belum dapat menampilkan halaman utama',
        'Halaman aplikasi belum dapat dimuat. Silakan buka ulang aplikasi.\nBila masalah berlanjut, kirimkan log berikut kepada pengembang:\n' + uiLog
      );
      stopPhpServer();
      app.quit();
      return;
    }

    retryTimer = setTimeout(() => {
      retryTimer = null;
      load();
    }, attempts <= 5 ? 500 : 1500);
  };

  // Tautan "Cetak / PDF" (target=_blank) ke origin aplikasi yang sama dibuka di jendela
  // anak Electron agar sesi login ikut terbawa dan PDF tampil di penampil PDF bawaan.
  // Tautan ke situs lain dibuka di browser default.
  mainWindow.webContents.setWindowOpenHandler(({ url }) => {
    try {
      if (new URL(url).origin === new URL(baseUrl).origin) {
        return {
          action: 'allow',
          overrideBrowserWindowOptions: (() => {
            let area = { width: 1120, height: 840 };
            try {
              area = screen.getPrimaryDisplay().workAreaSize;
            } catch {
              // gunakan ukuran bawaan
            }
            return {
              width: Math.max(720, Math.min(1120, area.width)),
              height: Math.max(520, Math.min(840, area.height)),
              minWidth: Math.min(720, area.width),
              minHeight: Math.min(520, area.height),
              center: true,
              autoHideMenuBar: true,
              backgroundColor: '#334155',
              title: 'KasBOS — PDF',
              webPreferences: {
                sandbox: true,
                contextIsolation: true,
                nodeIntegration: false,
                // Penampil PDF bawaan Chromium di Electron memerlukan plugin aktif.
                plugins: true,
              },
            };
          })(),
        };
      }
    } catch {
      // URL tidak valid
    }

    if (/^https?:\/\//i.test(url)) {
      shell.openExternal(url);
    }

    return { action: 'deny' };
  });

  mainWindow.webContents.on('will-navigate', (event, target) => {
    try {
      if (new URL(target).origin !== new URL(baseUrl).origin) {
        event.preventDefault();
        shell.openExternal(target);
      }
    } catch {
      event.preventDefault();
    }
  });

  mainWindow.on('closed', () => {
    app.removeListener('child-process-gone', onChildProcessGone);
    if (recoveryTimer) {
      clearTimeout(recoveryTimer);
      recoveryTimer = null;
    }
    mainWindow = null;
  });

  mainWindow.webContents.on('did-finish-load', () => {
    if (retryTimer) {
      clearTimeout(retryTimer);
      retryTimer = null;
    }
    appendLog(uiLog, `[${new Date().toISOString()}] did-finish-load ${mainWindow ? mainWindow.webContents.getURL() : ''}`);
    if (mainWindow && !mainWindow.isDestroyed() && !mainWindow.isVisible()) {
      mainWindow.show();
    }
    closeSplash();
  });
  mainWindow.webContents.on('did-fail-load', (_event, code, description, validatedUrl, isMainFrame) => {
    appendLog(uiLog, `[${new Date().toISOString()}] did-fail-load code=${code} desc=${description} main=${isMainFrame} url=${validatedUrl}`);
    // Retry untuk kegagalan muat awal (mis. layanan jaringan Chromium masih dingin
    // setelah instalasi pertama). ERR_ABORTED (-3) bukan kegagalan.
    if (isMainFrame && code !== -3) {
      scheduleRetry(`code ${code}: ${description}`);
    }
  });
  mainWindow.webContents.on('render-process-gone', (_event, details) => {
    appendLog(uiLog, `[${new Date().toISOString()}] render-process-gone reason=${details.reason} exit=${details.exitCode}`);
    if (details.reason !== 'clean-exit') {
      scheduleRecovery('render-process-gone');
    }
  });

  load();
}

// ---------------------------------------------------------------------------
// Siklus hidup aplikasi
// ---------------------------------------------------------------------------

const gotLock = app.requestSingleInstanceLock();

if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    const win = mainWindow || splashWindow;
    if (win && !win.isDestroyed()) {
      if (win.isMinimized()) win.restore();
      win.focus();
    }
  });

  app.whenReady().then(async () => {
    Menu.setApplicationMenu(null);
    registerUpdateIpc();
    reconcileStaleUpdateStatus();
    registerMaintenanceIpc();

    let paths = null;
    try {
      paths = resolvePaths();
      fs.mkdirSync(paths.logDir, { recursive: true });

      if (!isDev) {
        showSplash();
        // Aplikasi bisa diluncurkan peluncur pembaruan sesaat sebelum installer
        // selesai menyalin seluruh berkas (terutama runtime PHP & vendor).
        // Tunggu sebentar alih-alih langsung menampilkan galat.
        const backendReady = await waitForInstalledBackend(paths);
        if (backendReady) {
          await new Promise((resolve) => setTimeout(resolve, 1500));
        }
      }

      if (!fs.existsSync(paths.backendSource)) {
        throw new Error('Folder backend aplikasi tidak ditemukan:\n' + paths.backendSource);
      }
      if (!isDev && !fs.existsSync(paths.phpExe)) {
        throw new Error(
          'Runtime PHP bawaan tidak ditemukan:\n' + paths.phpExe +
          '\n\nPasang ulang aplikasi atau jalankan scripts\\build.ps1 untuk menyiapkan runtime.'
        );
      }

      if (!isDev) {
        seedBackend(paths);
      }
      ensureStorageDirs(paths.backendDir);

      if (!fs.existsSync(paths.dbPath)) {
        fs.writeFileSync(paths.dbPath, '');
      }

      const port = await findFreePort();
      const baseUrl = `http://127.0.0.1:${port}`;
      const env = buildEnv(paths, baseUrl);

      if (!migrationsUpToDate(paths)) {
        runMigrations(paths, env);
        markMigrationsDone(paths);
      }
      startPhpServer(paths, port, env);
      await waitForServer(port, paths, 30000);
      createWindow(baseUrl, paths);
    } catch (error) {
      const logDir = paths ? paths.logDir : app.getPath('userData');
      dialog.showErrorBox(
        'KasBOS belum dapat dijalankan',
        (error && error.message ? error.message : String(error)) +
          '\n\nBagikan log berikut kepada pengembang bila masalah berlanjut:\n' + path.join(logDir, 'php.log')
      );
      closeSplash();
      stopPhpServer();
      app.quit();
    }
  });

  app.on('window-all-closed', () => {
    app.quit();
  });

  app.on('before-quit', () => {
    stopPhpServer();
  });

  app.on('will-quit', () => {
    stopPhpServer();
  });

  process.on('exit', () => {
    stopPhpServer();
  });
}
