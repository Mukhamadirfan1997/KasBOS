'use strict';

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('kasbos', {
  platform: process.platform,
  versions: {
    electron: process.versions.electron,
    chrome: process.versions.chrome,
  },
  checkUpdate: () => ipcRenderer.invoke('kasbos:update:check'),
  installUpdate: () => ipcRenderer.invoke('kasbos:update:install'),
  getUpdateStatus: () => ipcRenderer.invoke('kasbos:update:status'),
  onUpdateProgress: (callback) => {
    if (typeof callback !== 'function') return () => {};
    const listener = (_event, payload) => callback(payload);
    ipcRenderer.on('kasbos:update-progress', listener);
    return () => ipcRenderer.removeListener('kasbos:update-progress', listener);
  },
});
