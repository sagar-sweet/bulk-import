<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Uploads</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; padding: 20px; }
        .file-row { display:flex; gap:12px; align-items:center; margin-bottom:8px; }
        .file-name { width:40%; overflow:hidden; text-overflow:ellipsis; }
        .progress { width:40%; height:14px; background:#eee; border-radius:6px; overflow:hidden; }
        .progress > div { height:100%; background:#4caf50; width:0%; }
        .status { width:18%; }
        .controls { margin-top:16px; }
    </style>
</head>
<body>
    <h1>Upload Images</h1>

    <p>Choose files or a folder to upload.</p>

    <input id="fileInput" type="file" multiple webkitdirectory directory />
    <div class="controls">
        <button id="startBtn">Start Upload</button>
        <button id="cancelAllBtn">Cancel All</button>
    </div>

    <h2>Queue</h2>
    <div id="queue"></div>

    <script>
        const CHUNK_SIZE = 1024 * 256; 
        const initializeUrl = '/uploads/initialize';
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

        const fileInput = document.getElementById('fileInput');
        const startBtn = document.getElementById('startBtn');
        const cancelAllBtn = document.getElementById('cancelAllBtn');
        const queueEl = document.getElementById('queue');

        const UPLOADS_KEY = 'bulk_uploads_meta_v1';
        let filesQueue = [];
        let controllers = {};

        function loadUploadsMeta() {
            try {
                return JSON.parse(localStorage.getItem(UPLOADS_KEY) || '{}');
            } catch (e) { return {}; }
        }

        function saveUploadsMeta(meta) {
            localStorage.setItem(UPLOADS_KEY, JSON.stringify(meta));
        }

        function setUploadRecord(checksum, record) {
            const meta = loadUploadsMeta();
            meta[checksum] = record;
            saveUploadsMeta(meta);
        }

        function getUploadRecord(checksum) {
            const meta = loadUploadsMeta();
            return meta[checksum] || null;
        }

        function removeUploadRecord(checksum) {
            const meta = loadUploadsMeta();
            delete meta[checksum];
            saveUploadsMeta(meta);
        }

        async function attachFileChecksums(files) {
            const out = [];
            for (const f of files) {
                try {
                    const checksum = await computeChecksumHex(f);
                    const rec = getUploadRecord(checksum);
                    f.__checksum = checksum;
                    if (rec) {
                        try {
                            const statusResp = await fetch(`/uploads/${rec.upload_id}/status`);
                            const statusJson = await statusResp.json();
                            if (statusResp.ok && statusJson.success) {
                                const s = statusJson.data;
                                if (s.is_complete) {
                                    f.status = 'already_completed';
                                    f.__uploadId = rec.upload_id;
                                    f.__uploaded = s.uploaded_size;
                                } else {
                                    f.status = 'resumable';
                                    f.__uploadId = rec.upload_id;
                                    f.__uploaded = s.uploaded_size;
                                }
                            } else {
                                f.status = 'pending';
                            }
                        } catch (e) {
                            f.status = 'pending';
                        }
                    } else {
                        f.status = 'pending';
                    }
                } catch (e) {
                    f.status = 'pending';
                }
                out.push(f);
            }
            return out;
        }

        fileInput.addEventListener('change', async (e) => {
            const picked = Array.from(e.target.files).filter(f => f.size > 0 && f.type.startsWith('image'));
            const annotated = await attachFileChecksums(picked);
            filesQueue = annotated;
            renderQueue();
        });

        startBtn.addEventListener('click', async () => {
            for (const fileItem of filesQueue) {
                if (fileItem.status && !['pending','resumable','error','paused','already_completed'].includes(fileItem.status)) continue;
                if (fileItem.status === 'already_completed') {
                    // fast-forward mark complete
                    const idx = filesQueue.indexOf(fileItem);
                    const row = document.getElementById(`file-${idx}`);
                    if (row) row.querySelector('.status').textContent = 'completed (already uploaded)';
                    fileItem.status = 'completed';
                    continue;
                }
                uploadFile(fileItem);
            }
        });

        cancelAllBtn.addEventListener('click', async () => {
            for (const key in controllers) {
                try { controllers[key].abort(); } catch(e) {}
            }
            // Also cancel server-side uploads where we have records
            const meta = loadUploadsMeta();
            for (const checksum in meta) {
                try {
                    await fetch(`/uploads/${meta[checksum].upload_id}`, { method: 'DELETE' });
                } catch (e) {}
            }
            localStorage.removeItem(UPLOADS_KEY);
            filesQueue.forEach(f => f.status = 'cancelled');
            renderQueue();
        });

        function renderQueue() {
            queueEl.innerHTML = '';
            filesQueue.forEach((f, idx) => {
                const row = document.createElement('div');
                row.className = 'file-row';
                row.id = `file-${idx}`;

                const name = document.createElement('div');
                name.className = 'file-name';
                name.textContent = f.webkitRelativePath || f.name;

                const progressWrap = document.createElement('div');
                progressWrap.className = 'progress';
                const progressBar = document.createElement('div');
                progressWrap.appendChild(progressBar);

                const status = document.createElement('div');
                status.className = 'status';
                status.textContent = f.status || 'pending';

                // Controls
                const controls = document.createElement('div');
                controls.style.display = 'flex';
                controls.style.gap = '6px';

                const startBtn = document.createElement('button');
                startBtn.textContent = (f.status === 'resumable') ? 'Resume' : 'Start';
                startBtn.addEventListener('click', (e) => { e.preventDefault(); uploadFile(f); });

                const pauseBtn = document.createElement('button');
                pauseBtn.textContent = 'Pause';
                pauseBtn.addEventListener('click', (e) => { e.preventDefault(); pauseFile(f); });

                const cancelBtn = document.createElement('button');
                cancelBtn.textContent = 'Cancel';
                cancelBtn.addEventListener('click', async (e) => {
                    e.preventDefault();
                    await cancelFile(f);
                });

                controls.appendChild(startBtn);
                controls.appendChild(pauseBtn);
                controls.appendChild(cancelBtn);

                row.appendChild(name);
                row.appendChild(progressWrap);
                row.appendChild(status);
                row.appendChild(controls);

                queueEl.appendChild(row);

                // restore progress bar if we had saved uploaded amount
                if (f.__uploaded && f.size) {
                    const pct = Math.round((f.__uploaded / f.size) * 100);
                    progressBar.style.width = pct + '%';
                    status.textContent = `resumable (${pct}%)`;
                }
            });
        }

        async function uploadFile(file) {
            const idx = filesQueue.indexOf(file);
            const row = document.getElementById(`file-${idx}`);
            const statusEl = row.querySelector('.status');
            const progressBar = row.querySelector('.progress > div');

            try {
                file.status = 'hashing'; file._paused = false;
                statusEl.textContent = 'hashing';
                const checksum = file.__checksum || await computeChecksumHex(file);
                file.__checksum = checksum;

                let uploadId = file.__uploadId;
                let startOffset = 0;

                if (uploadId) {
                    // fetch server status to resume from authoritative offset
                    try {
                        const statResp = await fetch(`/uploads/${uploadId}/status`);
                        const statJson = await statResp.json();
                        if (statResp.ok && statJson.success) {
                            if (statJson.data.is_complete) {
                                file.status = 'completed';
                                progressBar.style.width = '100%';
                                statusEl.textContent = 'completed (already)';
                                removeUploadRecord(checksum);
                                return;
                            }
                            startOffset = statJson.data.uploaded_size ?? 0;
                        }
                    } catch (e) {
                        // ignore and start from 0
                    }
                } else {
                    file.status = 'initializing';
                    statusEl.textContent = 'initializing';

                    const filename = file.webkitRelativePath || file.name;

                    const initResp = await fetch(initializeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            filename: filename,
                            total_size: file.size,
                            checksum_sha256: checksum,
                            mime_type: file.type,
                        }),
                    });

                    const initJson = await initResp.json();
                    if (!initResp.ok || !initJson.success) {
                        throw new Error(initJson.error || initJson.message || 'Failed to initialize upload');
                    }

                    uploadId = initJson.data.upload_id;
                    file.__uploadId = uploadId;

                    // If server reports already completed, skip uploading
                    if (initJson.data.status === 'completed') {
                        file.status = 'completed';
                        statusEl.textContent = 'completed (server)';
                        progressBar.style.width = '100%';
                        setUploadRecord(checksum, { upload_id: uploadId, total_size: file.size, uploaded_size: file.size, filename: filename });
                        removeUploadRecord(checksum);
                        return;
                    }

                    setUploadRecord(checksum, { upload_id: uploadId, total_size: file.size, uploaded_size: startOffset, filename: filename });
                }

                file.status = 'uploading';
                statusEl.textContent = 'uploading';

                await uploadInChunks(file, uploadId, startOffset, (uploaded, total) => {
                    const pct = Math.round((uploaded / total) * 100);
                    progressBar.style.width = pct + '%';
                    statusEl.textContent = `uploading (${pct}%)`;
                });

                // Complete
                const completeResp = await fetch(`/uploads/${uploadId}/complete`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                });
                const completeJson = await completeResp.json();
                if (!completeResp.ok || !completeJson.success) {
                    throw new Error(completeJson.error || completeJson.message || 'Failed to complete upload');
                }

                file.status = 'completed';
                statusEl.textContent = 'completed';
                progressBar.style.width = '100%';
                removeUploadRecord(checksum);

            } catch (err) {
                console.error(err);
                file.status = 'error';
                const idx = filesQueue.indexOf(file);
                const row = document.getElementById(`file-${idx}`);
                if (row) row.querySelector('.status').textContent = 'error';
            }
        }


        async function pauseFile(file) {
            if (file.__uploadId && controllers[file.__uploadId]) {
                try { controllers[file.__uploadId].abort(); } catch (e) {}
            }
            file._paused = true;
            file.status = 'paused';
            renderQueue();
        }

        async function cancelFile(file) {
            if (file.__uploadId) {
                try {
                    await fetch(`/uploads/${file.__uploadId}`, { method: 'DELETE' });
                } catch (e) {}
                if (file.__checksum) removeUploadRecord(file.__checksum);
            }
            file.status = 'cancelled';
            renderQueue();
        }

        async function uploadInChunks(file, uploadId, startOffset, onProgress) {
            const total = file.size;
            let offset = startOffset || 0;
            const controller = new AbortController();
            controllers[uploadId] = controller;

            while (offset < total) {
                if (file._paused) {
                    // we intentionally stop uploading when file is paused
                    break;
                }

                const end = Math.min(offset + CHUNK_SIZE, total);
                const blob = file.slice(offset, end);
                const arrayBuffer = await blob.arrayBuffer();

                const resp = await fetch(`/uploads/${uploadId}/chunk`, {
                    method: 'PUT',
                    headers: {
                        'Upload-Offset': String(offset),
                        'Content-Type': 'application/octet-stream',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: arrayBuffer,
                    signal: controller.signal,
                });

                if (!resp.ok) {
                    const json = await resp.text();
                    throw new Error('Chunk upload failed: ' + json);
                }

                offset = end;

                // persist progress
                if (file.__checksum) {
                    setUploadRecord(file.__checksum, { upload_id: uploadId, total_size: file.size, uploaded_size: offset, filename: file.webkitRelativePath || file.name });
                }

                if (onProgress) onProgress(offset, total);
            }

            delete controllers[uploadId];
        }

        async function computeChecksumHex(file) {
            const buffer = await file.arrayBuffer();
            const hash = await crypto.subtle.digest('SHA-256', buffer);
            return Array.from(new Uint8Array(hash)).map(b => b.toString(16).padStart(2, '0')).join('');
        }

        renderQueue();
    </script>
</body>
</html>