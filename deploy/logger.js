import fs from 'fs';
import path from 'path';
import { paths } from './config.js';

let logStream = null;
let currentPassword = '';

export function initLogger(passwordToRedact = '') {
    currentPassword = passwordToRedact;
    if (!fs.existsSync(paths.logsDir)) {
        fs.mkdirSync(paths.logsDir, { recursive: true });
    }

    const today = new Date().toISOString().slice(0, 10);
    const logFilePath = path.join(paths.logsDir, `deploy-${today}.log`);
    logStream = fs.createWriteStream(logFilePath, { flags: 'a' });
}

function sanitize(message) {
    if (typeof message !== 'string') {
        message = String(message);
    }
    if (currentPassword && currentPassword.length > 2) {
        message = message.split(currentPassword).join('********');
    }
    return message;
}

export function log(msg = '') {
    const cleanMsg = sanitize(msg);
    const timestamp = new Date().toISOString().replace('T', ' ').slice(0, 19);
    console.log(cleanMsg);
    if (logStream && !logStream.writableEnded && !logStream.destroyed) {
        logStream.write(`[${timestamp}] ${cleanMsg}\n`);
    }
}

export function logStep(title) {
    log(`\n▶ ${title}`);
}

export function logSuccess(msg) {
    log(`  ✔ ${msg}`);
}

export function logWarn(msg) {
    log(`  ⚠ ${msg}`);
}

export function logError(msg) {
    log(`  ✖ ERROR: ${msg}`);
}

export function printSummaryReport(report) {
    const sep = '='.repeat(48);
    const summary = [
        '',
        sep,
        'DARUL IFTA KAUZARIYYA DEPLOYMENT REPORT',
        sep,
        `Deployment ID:   ${report.deploymentId || 'N/A'}`,
        `Deployment Type: ${report.deploymentType || 'N/A'}`,
        `Server:          ${report.serverName}`,
        `Status:          ${report.status.toUpperCase()}`,
        `Start Time:      ${report.startTime}`,
        `End Time:        ${report.endTime}`,
        `Files Scanned:   ${report.changedCount}`,
        `Files Uploaded:  ${report.uploadedCount}`,
        `Files Failed:    ${report.failedCount}`,
        `Backup ZIP:      ${report.backupZip || 'None (No remote files changed)'}`,
        `History Record:  deploy/state/deployment-history.json`,
        sep,
    ].join('\n');

    console.log(summary);
    if (logStream) {
        logStream.write(summary + '\n\n');
        logStream.end();
    }
}
