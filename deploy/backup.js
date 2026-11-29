import fs from 'fs';
import path from 'path';
import { ZipArchive } from 'archiver';
import { paths } from './config.js';
import { log, logSuccess, logWarn, logError } from './logger.js';

/**
 * Format a Date object into YYYY-MM-DD-HHmmss
 */
export function getTimestampString() {
    const d = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}-${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}`;
}

/**
 * Download existing remote versions of files that will be overwritten,
 * and package them into a local ZIP archive preserving relative directory structure.
 *
 * @param {import('./ftp-client.js').FtpClientWrapper} ftp
 * @param {Array<{relativePath: string}>} filesToChange
 * @param {'initial'|'incremental'} type
 * @returns {Promise<{zipPath: string|null, backedUpCount: number}>}
 */
export async function createPreDeployBackup(ftp, filesToChange, type = 'incremental') {
    if (!fs.existsSync(paths.backupsDir)) {
        fs.mkdirSync(paths.backupsDir, { recursive: true });
    }

    const timestamp = getTimestampString();
    const tempDir = path.join(paths.backupsDir, `.temp-${timestamp}`);
    fs.mkdirSync(tempDir, { recursive: true });

    let backedUpCount = 0;
    const downloadedFiles = [];

    try {
        log(`Checking ${filesToChange.length} target file(s) on production server for backup...`);

        for (let i = 0; i < filesToChange.length; i++) {
            const item = filesToChange[i];
            const relPath = item.relativePath.replace(/\\/g, '/');

            // Log progress every 25 files or at milestones
            if (i % 25 === 0 || i === filesToChange.length - 1) {
                log(`  [${i + 1}/${filesToChange.length}] Scanning remote target: ${relPath}...`);
            }

            const localDest = path.join(tempDir, relPath);
            fs.mkdirSync(path.dirname(localDest), { recursive: true });

            // Direct attempt to download if it exists remotely
            const result = await ftp.downloadIfExists(relPath, localDest);

            if (result.exists && result.downloaded) {
                downloadedFiles.push(relPath);
                backedUpCount++;
            } else if (!result.exists) {
                // Remote file does not exist (new file) - clean empty local target if created
                if (fs.existsSync(localDest)) {
                    fs.unlinkSync(localDest);
                }
            } else {
                throw new Error(`Failed to download existing remote file for safety backup: ${relPath}`);
            }
        }

        if (backedUpCount === 0) {
            logWarn('None of the target files currently exist on the server. No previous versions to back up.');
            fs.rmSync(tempDir, { recursive: true, force: true });
            return { zipPath: null, backedUpCount: 0 };
        }

        const prefix = type === 'initial' ? 'initial-backup' : 'deployment-backup';
        const zipFilename = `${prefix}-${timestamp}.zip`;
        const zipPath = path.join(paths.backupsDir, zipFilename);

        log(`Compressing ${backedUpCount} existing remote file(s) into local ZIP: ${zipFilename}...`);

        await new Promise((resolve, reject) => {
            const output = fs.createWriteStream(zipPath);
            const archive = new ZipArchive({ zlib: { level: 9 } });

            output.on('close', resolve);
            archive.on('error', reject);

            archive.pipe(output);

            for (const relPath of downloadedFiles) {
                const srcPath = path.join(tempDir, relPath);
                archive.file(srcPath, { name: relPath });
            }

            archive.finalize();
        });

        // Verify ZIP file exists and has size > 0
        if (!fs.existsSync(zipPath) || fs.statSync(zipPath).size === 0) {
            throw new Error(`Generated backup ZIP is empty or missing: ${zipPath}`);
        }

        const zipSizeKb = (fs.statSync(zipPath).size / 1024).toFixed(1);
        logSuccess(`Safety ZIP backup created successfully (${zipSizeKb} KB, ${backedUpCount} files): ${zipPath}`);

        return { zipPath, backedUpCount };
    } finally {
        // Clean up temporary download directory
        if (fs.existsSync(tempDir)) {
            try {
                fs.rmSync(tempDir, { recursive: true, force: true });
            } catch (err) {
                logWarn(`Could not remove temporary backup staging folder: ${err.message}`);
            }
        }
    }
}
