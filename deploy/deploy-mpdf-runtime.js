import fs from 'fs';
import path from 'path';
import { randomBytes } from 'crypto';
import { Readable } from 'stream';
import { ZipArchive } from 'archiver';
import { getFtpConfig, paths } from './config.js';
import { FtpClientWrapper } from './ftp-client.js';
import { scanChangedFiles } from './file-scanner.js';
import { getManifest, updateManifestWithFiles } from './manifest.js';
import { generateDeploymentId, recordDeployment } from './history.js';
import { createPreDeployBackup } from './backup.js';

const servicePath = 'app/Services/FatwaAnswerSheetService.php';
const packagePrefixes = [
    'vendor/mpdf/mpdf/src/',
    'vendor/mpdf/mpdf/data/',
    'vendor/mpdf/mpdf/ttfonts/',
    'vendor/mpdf/psr-http-message-shim/src/',
    'vendor/mpdf/psr-log-aware-trait/src/',
    'vendor/setasign/fpdi/src/',
];
const requiredFontNames = [
    'DejaVuSans-Bold.ttf', 'DejaVuSans-BoldOblique.ttf', 'DejaVuSans-Oblique.ttf', 'DejaVuSans.ttf',
    'DejaVuSansCondensed-Bold.ttf', 'DejaVuSansCondensed-BoldOblique.ttf',
    'DejaVuSansCondensed-Oblique.ttf', 'DejaVuSansCondensed.ttf',
    'FreeSerif.ttf', 'FreeSerifItalic.ttf',
    'XB Riyaz.ttf', 'XB RiyazBd.ttf', 'XB RiyazBdIt.ttf', 'XB RiyazIt.ttf',
].map(name => `vendor/mpdf/mpdf/ttfonts/${name}`);

function isPackageFile(file) {
    return packagePrefixes.some(prefix => file.relativePath.startsWith(prefix))
        || requiredFontNames.includes(file.relativePath);
}

async function collectRemoteFiles(ftp, relativeDir) {
    const files = [];
    let entries;
    try {
        entries = await ftp.client.list(ftp.toRemotePath(relativeDir));
    } catch {
        return files;
    }

    for (const entry of entries) {
        if (entry.name === '.' || entry.name === '..') continue;
        const relativePath = `${relativeDir}/${entry.name}`;
        if (entry.isDirectory) files.push(...await collectRemoteFiles(ftp, relativePath));
        else files.push(relativePath);
    }
    return files;
}

async function createPackageZip(files, zipPath) {
    await new Promise((resolve, reject) => {
        const output = fs.createWriteStream(zipPath);
        const archive = new ZipArchive({ zlib: { level: 6 } });
        output.on('close', resolve);
        output.on('error', reject);
        archive.on('error', reject);
        archive.pipe(output);
        for (const file of files) {
            archive.file(file.fullPath, { name: file.relativePath });
        }
        archive.finalize();
    });
}

