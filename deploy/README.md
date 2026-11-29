# Darul Ifta Kauzariyya Production FTP Deployment System

A safe, modular, one-command deployment system for the Darul Ifta Kauzariyya Laravel application hosted on Bluehost.

---

## Command

To deploy from anywhere in the project:

```bash
npm run deploy
```

---

## Two Deployment Stages

The system automatically detects whether this is the **first (initial)** deployment or a **subsequent (incremental)** deployment by reading `deploy/state/deployment-history.json`.

### 1. Stage 1 – Initial Full Deployment
* Triggered automatically when no prior successful initial deployment exists.
* Scans all production-required application files (`app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `artisan`, `composer.json`, `composer.lock`).
* Connects to Bluehost FTP and verifies the remote application root (`/`).
* Creates a local pre-deployment backup of all existing remote files that will be replaced into:
  `deploy/backups/initial-backup-YYYY-MM-DD-HHmmss.zip`
* Uploads the complete production file set.
* Initializes `deploy/state/deployment-manifest.json` with file hashes and deployment IDs.
* Appends an `INITIAL` record with full telemetry into `deploy/state/deployment-history.json`.

### 2. Stage 2 – Incremental Deployment
* Triggered on all future executions of `npm run deploy`.
* Compares current local file SHA-256 hashes against `deploy/state/deployment-manifest.json`.
* Identifies newly created or modified files.
* If nothing changed, exits immediately without unnecessary network transfers.
* Downloads the previous remote versions of only the affected files into:
  `deploy/backups/deployment-backup-YYYY-MM-DD-HHmmss.zip`
* Directly uploads only the changed files.
* Updates `deploy/state/deployment-manifest.json` for successfully uploaded files.
* Appends an `INCREMENTAL` record into `deploy/state/deployment-history.json`.

---

## Architecture

```text
deploy/
│
├── deploy.js                  # Master CLI entrypoint & automatic stage router
├── config.js                  # In-memory XML parser for key/sites.xml & exclusion rules
├── ftp-client.js              # High-reliability basic-ftp client with retry & root detection
├── initial-deployment.js      # Stage 1: Full initial sync with pre-deploy ZIP backup
├── incremental-deployment.js  # Stage 2: Fast delta sync based on manifest comparison
├── file-scanner.js            # SHA-256 hash scanner across whitelisted Laravel directories
├── manifest.js                # State manager for deployment-manifest.json
├── backup.js                  # Pre-deploy remote file downloader & ZipArchive packager
├── history.js                 # Permanent deployment history manager (deployment-history.json)
├── logger.js                  # Console & file logger with password redaction & report formatter
│
├── state/                     # Permanent local deployment records
│   ├── deployment-manifest.json
│   └── deployment-history.json
│
├── backups/                   # Local pre-deploy ZIP archives (git-ignored)
│
├── logs/                      # Timestamped deployment execution logs (git-ignored)
│
└── README.md
```

---

## Security & Protection Rules

* **`.env` is NEVER touched or overwritten:** Server credentials and environment secrets remain completely intact on the host.
* **Storage and user data are untouched:** User uploads and cache in `storage/` are strictly excluded.
* **No hardcoded credentials:** The FTP password from `key/sites.xml` is decoded in memory only and is sanitized from all console output, logs, and committed files.
* **Windows compatible:** Native Node.js path handling with standard POSIX normalization for FTP paths.
