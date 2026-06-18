<?php
$composerOk = file_exists(__DIR__ . '/vendor/autoload.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>e-Sarkar User Data Importer</title>
<link rel="stylesheet" href="style.css" />
</head>
<body>

<header class="site-header">
    <div class="header-inner">
        <div class="logo-area">
            <svg class="logo-svg" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="36" height="36" rx="8" fill="#f47920"/>
                <text x="18" y="25" text-anchor="middle" font-size="18" font-weight="bold" fill="#fff" font-family="Arial">e</text>
            </svg>
            <span class="logo-text">e-Sarkar</span>
        </div>
        <span class="header-title">User Data Importer</span>
    </div>
</header>

<main class="main-container">

    <?php if (!$composerOk): ?>
    <div class="alert alert-error">
        &#9888; Composer dependencies not found. Run: <code>composer install</code>
    </div>
    <?php endif; ?>

    <!-- Upload Card -->
    <section class="card upload-card">
        <h2 class="card-title">Upload Document</h2>
        <p class="card-subtitle">Supported: <strong>.pdf</strong> &nbsp;&bull;&nbsp; <strong>.docx</strong> &nbsp;&bull;&nbsp; <strong>.doc</strong></p>

        <div class="upload-area" id="uploadArea">
            <!-- File icon (changes on upload) -->
            <div class="upload-file-icon" id="uploadFileIcon">
                <svg id="iconIdle" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="10" y="4" width="36" height="48" rx="4" fill="#e8edf5" stroke="#bcc8dc" stroke-width="2"/>
                    <rect x="38" y="4" width="8" height="10" rx="2" fill="#bcc8dc"/>
                    <line x1="18" y1="22" x2="38" y2="22" stroke="#bcc8dc" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="18" y1="30" x2="38" y2="30" stroke="#bcc8dc" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="18" y1="38" x2="30" y2="38" stroke="#bcc8dc" stroke-width="2.5" stroke-linecap="round"/>
                    <circle cx="50" cy="50" r="10" fill="#f47920"/>
                    <line x1="50" y1="45" x2="50" y2="55" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="45" y1="50" x2="55" y2="50" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/>
                </svg>
                <svg id="iconSuccess" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:none;">
                    <rect x="10" y="4" width="36" height="48" rx="4" fill="#e8f5ee" stroke="#27ae60" stroke-width="2"/>
                    <rect x="38" y="4" width="8" height="10" rx="2" fill="#27ae60"/>
                    <polyline points="18,30 26,38 42,20" stroke="#27ae60" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                    <circle cx="50" cy="50" r="10" fill="#27ae60"/>
                    <polyline points="45,50 49,54 56,46" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                </svg>
            </div>

            <p class="upload-main-text" id="uploadMainText">Drag &amp; drop your file here</p>
            <p class="upload-sub-text">or</p>
            <label class="btn btn-outline-dark" for="fileInput">Browse File</label>
            <input type="file" id="fileInput" accept=".pdf,.docx,.doc" hidden />

            <div class="file-info-box" id="fileInfoBox" style="display:none;">
                <span class="file-info-icon" id="fileTypeIcon">📄</span>
                <div class="file-info-text">
                    <span class="file-info-name" id="fileInfoName"></span>
                    <span class="file-info-size" id="fileInfoSize"></span>
                </div>
                <button class="file-remove-btn" id="fileRemoveBtn" title="Remove file">&#10005;</button>
            </div>
        </div>

        <button class="btn btn-primary full-btn" id="parseBtn" disabled>
            <span class="btn-icon">&#10150;</span> Extract &amp; Preview
        </button>
    </section>

    <!-- Preview Card -->
    <section class="card preview-card" id="previewCard" style="display:none;">
        <h2 class="card-title">Review &amp; Update User Details</h2>
        <p class="card-subtitle">Current details are shown for reference. Edit the updated values below, then save.</p>
        <div id="previewGrid"></div>
        <div class="btn-row">
            <button class="btn btn-ghost" id="resetBtn">&#8634; Upload Another</button>
            <button class="btn btn-primary" id="saveBtn">&#10003; Update Database</button>
        </div>
    </section>

</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> e-Sarkar &mdash; Government User Data Importer</p>
</footer>

<!-- Overlay -->
<div class="overlay" id="overlay">
    <div class="spinner"></div>
    <p class="spinner-text" id="spinnerText">Processing...</p>
</div>

<!-- Modal: Login ID required -->
<div class="modal-backdrop" id="modalLoginId">
    <div class="modal">
        <div class="modal-icon warn">&#9888;</div>
        <h3>Login ID Not Found</h3>
        <p>User <strong id="loginModalUserLabel"></strong> is missing an e-Sarkar Login ID. Enter the <strong>existing</strong> Login ID for this user so we know which record to update.</p>
        <div class="modal-field">
            <label>e-Sarkar Login ID</label>
            <div class="input-row">
                <input type="text" id="manualLoginId" placeholder="e.g. je3-effi-ukitps" />
            </div>
            <span class="field-hint">Must match the user's existing Login ID exactly.</span>
        </div>
        <div class="modal-actions">
            <button class="btn btn-primary" id="loginIdConfirmBtn">Confirm &amp; Continue</button>
        </div>
    </div>
</div>

<!-- Modal: Missing fields -->
<div class="modal-backdrop" id="modalMissing">
    <div class="modal">
        <div class="modal-icon warn">&#9888;</div>
        <h3>Missing Fields Detected</h3>
        <p>These fields could not be extracted for <strong id="missingUserLabel"></strong>:</p>
        <ul class="missing-list" id="missingList"></ul>
        <div class="modal-actions two-col">
            <button class="btn btn-outline-dark" id="fillMissingBtn">Enter Manually</button>
            <button class="btn btn-ghost" id="skipMissingBtn">Skip (use &mdash;)</button>
        </div>
    </div>
</div>

<!-- Modal: Fill missing manually -->
<div class="modal-backdrop" id="modalFillMissing">
    <div class="modal modal-large">
        <div class="modal-icon info">&#9998;</div>
        <h3>Enter Missing Fields</h3>
        <div id="missingFieldsForm" class="modal-fields-grid"></div>
        <div class="modal-actions">
            <button class="btn btn-ghost" id="cancelFillBtn">Cancel</button>
            <button class="btn btn-primary" id="confirmFillBtn">Confirm</button>
        </div>
    </div>
</div>

<!-- Modal: Update issue -->
<div class="modal-backdrop" id="modalDuplicate">
    <div class="modal">
        <div class="modal-icon error">&#10005;</div>
        <h3>Update Could Not Be Completed</h3>
        <p id="duplicateMsg"></p>
        <div class="modal-actions">
            <button class="btn btn-primary" id="duplicateOkBtn">OK</button>
        </div>
    </div>
</div>

<!-- Modal: Success -->
<div class="modal-backdrop" id="modalSuccess">
    <div class="modal">
        <div class="modal-icon success">&#10003;</div>
        <h3>Updated Successfully!</h3>
        <p id="successMsg"></p>
        <div class="modal-actions">
            <button class="btn btn-primary" id="successOkBtn">Done</button>
        </div>
    </div>
</div>

<!-- Modal: Alert -->
<div class="modal-backdrop" id="modalAlert">
    <div class="modal">
        <div class="modal-icon warn" id="alertIcon">&#9888;</div>
        <h3 id="alertTitle">Notice</h3>
        <p id="alertMsg"></p>
        <div class="modal-actions">
            <button class="btn btn-primary" id="alertOkBtn">OK</button>
        </div>
    </div>
</div>

<script src="app.js"></script>
</body>
</html>