<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Product Import System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8">
        <h1 class="text-3xl font-bold mb-8 text-gray-800">Product Import System</h1>
        <div class="mb-4">
            <a href="/uploads" class="text-sm text-blue-600 hover:underline">Upload images (folder / multi-select / single)</a>
        </div>

        <div class="bg-white rounded-lg shadow-md p-6 mb-8">
            <h2 class="text-2xl font-semibold mb-4 text-gray-700">CSV Import</h2>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                    Select CSV File
                </label>
                <input 
                    type="file" 
                    id="csvFile" 
                    accept=".csv"
                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
                />
            </div>

            <button 
                id="importBtn"
                class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-6 rounded-md transition disabled:opacity-50 disabled:cursor-not-allowed"
            >
                Import Products
            </button>
            {{-- <div id="importResult" class="text-green-600 mt-4">Import completed successfully!</div> --}}
            <div id="importResult" class="mt-4 hidden">
                <div class="bg-gray-50 rounded-md p-4">
                    <div class="flex items-center justify-between mb-3">
                        <div class="text-sm">Import ID: <span id="importId" class="font-mono text-xs">—</span></div>
                        <div class="text-sm">Status: <span id="statusText" class="font-semibold">pending</span></div>
                    </div>
                    <h3 class="font-semibold mb-2">Import Summary</h3>
                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>Total: <span id="total" class="font-bold">0</span></div>
                        <div class="text-green-600">Imported: <span id="imported" class="font-bold">0</span></div>
                        <div class="text-blue-600">Updated: <span id="updated" class="font-bold">0</span></div>
                        <div class="text-red-600">Invalid: <span id="invalid" class="font-bold">0</span></div>
                        <div class="text-yellow-600">Duplicates: <span id="duplicates" class="font-bold">0</span></div>
                    </div>
                    <div id="invalidDetails" class="mt-3 text-xs text-red-600"></div>
                </div>
            </div>
        </div>

       
        <div class="bg-white rounded-lg shadow-md p-6">
            <h2 class="text-2xl font-semibold mb-4 text-gray-700">Image Upload (Chunked & Resumable)</h2>

            <div 
                id="dropZone"
                class="border-2 border-dashed border-gray-300 rounded-lg p-12 text-center hover:border-blue-500 transition cursor-pointer"
            >
                <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                    <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <p class="mt-2 text-sm text-gray-600">
                    Drag and drop images here, or click to select
                </p>
                <p class="mt-1 text-xs text-gray-400">
                    Supports chunked upload with resume capability
                </p>
                <input type="file" id="imageInput" multiple accept="image/*" class="hidden" />
            </div>

            <div id="uploadList" class="mt-6 space-y-3"></div>
        </div>
    </div>

    <script>
        // Configuration
       
        const CHUNK_SIZE = 1024 * 1024; // 1MB chunks

        // Axios setup
        axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        axios.defaults.headers.common['Accept'] = 'application/json';

        // ===== CSV Import Functionality =====
        document.getElementById('importBtn').addEventListener('click', async () => {
            const fileInput = document.getElementById('csvFile');
            const file = fileInput.files[0];

            if (!file) {
                alert('Please select a CSV file');
                return;
            }

            const formData = new FormData();
            formData.append('csv_file', file);

            const btn = document.getElementById('importBtn');
            btn.disabled = true;
            btn.textContent = 'Importing...';

            try {
                const response = await axios.post(`/products/import`, formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                });

                if (response.data.success) {
                    // If the import is queued (202) or returned pending status, start polling
                    const importId = response.data.data.import_id;
                    const importStatus = response.data.data.status || 'pending';

                    document.getElementById('importId').textContent = importId;
                    document.getElementById('statusText').textContent = importStatus;
                    document.getElementById('importResult').classList.remove('hidden');

                    if (importStatus === 'completed') {
                        // Immediate completion (rare for small files)
                        const summary = response.data.data.summary;
                        updateSummary(summary);
                        alert('Import completed successfully!');
                    } else {
                        // Poll for status
                        updateStatusText('queued');
                        const pollIntervalMs = 2000;
                        let pollHandle = setInterval(async () => {
                            try {
                                const statusResp = await axios.get(`/imports/${importId}`);
                                if (statusResp.data.success) {
                                    const data = statusResp.data.data;
                                    updateSummary(data.summary);
                                    updateInvalidDetails(data.invalid_details);
                                    updateStatusText(data.status);

                                    if (data.status === 'completed') {
                                        clearInterval(pollHandle);
                                        alert('Import completed successfully!');
                                        btn.disabled = false;
                                        btn.textContent = 'Import Products';
                                    }

                                    if (data.status === 'failed') {
                                        clearInterval(pollHandle);
                                        alert('Import failed: see details');
                                        btn.disabled = false;
                                        btn.textContent = 'Import Products';
                                    }
                                }
                            } catch (pollErr) {
                                console.error('Import status poll error:', pollErr);
                            }
                        }, pollIntervalMs);
                    }
                }
            } catch (error) {
                console.error('Import error:', error);
                alert('Import failed: ' + (error.response?.data?.message || error.message));
                btn.disabled = false;
                btn.textContent = 'Import Products';
            } finally {
                // If button still disabled and polling will handle re-enable, otherwise ensure it's enabled
                if (!btn.disabled) {
                    btn.disabled = false;
                    btn.textContent = 'Import Products';
                }
            }
        });

        const dropZone = document.getElementById('dropZone');
        const imageInput = document.getElementById('imageInput');
        const uploadList = document.getElementById('uploadList');

        dropZone.addEventListener('click', () => imageInput.click());

        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.classList.add('border-blue-500', 'bg-blue-50');
        });

        dropZone.addEventListener('dragleave', () => {
            dropZone.classList.remove('border-blue-500', 'bg-blue-50');
        });

        dropZone.addEventListener('drop', async (e) => {
            e.preventDefault();
            dropZone.classList.remove('border-blue-500', 'bg-blue-50');

            // Support directories via DataTransferItem API where available
            const items = e.dataTransfer?.items;
            if (items && items.length > 0) {
                const files = [];

                // recursive helper
                const traverseEntry = (entry, path = '') => new Promise((resolve) => {
                    if (entry.isFile) {
                        entry.file(file => {
                            // file.path isn't standard — for folder selection, we try to set webkitRelativePath if possible
                            try { Object.defineProperty(file, 'webkitRelativePath', { value: path + file.name, configurable: true }); } catch (e) {}
                            if (file.type.startsWith('image/')) files.push(file);
                            resolve();
                        });
                    } else if (entry.isDirectory) {
                        const reader = entry.createReader();
                        const readChunk = () => reader.readEntries(async entries => {
                            if (entries.length === 0) return resolve();
                            await Promise.all(entries.map(ent => traverseEntry(ent, path + entry.name + '/')));
                            readChunk();
                        });
                        readChunk();
                    } else {
                        resolve();
                    }
                });

                const promises = [];
                for (let i = 0; i < items.length; i++) {
                    const item = items[i];
                    const entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
                    if (entry) {
                        promises.push(traverseEntry(entry));
                    } else {
                        // fallback
                        const f = item.getAsFile();
                        if (f && f.type.startsWith('image/')) files.push(f);
                    }
                }

                await Promise.all(promises);
                handleFiles(files);
                return;
            }

            // fallback to regular files list
            const files = Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'));
            handleFiles(files);
        });

        imageInput.addEventListener('change', (e) => {
            const files = Array.from(e.target.files);
            handleFiles(files);
        });

        async function handleFiles(files) {
            for (const file of files) {
                await uploadFile(file);
            }
        }

        async function uploadFile(file) {
           
            const localUploadId = generateUUID();
            
            const uploadDiv = document.createElement('div');
            uploadDiv.id = `upload-${localUploadId}`;
            uploadDiv.className = 'bg-gray-50 rounded-lg p-4 border border-gray-200';
            uploadDiv.innerHTML = `
                <div class="flex items-center justify-between mb-2">
                    <span class="text-sm font-medium text-gray-700 truncate flex-1" title="${file.name}">${file.name}</span>
                    <span class="text-xs text-gray-500 ml-2">${formatBytes(file.size)}</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5 mb-2">
                    <div class="bg-blue-600 h-2.5 rounded-full transition-all duration-300" style="width: 0%" id="progress-${localUploadId}"></div>
                </div>
                <div class="flex items-center justify-between">
                    <div class="text-xs text-gray-600" id="status-${localUploadId}">Preparing...</div>
                    <div class="text-xs text-gray-500" id="speed-${localUploadId}"></div>
                </div>
                <div class="mt-2 text-xs text-gray-400" id="uploadId-${localUploadId}"></div>
            `;
            uploadList.insertBefore(uploadDiv, uploadList.firstChild);

            try {
              
                updateStatus(localUploadId, 'Calculating checksum...');
                const checksum = await calculateSHA256(file);
                console.log('Checksum calculated:', checksum);

                
                updateStatus(localUploadId, 'Initializing upload...');
                const initResponse = await axios.post(`/uploads/initialize`, {
                    filename: file.name,
                    total_size: file.size,
                    checksum_sha256: checksum,
                    mime_type: file.type
                });

                if (!initResponse.data.success) {
                    throw new Error(initResponse.data.message || 'Failed to initialize upload');
                }

                const serverUploadId = initResponse.data.data.upload_id;
                document.getElementById(`uploadId-${localUploadId}`).textContent = `Upload ID: ${serverUploadId}`;
                console.log('Upload initialized:', serverUploadId);

                // Upload chunks
                updateStatus(localUploadId, 'Uploading...');
                let offset = 0;
                const startTime = Date.now();

                while (offset < file.size) {
                    const chunkStart = offset;
                    const chunkEnd = Math.min(offset + CHUNK_SIZE, file.size);
                    const chunk = file.slice(chunkStart, chunkEnd);
                    
                    const chunkData = await readChunkAsArrayBuffer(chunk);
                    
                    console.log(`Uploading chunk at offset ${offset}, size: ${chunkData.byteLength}`);

                    // Upload chunk
                    await axios.put(`/uploads/${serverUploadId}/chunk`, chunkData, {
                        headers: {
                            'Upload-Offset': offset.toString(),
                            'Content-Length': chunkData.byteLength.toString(),
                            'Content-Type': 'application/octet-stream'
                        },
                        onUploadProgress: (progressEvent) => {
                            const chunkProgress = chunkStart + progressEvent.loaded;
                            const totalProgress = (chunkProgress / file.size) * 100;
                            updateProgress(localUploadId, totalProgress);
                            
                           
                            const elapsed = (Date.now() - startTime) / 1000;
                            const speed = chunkProgress / elapsed;
                            updateSpeed(localUploadId, speed);
                        }
                    });

                    offset = chunkEnd;
                    updateProgress(localUploadId, (offset / file.size) * 100);
                }

                updateStatus(localUploadId, 'Verifying checksum...');
                const completeResponse = await axios.post(`/uploads/${serverUploadId}/complete`);

                if (completeResponse.data.success) {
                    updateStatus(localUploadId, '✅ Upload completed successfully!');
                    updateProgress(localUploadId, 100);
                    uploadDiv.classList.add('border-green-500', 'bg-green-50');
                    
                    console.log('Upload completed:', completeResponse.data.data);
                } else {
                    throw new Error(completeResponse.data.message || 'Failed to complete upload');
                }

            } catch (error) {
                console.error('Upload error:', error);
                const errorMessage = error.response?.data?.error || error.response?.data?.message || error.message;
                updateStatus(localUploadId, '❌ Failed: ' + errorMessage);
                uploadDiv.classList.add('border-red-500', 'bg-red-50');
            }
        }

    
        async function calculateSHA256(file) {
            const arrayBuffer = await readFileAsArrayBuffer(file);
            const hashBuffer = await crypto.subtle.digest('SHA-256', arrayBuffer);
            const hashArray = Array.from(new Uint8Array(hashBuffer));
            const hashHex = hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
            return hashHex;
        }

        function readFileAsArrayBuffer(file) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = (e) => resolve(e.target.result);
                reader.onerror = (e) => reject(e);
                reader.readAsArrayBuffer(file);
            });
        }

        function readChunkAsArrayBuffer(blob) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = (e) => resolve(e.target.result);
                reader.onerror = (e) => reject(e);
                reader.readAsArrayBuffer(blob);
            });
        }

        
        function generateUUID() {
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
                const r = Math.random() * 16 | 0;
                const v = c === 'x' ? r : (r & 0x3 | 0x8);
                return v.toString(16);
            });
        }

        function updateProgress(uploadId, percentage) {
            const progressBar = document.getElementById(`progress-${uploadId}`);
            if (progressBar) {
                progressBar.style.width = `${Math.min(100, Math.max(0, percentage))}%`;
            }
        }

        function updateStatus(uploadId, status) {
            const statusEl = document.getElementById(`status-${uploadId}`);
            if (statusEl) {
                statusEl.textContent = status;
            }
        }

        function updateSpeed(uploadId, bytesPerSecond) {
            const speedEl = document.getElementById(`speed-${uploadId}`);
            if (speedEl) {
                speedEl.textContent = formatBytes(bytesPerSecond) + '/s';
            }
        }

        function formatBytes(bytes, decimals = 2) {
            if (bytes === 0) return '0 Bytes';
            
            const k = 1024;
            const dm = decimals < 0 ? 0 : decimals;
            const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
            
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            
            return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
        }

        // Helpers for import UI updates
        function updateSummary(summary) {
            document.getElementById('total').textContent = summary.total ?? 0;
            document.getElementById('imported').textContent = summary.imported ?? 0;
            document.getElementById('updated').textContent = summary.updated ?? 0;
            document.getElementById('invalid').textContent = summary.invalid ?? 0;
            document.getElementById('duplicates').textContent = summary.duplicates ?? 0;
        }

        function updateInvalidDetails(details) {
            const invalidDetailsEl = document.getElementById('invalidDetails');
            if (details && Object.keys(details).length > 0) {
                invalidDetailsEl.innerHTML = '<strong>Invalid Details:</strong> ' + JSON.stringify(details, null, 2);
            } else {
                invalidDetailsEl.innerHTML = '';
            }
        }

        function updateStatusText(text) {
            const el = document.getElementById('statusText');
            if (el) el.textContent = text;
        }
    </script>
</body>
</html>