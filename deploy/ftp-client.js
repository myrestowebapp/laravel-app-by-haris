import path from 'path';
import { createRequire } from 'module';
import { log, logSuccess, logWarn, logError } from './logger.js';

const require = createRequire(import.meta.url);
const ftp = require('basic-ftp');

export class FtpClientWrapper {
    constructor(config) {
        this.config = config;
        this.client = new ftp.Client();
        this.client.ftp.verbose = false;
        this.client.ftp.timeout = 60000; // 60s socket timeout
        this.remoteRoot = '';
    }

    /**
     * Connect to the FTP server using FileZilla settings
     */
    async connect() {
        log(`Connecting to FTP server ${this.config.host}:${this.config.port}...`);
        try {
            await this.client.access({
                host: this.config.host,
                port: this.config.port,
                user: this.config.user,
                password: this.config.password,
                secure: false, // Standard FTP matching FileZilla Protocol 0
            });
            this.client.ftp.timeout = 60000;
            logSuccess('Connected to Bluehost FTP successfully.');
        } catch (err) {
            // Attempt with explicit TLS if standard FTP was upgraded on host
            if (err.message && (err.message.includes('TLS') || err.message.includes('AUTH'))) {
                logWarn('Retrying with explicit TLS/FTPS...');
                await this.client.access({
                    host: this.config.host,
                    port: this.config.port,
                    user: this.config.user,
                    password: this.config.password,
                    secure: true,
                    secureOptions: { rejectUnauthorized: false },
                });
                this.client.ftp.timeout = 60000;
                logSuccess('Connected to Bluehost FTPS successfully.');
            } else {
                throw err;
            }
        }
    }

    /**
     * Reconnect if connection was closed or timed out
     */
    async ensureConnected() {
        if (this.client.closed) {
            log('Re-establishing FTP connection...');
            await this.connect();
            if (this.remoteRoot && this.remoteRoot !== '/') {
                await this.client.cd(this.remoteRoot);
            }
        }
    }

    /**
     * Inspect remote directory structure to detect the Laravel application root
     */
    async detectRemoteRoot() {
        log('Detecting remote Laravel root directory on server...');
        const initialDir = await this.client.pwd();

        // 1. Check current directory
        const listCurrent = await this.client.list();
        const hasArtisanHere = listCurrent.some(item => item.name === 'artisan');
        const hasAppHere = listCurrent.some(item => item.name === 'app');

        if (hasArtisanHere && hasAppHere) {
            this.remoteRoot = initialDir.replace(/\/+$/, '') || '/';
            logSuccess(`Identified Laravel root at current directory: ${this.remoteRoot}`);
            return this.remoteRoot;
        }

        // 2. Check subdirectories (e.g. public_html, or domain-named folders)
        const subdirs = listCurrent.filter(item => item.isDirectory).map(item => item.name);
        for (const sub of subdirs) {
            try {
                const subList = await this.client.list(sub);
                const hasArtisanInSub = subList.some(item => item.name === 'artisan');
                const hasAppInSub = subList.some(item => item.name === 'app');
                if (hasArtisanInSub && hasAppInSub) {
                    this.remoteRoot = `${initialDir.replace(/\/+$/, '')}/${sub}`;
                    await this.client.cd(this.remoteRoot);
                    logSuccess(`Identified Laravel root in subdirectory: ${this.remoteRoot}`);
                    return this.remoteRoot;
                }
            } catch {
                // Continue scanning next candidate
            }
        }

        // Default to initial directory if structure matches closely
        this.remoteRoot = initialDir.replace(/\/+$/, '') || '/';
        logWarn(`Using remote directory: ${this.remoteRoot}`);
        return this.remoteRoot;
    }

    /**
     * Resolve full remote path for a given project-relative path
     */
    toRemotePath(relPath) {
        const cleanRel = relPath.replace(/\\/g, '/').replace(/^\/+/, '');
        if (this.remoteRoot === '/' || !this.remoteRoot) {
            return `/${cleanRel}`;
        }
        return `${this.remoteRoot}/${cleanRel}`;
    }

    /**
     * Check if a remote file exists using standard FTP SIZE command
     */
    async fileExists(relPath) {
        const fullRemote = this.toRemotePath(relPath);
        try {
            await this.ensureConnected();
            const size = await this.client.size(fullRemote);
            return typeof size === 'number' && size >= 0;
        } catch {
            return false;
        }
    }

    /**
     * Download a remote file if it exists, returning { exists, downloaded }
     */
    async downloadIfExists(relPath, localDest, retries = 2) {
        const fullRemote = this.toRemotePath(relPath);

        for (let attempt = 1; attempt <= retries; attempt++) {
            try {
                await this.ensureConnected();
                await this.client.downloadTo(localDest, fullRemote);
                return { exists: true, downloaded: true };
            } catch (err) {
                const msg = err.message || '';
                const code = err.code || 0;

                // 550 = File not found / does not exist
                if (code === 550 || msg.includes('550') || msg.toLowerCase().includes('not found') || msg.toLowerCase().includes('no such file')) {
                    return { exists: false, downloaded: false };
                }

                // If network/socket glitch, retry
                if (attempt < retries) {
                    logWarn(`Download retry ${attempt} for ${relPath} (${msg}). Reconnecting...`);
                    this.client.close();
                    await new Promise(r => setTimeout(r, 1500));
                } else {
                    logError(`Download error for ${fullRemote}: ${msg}`);
                    return { exists: true, downloaded: false };
                }
            }
        }
        return { exists: true, downloaded: false };
    }

    /**
     * Upload a local file to the remote server with retry
     */
    async uploadFile(localSrc, relPath, retries = 2) {
        const fullRemote = this.toRemotePath(relPath);
        const remoteDir = path.posix.dirname(fullRemote);

        for (let attempt = 1; attempt <= retries; attempt++) {
            try {
                await this.ensureConnected();
                await this.client.ensureDir(remoteDir);
                await this.client.uploadFrom(localSrc, fullRemote);
                return true;
            } catch (err) {
                if (attempt < retries) {
                    logWarn(`Upload retry ${attempt} for ${relPath} (${err.message}). Reconnecting...`);
                    this.client.close();
                    await new Promise(r => setTimeout(r, 1500));
                } else {
                    logError(`Upload failed for ${relPath}: ${err.message}`);
                    return false;
                }
            }
        }
        return false;
    }

    /**
     * Close FTP connection safely
     */
    close() {
        try {
            this.client.close();
            log('FTP connection closed.');
        } catch {
            // Ignore close errors
        }
    }
}
