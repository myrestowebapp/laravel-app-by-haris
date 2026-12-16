import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const projectRoot = path.resolve(__dirname, '..');

const stateDir = path.join(projectRoot, 'deploy', 'state');
const backupsDir = path.join(projectRoot, 'deploy', 'backups');
const logsDir = path.join(projectRoot, 'deploy', 'logs');

export const paths = {
    projectRoot,
    deployDir: path.join(projectRoot, 'deploy'),
    stateDir,
    manifestFile: path.join(stateDir, 'deployment-manifest.json'),
    historyFile: path.join(stateDir, 'deployment-history.json'),
    backupsDir,
    logsDir,
};

/**
 * Extract FTP credentials and settings from key/sites.xml
 */
export function getFtpConfig() {
    const xmlPath = path.join(projectRoot, 'key', 'sites.xml');
    if (!fs.existsSync(xmlPath)) {
        throw new Error(`FTP configuration file not found at: ${xmlPath}`);
    }

    const xmlContent = fs.readFileSync(xmlPath, 'utf8');

    // Match the target server block named 'darulifta-live@2026'
    const serverMatch = xmlContent.match(/<Server>[\s\S]*?<Name>darulifta-live@2026<\/Name>[\s\S]*?<\/Server>/i);
    if (!serverMatch) {
        throw new Error('Server "darulifta-live@2026" not found in key/sites.xml');
    }

    const block = serverMatch[0];

    const hostMatch = block.match(/<Host>(.*?)<\/Host>/i);
    const portMatch = block.match(/<Port>(.*?)<\/Port>/i);
    const userMatch = block.match(/<User>(.*?)<\/User>/i);
    const passMatch = block.match(/<Pass\s+encoding="base64">(.*?)<\/Pass>/i);

    if (!hostMatch || !userMatch || !passMatch) {
        throw new Error('Incomplete FTP credentials in key/sites.xml (missing Host, User, or Pass)');
    }

    const host = hostMatch[1].trim();
    const port = portMatch ? parseInt(portMatch[1].trim(), 10) : 21;
    const user = userMatch[1].trim();

    // Decode Base64 password in memory only - never output or log
    const password = Buffer.from(passMatch[1].trim(), 'base64').toString('utf8');

    return {
        serverName: 'darulifta-live@2026',
        host,
        port,
        user,
        password, // In-memory only
    };
}

/**
 * Deployment exclusion and inclusion rules
 */
export const deployRules = {
    // Directories allowed for deployment
    whitelistedDirs: [
        'app',
        'bootstrap',
        'config',
        'database',
        'public',
        'resources',
        'routes',
        'vendor/mpdf/mpdf/src',
        'vendor/mpdf/mpdf/data',
        'vendor/mpdf/psr-http-message-shim/src',
        'vendor/mpdf/psr-log-aware-trait/src',
        'vendor/setasign/fpdi/src',
    ],

    // Root-level files allowed for deployment
    whitelistedRootFiles: [
        '.htaccess',
        'artisan',
        'composer.json',
        'composer.lock',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSans-Bold.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSans-BoldOblique.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSans-Oblique.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed-Bold.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed-BoldOblique.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed-Oblique.ttf',
        'vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed.ttf',
        'vendor/mpdf/mpdf/ttfonts/FreeSerif.ttf',
        'vendor/mpdf/mpdf/ttfonts/FreeSerifItalic.ttf',
        'vendor/mpdf/mpdf/ttfonts/XB Riyaz.ttf',
        'vendor/mpdf/mpdf/ttfonts/XB RiyazBd.ttf',
        'vendor/mpdf/mpdf/ttfonts/XB RiyazBdIt.ttf',
        'vendor/mpdf/mpdf/ttfonts/XB RiyazIt.ttf',
    ],

    // Paths and patterns strictly forbidden from being deployed
    blacklistedPatterns: [
        /^\.git/,
        /^node_modules/,
        // Generated per machine: the local copy lists development packages the server does not have
        /^bootstrap\/cache\/.*\.php$/,
        /^\.env/,
        /^storage/,
        /^deploy/,
        /^key/,
        /^public\/error_log\.txt$/,
        /^public\/uploads\/audit/,
        /^scratch/,
        /^tests/,
        /\.idea/,
        /\.vscode/,
        /\.phpunit\.cache/,
        /phpunit\.xml/,
        /sites\.xml/,
        /\.DS_Store/,
        /Thumbs\.db/,
    ],
};
