import { paths } from './config.js';
import { log, logStep, logSuccess, logWarn, logError, printSummaryReport } from './logger.js';
import { scanChangedFiles } from './file-scanner.js';
import { getManifest, updateManifestWithFiles } from './manifest.js';
import { generateDeploymentId, recordDeployment } from './history.js';
import { createPreDeployBackup } from './backup.js';

export async function runIncrementalDeployment(ftp, ftpConfig) {
    const deploymentId = generateDeploymentId();
    const startTime = new Date();
    const formattedStartTime = startTime.toISOString().replace('T', ' ').slice(0, 19);

    logStep(`STAGE 2: INCREMENTAL DEPLOYMENT [${deploymentId}]`);
    log('Comparing local production files against deployment manifest...');

    const manifest = getManifest();
    const { allFiles, changedFiles } = scanChangedFiles(manifest);

    log(`Total production files scanned: ${allFiles.length}`);
    log(`Changed / New files detected:   ${changedFiles.length}`);

    if (changedFiles.length === 0) {
        logSuccess('No local file changes detected since the last deployment. Production server is completely synchronized!');

        printSummaryReport({
            serverName: ftpConfig.serverName,
            status: 'SUCCESS (UP TO DATE)',
            deploymentId,
            deploymentType: 'INCREMENTAL',
            startTime: formattedStartTime,
            endTime: new Date().toISOString().replace('T', ' ').slice(0, 19),
            changedCount: 0,
            uploadedCount: 0,
            failedCount: 0,
            backupZip: null,
        });
        return;
    }

    log('\nFiles queued for incremental upload:');
    for (const file of changedFiles) {
        const sizeKb = (file.size / 1024).toFixed(1);
        log(`  • [${file.status}] ${file.relativePath} (${sizeKb} KB)`);
    }

    // 1. Detect remote root directory
    logStep('Verifying remote application root directory...');
    await ftp.detectRemoteRoot();

    // 2. Pre-deployment backup of only the affected remote files
    logStep(`Step 2: Creating pre-deployment local ZIP backup of ${changedFiles.length} affected file(s)...`);
    const backupResult = await createPreDeployBackup(ftp, changedFiles, 'incremental');

    // 3. Upload only changed files
    logStep(`Step 3: Uploading ${changedFiles.length} changed file(s) to production server...`);
    const successfullyUploaded = [];
    const failedFiles = [];

    for (let i = 0; i < changedFiles.length; i++) {
        const item = changedFiles[i];
        const progress = `[${i + 1}/${changedFiles.length}]`;

        log(`  ${progress} Uploading: ${item.relativePath}...`);
        const ok = await ftp.uploadFile(item.fullPath, item.relativePath);

        if (ok) {
            successfullyUploaded.push(item);
        } else {
            failedFiles.push(item.relativePath);
        }
    }

    // 4. Update deployment manifest for successfully uploaded files
    logStep('Step 4: Updating deployment manifest (deployment-manifest.json)...');
    updateManifestWithFiles(successfullyUploaded, deploymentId);
    logSuccess(`Manifest updated with ${successfullyUploaded.length} newly deployed file record(s).`);

    // 5. Record deployment history
    const endTime = new Date();
    const formattedEndTime = endTime.toISOString().replace('T', ' ').slice(0, 19);
    const durationSeconds = Math.round((endTime - startTime) / 1000);

    const isSuccess = failedFiles.length === 0 && successfullyUploaded.length > 0;
    const status = isSuccess ? 'SUCCESS' : (successfullyUploaded.length > 0 ? 'PARTIAL' : 'FAILED');

    const historyEntry = {
        deployment_id: deploymentId,
        timestamp: formattedStartTime,
        completed_at: formattedEndTime,
        duration_seconds: durationSeconds,
        type: 'INCREMENTAL',
        status,
        server: ftpConfig.serverName,
        files_scanned: allFiles.length,
        files_changed: changedFiles.length,
        files_uploaded: successfullyUploaded.length,
        files_failed: failedFiles.length,
        backup: backupResult?.zipPath || null,
        uploaded_files: successfullyUploaded.map(f => f.relativePath),
        failed_files: failedFiles,
    };

    recordDeployment(historyEntry);
    logSuccess('Incremental deployment recorded in deploy/state/deployment-history.json');

    printSummaryReport({
        serverName: ftpConfig.serverName,
        status,
        deploymentId,
        deploymentType: 'INCREMENTAL',
        startTime: formattedStartTime,
        endTime: formattedEndTime,
        changedCount: changedFiles.length,
        uploadedCount: successfullyUploaded.length,
        failedCount: failedFiles.length,
        backupZip: backupResult?.zipPath || null,
    });

    if (!isSuccess) {
        logError(`Incremental deployment encountered ${failedFiles.length} failed file(s).`);
        process.exit(1);
    }
}
