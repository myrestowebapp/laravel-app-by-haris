import fs from 'fs';
import { paths } from './config.js';

/**
 * Load the current deployment manifest
 */
export function getManifest() {
    if (!fs.existsSync(paths.manifestFile)) {
        return {};
    }
    try {
        const raw = fs.readFileSync(paths.manifestFile, 'utf8');
        return JSON.parse(raw);
    } catch {
        return {};
    }
}

/**
 * Save the deployment manifest
 */
export function saveManifest(manifest) {
    if (!fs.existsSync(paths.stateDir)) {
        fs.mkdirSync(paths.stateDir, { recursive: true });
    }
    fs.writeFileSync(paths.manifestFile, JSON.stringify(manifest, null, 2), 'utf8');
}

/**
 * Update manifest with successfully uploaded files
 *
 * @param {Array<{relativePath: string, hash: string, size: number}>} uploadedFiles
 * @param {string} deploymentId
 */
export function updateManifestWithFiles(uploadedFiles, deploymentId) {
    const manifest = getManifest();
    const now = new Date().toISOString();

    for (const file of uploadedFiles) {
        manifest[file.relativePath] = {
            hash: file.hash,
            size: file.size,
            deployment_id: deploymentId,
            deployed_at: now,
            status: 'DEPLOYED',
        };
    }

    saveManifest(manifest);
    return manifest;
}
