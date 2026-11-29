import fs from 'fs';
import { paths } from './config.js';

/**
 * Generate a unique deployment ID: DEP-YYYYMMDD-HHmmss
 */
export function generateDeploymentId() {
    const d = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `DEP-${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}-${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}`;
}

/**
 * Get all historical deployment records
 */
export function getDeploymentHistory() {
    if (!fs.existsSync(paths.historyFile)) {
        return [];
    }
    try {
        const raw = fs.readFileSync(paths.historyFile, 'utf8');
        return JSON.parse(raw);
    } catch {
        return [];
    }
}

/**
 * Check whether a successful initial full deployment has occurred
 */
export function hasSuccessfulInitialDeployment() {
    const history = getDeploymentHistory();
    return history.some(entry => entry.type === 'INITIAL' && entry.status === 'SUCCESS');
}

/**
 * Record a deployment entry permanently into deployment-history.json
 */
export function recordDeployment(entry) {
    if (!fs.existsSync(paths.stateDir)) {
        fs.mkdirSync(paths.stateDir, { recursive: true });
    }

    const history = getDeploymentHistory();
    history.push(entry);

    fs.writeFileSync(paths.historyFile, JSON.stringify(history, null, 2), 'utf8');
}
