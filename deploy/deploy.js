import { getFtpConfig, paths } from './config.js';
import { initLogger, log, logStep, logSuccess, logError } from './logger.js';
import { FtpClientWrapper } from './ftp-client.js';
import { hasSuccessfulInitialDeployment } from './history.js';
import { runInitialDeployment } from './initial-deployment.js';
import { runIncrementalDeployment } from './incremental-deployment.js';

async function main() {
    let ftpConfig;
    try {
        ftpConfig = getFtpConfig();
    } catch (err) {
        console.error(`✖ Configuration Error: ${err.message}`);
        process.exit(1);
    }

    initLogger(ftpConfig.password);

    log('================================================');
    log('DARUL IFTA KAUZARIYYA ONE-COMMAND FTP DEPLOYMENT');
    log('================================================');
    log(`Target Server: ${ftpConfig.serverName} (${ftpConfig.host})`);
    log(`User:          ${ftpConfig.user}`);
    log(`Project Root:  ${paths.projectRoot}`);

    const args = process.argv.slice(2);
    const forceInitial = args.includes('--initial') || args.includes('--full');
    const forceIncremental = args.includes('--incremental');

    let isInitial = false;
    if (forceInitial) {
        isInitial = true;
        log('Mode override: Forcing INITIAL FULL DEPLOYMENT via CLI flag.');
    } else if (forceIncremental) {
        isInitial = false;
        log('Mode override: Forcing INCREMENTAL DEPLOYMENT via CLI flag.');
    } else {
        isInitial = !hasSuccessfulInitialDeployment();
        log(`Automatic Mode Detection: ${isInitial ? 'No recorded initial deployment found -> Executing INITIAL FULL DEPLOYMENT' : 'Successful initial deployment found -> Executing INCREMENTAL DEPLOYMENT'}`);
    }

    const ftp = new FtpClientWrapper(ftpConfig);

    try {
        await ftp.connect();

        if (isInitial) {
            await runInitialDeployment(ftp, ftpConfig);
        } else {
            await runIncrementalDeployment(ftp, ftpConfig);
        }
    } catch (err) {
        logError(`Fatal deployment error: ${err.message}`);
        process.exit(1);
    } finally {
        ftp.close();
    }
}

main().catch(err => {
    console.error('Fatal Deployment Exception:', err);
    process.exit(1);
});
