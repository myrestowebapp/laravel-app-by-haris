import { paths } from './config.js';
import { log, logStep, logSuccess, logWarn, logError, printSummaryReport } from './logger.js';
import { getAllProductionFiles } from './file-scanner.js';
import { updateManifestWithFiles } from './manifest.js';
import { generateDeploymentId, recordDeployment } from './history.js';
import { createPreDeployBackup } from './backup.js';

export async function runInitialDeployment(ftp, ftpConfig) {
    const deploymentId = generateDeploymentId();
    const startTime = new Date();
    const formattedStartTime = startTime.toISOString().replace('T', ' ').slice(0, 19);

    logStep(`STAGE 1: INITIAL FULL DEPLOYMENT [${deploymentId}]`);
    log('Scanning all local production-required files...');

    const productionFiles = getAllProductionFiles();
    logSuccess(`Identified ${productionFiles.length} production file(s) for initial synchronization.`);

    // 1. Detect remote root directory
    logStep('Verifying remote application root directory...');
    await ftp.detectRemoteRoot();

    // 2. Pre-deployment backup of existing remote files
    logStep('Step 2: Creating pre-deployment local ZIP backup of existing production files...');
    const backupResult = await createPreDeployBackup(ftp, productionFiles, 'initial');

    // 3. Upload all production files
    logStep(`Step 3: Uploading ${productionFiles.length} production file(s) to Bluehost server...`);
    const successfullyUploaded = [];
    const failedFiles = [];

    for (let i = 0; i < productionFiles.length; i++) {
        const item = productionFiles[i];
        const progress = `[${i + 1}/${productionFiles.length}]`;

        log(`  ${progress} Uploading: ${item.relativePath}...`);
        const ok = await ftp.uploadFile(item.fullPath, item.relativePath);

        if (ok) {
            successfullyUploaded.push(item);
        } else {
            failedFiles.push(item.relativePath);
        }
    }

    // 4. Update deployment manifest
    logStep('Step 4: Initializing local deployment manifest (deployment-manifest.json)...');
    updateManifestWithFiles(successfullyUploaded, deploymentId);
    logSuccess(`Manifest initialized with ${successfullyUploaded.length} deployed file record(s).`);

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
        type: 'INITIAL',
        status,
        server: ftpConfig.serverName,
        files_scanned: productionFiles.length,
        files_changed: productionFiles.length,
        files_uploaded: successfullyUploaded.length,
        files_failed: failedFiles.length,
        backup: backupResult?.zipPath || null,
        uploaded_files: successfullyUploaded.map(f => f.relativePath),
        failed_files: failedFiles,
    };

    recordDeployment(historyEntry);
    logSuccess('Initial deployment permanently recorded in deploy/state/deployment-history.json');

    printSummaryReport({
        serverName: ftpConfig.serverName,
        status,
        deploymentId,
        deploymentType: 'INITIAL',
        startTime: formattedStartTime,
        endTime: formattedEndTime,
        changedCount: productionFiles.length,
        uploadedCount: successfullyUploaded.length,
        failedCount: failedFiles.length,
        backupZip: backupResult?.zipPath || null,
    });

    if (!isSuccess) {
        logError(`Initial deployment encountered ${failedFiles.length} failed file(s).`);
        process.exit(1);
    }
}