async function main() {
    const ftpConfig = getFtpConfig();
    const ftp = new FtpClientWrapper(ftpConfig);
    const startTime = new Date();
    const deploymentId = generateDeploymentId();
    const time = () => new Date().toISOString().replace('T', ' ').slice(0, 19);
    const zipPath = path.join(paths.backupsDir, `mpdf-runtime-${deploymentId}.zip`);
    const zipName = `mpdf-runtime-${deploymentId}.zip`;
    const probeName = `_mpdf_install_${randomBytes(10).toString('hex')}.php`;
    const token = randomBytes(24).toString('hex');
    let archiveUploaded = false;
    let probeUploaded = false;
    let extracted = false;
    let backupResult = { zipPath: null, backedUpCount: 0 };
    let allFiles = [];
    let packageFiles = [];
    let deployedFiles = [];
    let failedFiles = [];

    try {
        const scan = scanChangedFiles(getManifest());
        allFiles = scan.allFiles;
        const changed = scan.changedFiles;
        packageFiles = changed.filter(isPackageFile);
        const serviceFile = changed.find(file => file.relativePath === servicePath);
        if (!serviceFile || packageFiles.length === 0) {
            throw new Error('Expected the PDF service change and missing locked renderer files were not found in the deployment scan.');
        }

        fs.mkdirSync(paths.backupsDir, { recursive: true });
        await createPackageZip(packageFiles, zipPath);

        await ftp.connect();
        await ftp.detectRemoteRoot();

        const existingPackagePaths = new Set();
        for (const root of ['vendor/mpdf', 'vendor/setasign']) {
            for (const remotePath of await collectRemoteFiles(ftp, root)) existingPackagePaths.add(remotePath);
        }
        const packageTargets = packageFiles.filter(file => existingPackagePaths.has(file.relativePath));
        const backupTargets = [serviceFile, ...packageTargets];
        backupResult = await createPreDeployBackup(ftp, backupTargets, 'incremental');

        const archiveRelativePath = `storage/app/${zipName}`;
        if (!await ftp.uploadFile(zipPath, archiveRelativePath)) {
            throw new Error('Could not upload the private PDF dependency archive.');
        }
        archiveUploaded = true;

        const allowedPaths = packageFiles.map(file => file.relativePath);
        const allowedJson = Buffer.from(JSON.stringify(allowedPaths)).toString('base64');
        const overwritableJson = Buffer.from(JSON.stringify([...existingPackagePaths])).toString('base64');
        const probeSource = `<?php
$expected = '${token}';
if (!isset($_GET['k']) || !hash_equals($expected, (string) $_GET['k'])) { http_response_code(404); exit; }
header('Content-Type: application/json');
$root = dirname(__DIR__);
$archivePath = $root . '/storage/app/${zipName}';
$allowed = json_decode(base64_decode('${allowedJson}'), true);
$overwritable = array_fill_keys(json_decode(base64_decode('${overwritableJson}'), true), true);
$zip = new ZipArchive();
try {
    if (!is_writable($root . '/vendor')) throw new RuntimeException('The production vendor directory is not writable by the web process.');
    if ($zip->open($archivePath) !== true) throw new RuntimeException('Package archive could not be opened.');
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\\\', '/', $zip->getNameIndex($i));
        if (str_ends_with($name, '/')) continue;
        if (!in_array($name, $allowed, true) || str_contains($name, '../') || str_starts_with($name, '/')) throw new RuntimeException('Archive entry is outside the approved package file list.');
        if (is_file($root . '/' . $name) && !isset($overwritable[$name])) throw new RuntimeException('Refusing to overwrite an unbacked-up production file.');
        $names[] = $name;
    }
    if (count($names) !== count($allowed)) throw new RuntimeException('Package archive file count does not match the approved list.');
    if (!$zip->extractTo($root)) throw new RuntimeException('Package extraction failed.');
    $zip->close();
    foreach ($names as $name) @chmod($root . '/' . $name, 0644);
    foreach (['vendor/mpdf/mpdf/src/Config/ConfigVariables.php', 'vendor/mpdf/mpdf/src/Mpdf.php', 'vendor/setasign/fpdi/src/Fpdi.php'] as $required) {
        if (!is_file($root . '/' . $required)) throw new RuntimeException('A required PDF renderer file is missing after extraction.');
    }
    @unlink($archivePath);
    echo json_encode(['ok' => true, 'files' => count($names)]);
} catch (Throwable $e) {
    if ($zip->status === ZipArchive::ER_OK) $zip->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}`;

        await ftp.client.uploadFrom(Readable.from([probeSource]), ftp.toRemotePath(`public/${probeName}`));
        probeUploaded = true;
        const response = await fetch(`https://daruliftakauzariyya.com/${probeName}?k=${token}`, {
            signal: AbortSignal.timeout(120000),
        });
        const result = await response.json();
        if (!response.ok || !result.ok || result.files !== packageFiles.length) {
            throw new Error(`Production package installation failed: ${JSON.stringify(result)}`);
        }
        extracted = true;
        deployedFiles.push(...packageFiles);

        if (await ftp.uploadFile(serviceFile.fullPath, serviceFile.relativePath)) deployedFiles.push(serviceFile);
        else failedFiles.push(serviceFile.relativePath);

        if (failedFiles.length === 0) {
            const manifestItems = [...packageFiles, serviceFile];
            updateManifestWithFiles(manifestItems, deploymentId);
            recordDeployment({
                deployment_id: deploymentId,
                timestamp: time(),
                completed_at: time(),
                duration_seconds: Math.round((Date.now() - startTime.getTime()) / 1000),
                type: 'INCREMENTAL',
                status: 'SUCCESS',
                server: ftpConfig.serverName,
                files_scanned: allFiles.length,
                files_changed: manifestItems.length,
                files_uploaded: manifestItems.length,
                files_failed: 0,
                backup: backupResult.zipPath,
                uploaded_files: manifestItems.map(file => file.relativePath),
                failed_files: [],
            });
            console.log(JSON.stringify({ deployment_id: deploymentId, status: 'SUCCESS', files_uploaded: manifestItems.length, backup: backupResult.zipPath, package_zip_bytes: fs.statSync(zipPath).size }));
        } else {
            recordDeployment({
                deployment_id: deploymentId,
                timestamp: time(),
                completed_at: time(),
                duration_seconds: Math.round((Date.now() - startTime.getTime()) / 1000),
                type: 'INCREMENTAL', status: 'PARTIAL', server: ftpConfig.serverName,
                files_scanned: allFiles.length, files_changed: packageFiles.length + 1,
                files_uploaded: deployedFiles.length, files_failed: failedFiles.length,
                backup: backupResult.zipPath, uploaded_files: deployedFiles.map(file => file.relativePath), failed_files: failedFiles,
            });
            updateManifestWithFiles(deployedFiles, deploymentId);
            throw new Error(`Package installed, but app service upload failed: ${failedFiles.join(', ')}`);
        }
    } catch (error) {
        if (!extracted) console.error(`PDF dependency deployment failed: ${error.message}`);
        process.exitCode = 1;
    } finally {
        if (probeUploaded) {
            try { await ftp.client.remove(ftp.toRemotePath(`public/${probeName}`)); } catch { /* Report by remote presence check below. */ }
        }
        if (archiveUploaded) {
            try { await ftp.client.remove(ftp.toRemotePath(`storage/app/${zipName}`)); } catch { /* PHP installer normally removes it. */ }
        }
        ftp.close();
        try { if (fs.existsSync(zipPath)) fs.unlinkSync(zipPath); } catch { /* Keep deploy process output concise. */ }
    }
}

main().catch(error => {
    console.error(`PDF dependency deployment aborted: ${error.message}`);
    process.exitCode = 1;
});
