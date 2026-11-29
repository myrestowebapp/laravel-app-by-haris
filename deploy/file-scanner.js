import fs from 'fs';
import path from 'path';
import crypto from 'crypto';
import { deployRules, paths } from './config.js';

/**
 * Compute SHA-256 hash of a file
 */
export function computeFileHash(filePath) {
    const fileBuffer = fs.readFileSync(filePath);
    return crypto.createHash('sha256').update(fileBuffer).digest('hex');
}

/**
 * Test whether a relative path matches blacklist patterns
 */
export function isBlacklisted(relativePath) {
    const normalized = relativePath.replace(/\\/g, '/');
    return deployRules.blacklistedPatterns.some(pattern => pattern.test(normalized));
}

/**
 * Recursively find all files in a directory
 */
function walkDir(dir, fileList = []) {
    if (!fs.existsSync(dir)) return fileList;

    const entries = fs.readdirSync(dir, { withFileTypes: true });
    for (const entry of entries) {
        const fullPath = path.join(dir, entry.name);
        const relative = path.relative(paths.projectRoot, fullPath).replace(/\\/g, '/');

        if (isBlacklisted(relative)) {
            continue;
        }

        if (entry.isDirectory()) {
            walkDir(fullPath, fileList);
        } else if (entry.isFile()) {
            fileList.push(relative);
        }
    }
    return fileList;
}

/**
 * Get all production-required files from local Laravel project
 */
export function getAllProductionFiles() {
    const candidateFiles = [];

    // Scan whitelisted directories
    for (const d of deployRules.whitelistedDirs) {
        const dirPath = path.join(paths.projectRoot, d);
        walkDir(dirPath, candidateFiles);
    }

    // Scan whitelisted root files
    for (const f of deployRules.whitelistedRootFiles) {
        const filePath = path.join(paths.projectRoot, f);
        if (fs.existsSync(filePath)) {
            candidateFiles.push(f.replace(/\\/g, '/'));
        }
    }

    const files = [];
    for (const relPath of candidateFiles) {
        const fullPath = path.join(paths.projectRoot, relPath);
        const stats = fs.statSync(fullPath);
        const hash = computeFileHash(fullPath);

        files.push({
            relativePath: relPath,
            fullPath,
            hash,
            size: stats.size,
        });
    }

    return files;
}

/**
 * Compare local production files against manifest for incremental deployment
 */
export function scanChangedFiles(manifest) {
    const allFiles = getAllProductionFiles();
    const changedFiles = [];
    const unchangedFiles = [];

    for (const file of allFiles) {
        const record = manifest[file.relativePath];

        if (!record) {
            changedFiles.push({
                ...file,
                status: 'NEW',
            });
        } else if (record.hash !== file.hash) {
            changedFiles.push({
                ...file,
                status: 'MODIFIED',
            });
        } else {
            unchangedFiles.push(file);
        }
    }

    return {
        allFiles,
        changedFiles,
        unchangedFiles,
    };
}
