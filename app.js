(function () {
    'use strict';

    const fileInput        = document.getElementById('fileInput');
    const uploadArea       = document.getElementById('uploadArea');
    const uploadMainText   = document.getElementById('uploadMainText');
    const fileInfoBox      = document.getElementById('fileInfoBox');
    const fileInfoName     = document.getElementById('fileInfoName');
    const fileInfoSize     = document.getElementById('fileInfoSize');
    const fileTypeIcon     = document.getElementById('fileTypeIcon');
    const fileRemoveBtn    = document.getElementById('fileRemoveBtn');
    const iconIdle         = document.getElementById('iconIdle');
    const iconSuccess      = document.getElementById('iconSuccess');
    const parseBtn         = document.getElementById('parseBtn');
    const previewCard      = document.getElementById('previewCard');
    const previewGrid      = document.getElementById('previewGrid');
    const saveBtn          = document.getElementById('saveBtn');
    const resetBtn         = document.getElementById('resetBtn');
    const overlay          = document.getElementById('overlay');
    const spinnerText      = document.getElementById('spinnerText');

    const modalLoginId     = document.getElementById('modalLoginId');
    const loginModalUser   = document.getElementById('loginModalUserLabel');
    const manualLoginId    = document.getElementById('manualLoginId');
    const loginIdConfirm   = document.getElementById('loginIdConfirmBtn');

    const modalMissing     = document.getElementById('modalMissing');
    const missingUserLabel = document.getElementById('missingUserLabel');
    const missingList      = document.getElementById('missingList');
    const fillMissingBtn   = document.getElementById('fillMissingBtn');
    const skipMissingBtn   = document.getElementById('skipMissingBtn');

    const modalFillMissing  = document.getElementById('modalFillMissing');
    const missingFieldsForm = document.getElementById('missingFieldsForm');
    const cancelFillBtn     = document.getElementById('cancelFillBtn');
    const confirmFillBtn    = document.getElementById('confirmFillBtn');

    const modalDuplicate   = document.getElementById('modalDuplicate'); // now used for "not found / update issue"
    const duplicateMsg     = document.getElementById('duplicateMsg');
    const duplicateOkBtn   = document.getElementById('duplicateOkBtn');

    const modalSuccess     = document.getElementById('modalSuccess');
    const successMsg       = document.getElementById('successMsg');
    const successOkBtn     = document.getElementById('successOkBtn');

    const modalAlert       = document.getElementById('modalAlert');
    const alertTitle       = document.getElementById('alertTitle');
    const alertMsgEl       = document.getElementById('alertMsg');
    const alertOkBtn       = document.getElementById('alertOkBtn');

    // ── State ────────────────────────────────────────────────
    // usersData is an array of records: { old: {...}, updated: {...} }
    // "old"     = read-only reference snapshot of the existing user
    // "updated" = editable values that will actually be saved (UPDATE)
    let selectedFile     = null;
    let usersData        = [];
    let currentUserIndex = 0;
    let afterLoginCallback   = null;
    let afterMissingCallback = null;

    const FIELD_LABELS = {
        login_id:    'e-Sarkar Login ID',
        urja_no:     'e-Urja No',
        full_name:   'Full Name',
        section:     'Section',
        designation: 'Designation',
        phone:       'Phone No',
        email:       'Email Address',
        dob:         'Date of Birth',
    };

    const ALL_FIELDS = ['login_id', 'urja_no', 'full_name', 'section', 'designation', 'phone', 'email', 'dob'];

    // Fields that must exist (in the UPDATED record) before saving
    const MANDATORY_FIELDS = ['full_name', 'phone', 'email', 'designation', 'section'];

    const EXT_ICONS = { pdf: '📕', docx: '📘', doc: '📗' };

    // ── Helpers ──────────────────────────────────────────────
    function showOverlay(t) { spinnerText.textContent = t || 'Processing...'; overlay.classList.add('active'); }
    function hideOverlay()  { overlay.classList.remove('active'); }
    function showModal(m)   { m.classList.add('active'); }
    function hideModal(m)   { m.classList.remove('active'); }
    function showAlert(title, msg) {
        alertTitle.textContent = title;
        alertMsgEl.textContent = msg;
        showModal(modalAlert);
    }
    function formatBytes(b) {
        if (b < 1024) return b + ' B';
        if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
        return (b / 1048576).toFixed(1) + ' MB';
    }

    // ── File handling ────────────────────────────────────────
    uploadArea.addEventListener('click', function (e) {
        if (!e.target.closest('.file-info-box') && !e.target.classList.contains('btn-outline-dark')) {
            fileInput.click();
        }
    });
    uploadArea.addEventListener('dragover',  function (e) { e.preventDefault(); uploadArea.classList.add('drag-over'); });
    uploadArea.addEventListener('dragleave', function ()  { uploadArea.classList.remove('drag-over'); });
    uploadArea.addEventListener('drop', function (e) {
        e.preventDefault();
        uploadArea.classList.remove('drag-over');
        if (e.dataTransfer.files.length) handleFileSelect(e.dataTransfer.files[0]);
    });
    fileInput.addEventListener('change', function () { if (this.files.length) handleFileSelect(this.files[0]); });
    fileRemoveBtn.addEventListener('click', function (e) { e.stopPropagation(); clearFile(); });

    function handleFileSelect(file) {
        const ext = file.name.split('.').pop().toLowerCase();
        if (!['pdf', 'docx', 'doc'].includes(ext)) {
            showAlert('Invalid File', 'Please upload a PDF, DOCX, or DOC file only.');
            return;
        }
        selectedFile = file;
        iconIdle.style.display    = 'none';
        iconSuccess.style.display = 'block';
        uploadArea.classList.add('has-file');
        uploadMainText.textContent = 'File ready to extract';
        fileTypeIcon.textContent  = EXT_ICONS[ext] || '📄';
        fileInfoName.textContent  = file.name;
        fileInfoSize.textContent  = formatBytes(file.size);
        fileInfoBox.style.display = 'flex';
        parseBtn.disabled = false;
        previewCard.style.display = 'none';
        previewGrid.innerHTML = '';
        usersData = [];
    }

    function clearFile() {
        selectedFile = null;
        fileInput.value = '';
        iconIdle.style.display    = 'block';
        iconSuccess.style.display = 'none';
        uploadArea.classList.remove('has-file', 'drag-over');
        uploadMainText.textContent = 'Drag & drop your file here';
        fileInfoBox.style.display  = 'none';
        parseBtn.disabled = true;
        previewCard.style.display = 'none';
        previewGrid.innerHTML = '';
        usersData = [];
    }

    // ── Extract ──────────────────────────────────────────────
    parseBtn.addEventListener('click', function () {
        if (!selectedFile) { showAlert('No File', 'Select a document first.'); return; }
        showOverlay('Extracting data from document...');
        const fd = new FormData();
        fd.append('document', selectedFile);
        fetch('process.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(function (resp) {
                hideOverlay();
                if (resp.error) { showAlert('Extraction Error', resp.error); return; }
                usersData = resp.records || [];
                if (usersData.length === 0) {
                    showAlert('No Data', 'No user update records could be extracted from this document.');
                    return;
                }
                currentUserIndex = 0;
                processNextUser();
            })
            .catch(function (err) {
                hideOverlay();
                showAlert('Network Error', err.message);
            });
    });

    // ── Process records one by one ───────────────────────────
    function processNextUser() {
        if (currentUserIndex >= usersData.length) {
            renderAllUsers();
            return;
        }
        try {
            const record = usersData[currentUserIndex];
            checkLoginId(record, function () {
                checkMissingFields(record, function () {
                    currentUserIndex++;
                    processNextUser();
                });
            });
        } catch (e) {
            showAlert('Error', 'Something went wrong processing user ' + (currentUserIndex + 1) + ': ' + e.message);
            renderAllUsers();
        }
    }

    // ── Login ID check ───────────────────────────────────────
    // The Login ID identifies WHICH existing record to update, so it
    // can't be auto-generated — it must match a real user already in
    // the database. If missing, ask for it manually.
    function checkLoginId(record, done) {
        if (record.updated.login_id && record.updated.login_id.trim() !== '') { done(); return; }
        loginModalUser.textContent = 'User ' + (currentUserIndex + 1) +
            (record.updated.full_name ? ' (' + record.updated.full_name + ')' : '');
        manualLoginId.value = '';
        afterLoginCallback = function (id) {
            record.updated.login_id = id;
            record.old.login_id     = id;
            done();
        };
        showModal(modalLoginId);
    }

    loginIdConfirm.addEventListener('click', function () {
        try {
            const val = manualLoginId.value.trim();
            if (!val) { showAlert('Login ID Required', 'Please enter the existing e-Sarkar Login ID for this user.'); return; }
            hideModal(modalLoginId);
            if (afterLoginCallback) { afterLoginCallback(val); afterLoginCallback = null; }
        } catch (e) {
            hideModal(modalLoginId);
            showAlert('Error', 'Something went wrong continuing after Login ID: ' + e.message);
            renderAllUsers();
        }
    });

    // ── Missing fields check (on the UPDATED/merged record) ──
    function checkMissingFields(record, done) {
        const missing = MANDATORY_FIELDS.filter(k => !record.updated[k] || record.updated[k].trim() === '');
        if (missing.length === 0) { done(); return; }
        missingUserLabel.textContent = 'User ' + (currentUserIndex + 1) +
            (record.updated.full_name ? ' (' + record.updated.full_name + ')' : '');
        missingList.innerHTML = '';
        missing.forEach(function (k) {
            const li = document.createElement('li');
            li.textContent = FIELD_LABELS[k] || k;
            missingList.appendChild(li);
        });
        modalMissing._missingKeys = missing;
        afterMissingCallback = done;
        showModal(modalMissing);
    }

    fillMissingBtn.addEventListener('click', function () {
        hideModal(modalMissing);
        openFillModal(modalMissing._missingKeys || []);
    });

    skipMissingBtn.addEventListener('click', function () {
        try {
            const record = usersData[currentUserIndex];
            if (!record) { hideModal(modalMissing); renderAllUsers(); return; }
            (modalMissing._missingKeys || []).forEach(k => { record.updated[k] = '—'; });
            hideModal(modalMissing);
            if (afterMissingCallback) { afterMissingCallback(); afterMissingCallback = null; }
        } catch (e) {
            hideModal(modalMissing);
            showAlert('Error', 'Something went wrong while skipping fields: ' + e.message);
        }
    });

    function openFillModal(keys) {
        missingFieldsForm.innerHTML = '';
        keys.forEach(function (k) {
            const div = document.createElement('div');
            div.className = 'mf-group';
            div.innerHTML = '<label>' + (FIELD_LABELS[k] || k) + '</label>' +
                '<input type="text" data-field="' + k + '" placeholder="Enter value..." />';
            missingFieldsForm.appendChild(div);
        });
        showModal(modalFillMissing);
    }

    cancelFillBtn.addEventListener('click', function () { hideModal(modalFillMissing); showModal(modalMissing); });

    confirmFillBtn.addEventListener('click', function () {
        try {
            const record = usersData[currentUserIndex];
            if (!record) { hideModal(modalFillMissing); renderAllUsers(); return; }
            missingFieldsForm.querySelectorAll('input[data-field]').forEach(function (inp) {
                record.updated[inp.getAttribute('data-field')] = inp.value.trim() || '—';
            });
            hideModal(modalFillMissing);
            if (afterMissingCallback) { afterMissingCallback(); afterMissingCallback = null; }
        } catch (e) {
            hideModal(modalFillMissing);
            showAlert('Error', 'Something went wrong while saving fields: ' + e.message);
        }
    });

    // ── Render all records: Old (reference) + Updated (editable) ─
    function renderAllUsers() {
        previewGrid.innerHTML = '';

        usersData.forEach(function (record, idx) {
            const block = document.createElement('div');
            block.className = 'user-block';

            const header = document.createElement('div');
            header.className = 'user-block-header';
            header.innerHTML =
                '<span class="user-num">' + (idx + 1) + '</span>' +
                'User ' + (idx + 1) +
                (record.updated.full_name && record.updated.full_name !== '—'
                    ? ' &mdash; ' + record.updated.full_name : '');
            block.appendChild(header);

            const body = document.createElement('div');
            body.className = 'user-block-body';

            // Old / current details — read-only reference
            const oldSection = document.createElement('div');
            oldSection.className = 'field-section field-section-old';
            const oldTitle = document.createElement('h4');
            oldTitle.className = 'field-section-title';
            oldTitle.textContent = 'Current (Existing) Details';
            oldSection.appendChild(oldTitle);
            const oldGrid = document.createElement('div');
            oldGrid.className = 'fields-grid';
            ALL_FIELDS.forEach(k => oldGrid.appendChild(makeField(k, record.old, idx, true)));
            oldSection.appendChild(oldGrid);

            // Updated details — editable, this is what gets saved
            const newSection = document.createElement('div');
            newSection.className = 'field-section field-section-new';
            const newTitle = document.createElement('h4');
            newTitle.className = 'field-section-title';
            newTitle.textContent = 'Updated Details (will be saved)';
            newSection.appendChild(newTitle);
            const newGrid = document.createElement('div');
            newGrid.className = 'fields-grid';
            ALL_FIELDS.forEach(k => newGrid.appendChild(makeField(k, record.updated, idx, false)));
            newSection.appendChild(newGrid);

            body.appendChild(oldSection);
            body.appendChild(newSection);
            block.appendChild(body);
            previewGrid.appendChild(block);
        });

        previewCard.style.display = 'block';
        previewCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function makeField(key, valueObj, userIdx, readonly) {
        const wrap = document.createElement('div');
        wrap.className = 'preview-field' + (readonly ? ' is-readonly' : '');

        const lbl = document.createElement('label');
        lbl.textContent = FIELD_LABELS[key] || key;

        const inp = document.createElement('input');
        inp.type = 'text';
        inp.value = valueObj[key] || '';
        inp.placeholder = 'Not found';
        inp.setAttribute('data-field', key);
        inp.setAttribute('data-user', userIdx);

        if (readonly) {
            inp.readOnly = true;
            inp.tabIndex = -1;
        } else {
            inp.addEventListener('change', function () {
                usersData[userIdx].updated[key] = this.value.trim();
            });
        }

        wrap.appendChild(lbl);
        wrap.appendChild(inp);
        return wrap;
    }

    // ── Save (UPDATE) ─────────────────────────────────────────
    saveBtn.addEventListener('click', function () {
        // Sync editable inputs to state (skip the read-only "old" inputs)
        previewGrid.querySelectorAll('input[data-field]:not([readonly])').forEach(function (inp) {
            const ui = parseInt(inp.getAttribute('data-user'));
            usersData[ui].updated[inp.getAttribute('data-field')] = inp.value.trim();
        });

        // Validate
        for (let i = 0; i < usersData.length; i++) {
            const u = usersData[i].updated;
            if (!u.login_id || u.login_id === '—') {
                showAlert('Login ID Missing', 'User ' + (i + 1) + ' has no Login ID — it is required to find the record to update.');
                return;
            }
            if (!u.full_name || u.full_name === '—') {
                showAlert('Required Field Missing', 'User ' + (i + 1) + ' is missing Full Name.');
                return;
            }
        }

        if (!confirm('Update ' + usersData.length + ' user record(s) in the database?')) return;

        showOverlay('Updating database...');

        fetch('update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ updates: usersData.map(r => r.updated) })
        })
        .then(r => r.json())
        .then(function (resp) {
            hideOverlay();
            if (resp.error) {
                if (resp.error.toLowerCase().includes('not found')) {
                    duplicateMsg.textContent = resp.error;
                    showModal(modalDuplicate);
                } else {
                    showAlert('Update Error', resp.error);
                }
                return;
            }
            successMsg.textContent = resp.message || (resp.saved + ' record(s) updated successfully!');
            showModal(modalSuccess);
        })
        .catch(function (err) { hideOverlay(); showAlert('Network Error', err.message); });
    });

    // ── Reset ────────────────────────────────────────────────
    resetBtn.addEventListener('click', function () {
        if (!confirm('Clear everything and upload a new document?')) return;
        resetAll();
    });

    function resetAll() {
        clearFile();
        usersData = [];
        currentUserIndex = 0;
        previewCard.style.display = 'none';
        previewGrid.innerHTML = '';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    duplicateOkBtn.addEventListener('click', function () { hideModal(modalDuplicate); });
    alertOkBtn.addEventListener('click',     function () { hideModal(modalAlert); });
    successOkBtn.addEventListener('click',   function () { hideModal(modalSuccess); resetAll(); });

    [modalDuplicate, modalSuccess, modalAlert].forEach(function (m) {
        m.addEventListener('click', function (e) { if (e.target === m) hideModal(m); });
    });

})();