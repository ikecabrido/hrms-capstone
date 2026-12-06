<div class="employee-dashboard">

    <section class="dashboard-welcome" id="profileWelcome">
        <div class="welcome-glow glow-one"></div>
        <div class="welcome-glow glow-two"></div>

        <div class="welcome-content">
            <span class="welcome-label">
                <i class="fas fa-circle"></i>
                EMPLOYEE DOCUMENT
            </span>

            <h1 class="welcome-title">Documents Request</h1>

            <p class="welcome-description">
                View your personal or work related documents.
            </p>

            <div class="welcome-line"></div>
        </div>

        <div class="welcome-decoration">
            <i class="fas fa-calendar-check"></i>
        </div>
    </section>

    <?php require __DIR__ . '/../../partials/notification.php'; ?>


    <section class="dashboard-section" style="width:100%; box-sizing:border-box;">

        <?php
        $totalDocuments = count($employeeDocuments ?? []);

        $pendingDocuments = 0;
        $approvedDocuments = 0;
        $rejectedDocuments = 0;

        foreach ($employeeDocuments ?? [] as $document) {
            switch (strtolower($document['status'] ?? '')) {
                case 'pending':
                    $pendingDocuments++;
                    break;

                case 'approved':
                    $approvedDocuments++;
                    break;

                case 'rejected':
                    $rejectedDocuments++;
                    break;
            }
        }

        function formatDocumentSize($bytes)
        {
            if ($bytes >= 1048576) {
                return number_format($bytes / 1048576, 2) . ' MB';
            }

            if ($bytes >= 1024) {
                return number_format($bytes / 1024, 2) . ' KB';
            }

            return $bytes . ' Bytes';
        }

        function getDocumentIcon($filename)
        {
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            return match ($extension) {
                'pdf' => ['fas fa-file-pdf', 'text-danger', 'PDF'],
                'jpg', 'jpeg', 'png' => ['fas fa-file-image', 'text-primary', 'IMAGE'],
                'doc', 'docx' => ['fas fa-file-word', 'text-primary', 'WORD'],
                'xls', 'xlsx' => ['fas fa-file-excel', 'text-success', 'EXCEL'],
                default => ['fas fa-file-alt', 'text-secondary', strtoupper($extension)]
            };
        }
        ?>

        <!-- HEADER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

            <div>
                <h4 class="fw-bold mb-1">My Documents</h4>
                <p class="text-muted mb-0">
                    Manage and monitor your submitted employee documents.
                </p>
            </div>

            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadDocumentModal">

                <i class="fas fa-cloud-upload-alt me-2"></i>
                Upload Document

            </button>

        </div>

        <!-- DOCUMENT STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1">Total Documents</p>
                                <h3 class="fw-bold mb-0">
                                    <?= $totalDocuments; ?>
                                </h3>
                            </div>
                            <i class="fas fa-folder-open text-primary fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1">Pending</p>
                                <h3 class="fw-bold mb-0 text-warning">
                                    <?= $pendingDocuments; ?>
                                </h3>
                            </div>
                            <i class="fas fa-clock text-warning fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1">Approved</p>
                                <h3 class="fw-bold mb-0 text-success">
                                    <?= $approvedDocuments; ?>
                                </h3>
                            </div>
                            <i class="fas fa-check-circle text-success fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1">Rejected</p>
                                <h3 class="fw-bold mb-0 text-danger">
                                    <?= $rejectedDocuments; ?>
                                </h3>
                            </div>
                            <i class="fas fa-times-circle text-danger fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- DOCUMENT TABLE -->
        <div class="card border-0 shadow-sm">

            <div class="card-header bg-white border-0 py-3">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

                    <div>
                        <h5 class="fw-bold mb-1">Uploaded Documents</h5>
                        <small class="text-muted">
                            View the status and details of your submissions.
                        </small>
                    </div>

                    <div style="width:100%; max-width:280px;">
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="fas fa-search text-muted"></i>
                            </span>

                            <input type="text" class="form-control bg-light border-start-0" id="documentSearch"
                                placeholder="Search documents...">
                        </div>
                    </div>

                </div>

            </div>



            <div class="card-body p-0" style="width:100%; min-width:0; overflow:hidden;">

                <?php if (!empty($employeeDocuments)): ?>

                    <!-- DESKTOP TABLE: 768px and above -->
                    <div class="d-none d-md-block" style="width:100%; min-width:0;">

                        <div class="table-responsive"
                            style="width:100%; overflow-x:auto; -webkit-overflow-scrolling:touch;">

                            <table class="table align-middle mb-0" id="employeeDocumentsTable"
                                style="width:100%; min-width:850px;">

                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4 py-3" style="white-space:nowrap;">Document</th>
                                        <th style="white-space:nowrap;">Classification</th>
                                        <th style="white-space:nowrap;">File Size</th>
                                        <th style="white-space:nowrap;">Date Uploaded</th>
                                        <th style="white-space:nowrap;">Status</th>
                                        <th class="text-center pe-4" style="white-space:nowrap;">Action</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($employeeDocuments as $document): ?>

                                        <?php
                                        $filename = $document['original_filename'] ?? '';
                                        $icon = getDocumentIcon($filename);

                                        $status = strtolower($document['status'] ?? 'pending');

                                        $statusClasses = [
                                            'pending' => 'bg-warning-subtle text-warning-emphasis',
                                            'approved' => 'bg-success-subtle text-success-emphasis',
                                            'rejected' => 'bg-danger-subtle text-danger-emphasis'
                                        ];

                                        $statusClass = $statusClasses[$status]
                                            ?? 'bg-secondary-subtle text-secondary-emphasis';

                                        $uploadedAt = !empty($document['uploaded_at'])
                                            ? date('M d, Y', strtotime($document['uploaded_at']))
                                            : 'N/A';
                                        ?>

                                        <tr class="document-row">

                                            <td class="ps-4" style="min-width:230px;">
                                                <div class="d-flex align-items-center gap-3" style="min-width:0;">

                                                    <div class="rounded-3 bg-light d-flex align-items-center justify-content-center flex-shrink-0"
                                                        style="width:45px; height:45px;">

                                                        <i
                                                            class="<?= htmlspecialchars($icon[0], ENT_QUOTES, 'UTF-8'); ?> <?= htmlspecialchars($icon[1], ENT_QUOTES, 'UTF-8'); ?> fs-4"></i>

                                                    </div>

                                                    <div
                                                        style="min-width:0; flex:1; overflow-wrap:anywhere; word-break:break-word;">
                                                        <div class="fw-semibold text-dark"
                                                            style="overflow-wrap:anywhere; word-break:break-word;">
                                                            <?= htmlspecialchars($document['document_name'] ?? 'Untitled Document', ENT_QUOTES, 'UTF-8'); ?>
                                                        </div>

                                                        <small class="text-muted d-block"
                                                            style="overflow-wrap:anywhere; word-break:break-word;">
                                                            <?= htmlspecialchars($filename, ENT_QUOTES, 'UTF-8'); ?>
                                                        </small>
                                                    </div>

                                                </div>
                                            </td>

                                            <td>
                                                <span class="badge bg-light text-dark border text-wrap"
                                                    style="max-width:180px; overflow-wrap:anywhere;">
                                                    <?= htmlspecialchars($document['document_type'] ?? 'Unclassified', ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>

                                            <td class="text-muted small" style="white-space:nowrap;">
                                                <?= formatDocumentSize((int) ($document['file_size'] ?? 0)); ?>
                                            </td>

                                            <td class="text-muted small" style="white-space:nowrap;">
                                                <?= htmlspecialchars($uploadedAt, ENT_QUOTES, 'UTF-8'); ?>
                                            </td>

                                            <td>
                                                <span style="color: black;"
                                                    class="badge rounded-pill px-3 py-2 <?= $statusClass; ?>"
                                                    style="white-space:nowrap;">
                                                    <?= htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>

                                            <td class="text-center pe-4">
                                                <div class="d-flex justify-content-center align-items-center gap-2">
                                                    <!-- VIEW BUTTON -->
                                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                                        title="View Document" data-bs-toggle="modal"
                                                        data-bs-target="#viewDocumentModal" data-document-url="<?= htmlspecialchars(
                                                            asset(
                                                                'assets/uploads/employee_documents/' .
                                                                rawurlencode(basename(str_replace('\\', '/', $document['file_path'])))
                                                            ),
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ); ?>" data-document-name="<?= htmlspecialchars(
                                                             $document['original_filename'] ?? 'Untitled Document',
                                                             ENT_QUOTES,
                                                             'UTF-8'
                                                         ); ?>">
                                                        <i class="fas fa-eye"></i>
                                                        <span class="d-none d-lg-inline ms-1">View</span>
                                                    </button>

                                                    <!-- DOWNLOAD BUTTON -->
                                                    <a href="<?= htmlspecialchars(appUrl('index.php?url=employee-document-download&id=' . (int) $document['id']), ENT_QUOTES, 'UTF-8'); ?>"
                                                        class="btn btn-sm btn-outline-success" title="Download Document">
                                                        <i class="fas fa-download"></i>
                                                        <span class="d-none d-lg-inline ms-1">Download</span>
                                                    </a>

                                                </div>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>
                                </tbody>

                            </table>
                        </div>

                        <div id="desktopNoSearchResults" class="text-center text-muted py-4" style="display:none;">
                            <i class="fas fa-search me-2"></i>
                            No matching documents found.
                        </div>

                    </div>


                    <!-- MOBILE DOCUMENT CARDS: below 768px -->
                    <div class="d-md-none p-3" id="mobileDocumentList"
                        style="width:100%; max-width:100%; min-width:0; padding:12px !important; box-sizing:border-box;">

                        <?php foreach ($employeeDocuments as $document): ?>

                            <?php
                            $filename = $document['original_filename'] ?? '';
                            $icon = getDocumentIcon($filename);

                            $status = strtolower($document['status'] ?? 'pending');

                            $statusClasses = [
                                'pending' => 'bg-warning-subtle text-warning-emphasis',
                                'approved' => 'bg-success-subtle text-success-emphasis',
                                'rejected' => 'bg-danger-subtle text-danger-emphasis'
                            ];

                            $statusClass = $statusClasses[$status]
                                ?? 'bg-secondary-subtle text-secondary-emphasis';

                            $uploadedAt = !empty($document['uploaded_at'])
                                ? date('M d, Y', strtotime($document['uploaded_at']))
                                : 'N/A';
                            ?>

                            <div class="card border mb-3 mobile-document-card"
                                style="width:100%; max-width:100%; min-width:0; overflow:hidden; border-radius:12px;">

                                <div class="card-body p-3" style="min-width:0; padding:14px !important; overflow:hidden;">

                                    <!-- DOCUMENT HEADER -->
                                    <div class="d-flex align-items-start gap-3" style="min-width:0;">

                                        <div class="rounded-3 bg-light d-flex align-items-center justify-content-center flex-shrink-0"
                                            style="width:46px; height:46px;">

                                            <i
                                                class="<?= htmlspecialchars($icon[0], ENT_QUOTES, 'UTF-8'); ?> <?= htmlspecialchars($icon[1], ENT_QUOTES, 'UTF-8'); ?> fs-4"></i>

                                        </div>

                                        <div class="flex-grow-1"
                                            style="min-width:0; overflow-wrap:anywhere; word-break:break-word;">

                                            <h6 class="fw-bold mb-1"
                                                style="font-size:0.95rem; line-height:1.4; overflow-wrap:anywhere; word-break:break-word;">
                                                <?= htmlspecialchars($document['document_name'] ?? 'Untitled Document', ENT_QUOTES, 'UTF-8'); ?>
                                            </h6>

                                            <small class="text-muted d-block"
                                                style="font-size:0.78rem; overflow-wrap:anywhere; word-break:break-word;">
                                                <?= htmlspecialchars($filename, ENT_QUOTES, 'UTF-8'); ?>
                                            </small>

                                        </div>

                                    </div>

                                    <hr class="my-3">

                                    <!-- DOCUMENT DETAILS -->
                                    <div class="row g-3" style="margin-left:0; margin-right:0; --bs-gutter-x:0.75rem;">

                                        <div class="col-7" style="min-width:0;">
                                            <small class="text-muted d-block mb-1">
                                                Classification
                                            </small>

                                            <span class="badge bg-light text-dark border text-wrap text-start"
                                                style="max-width:100%; white-space:normal; overflow-wrap:anywhere;">
                                                <?= htmlspecialchars($document['document_type'] ?? 'Unclassified', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                        <div class="col-5" style="min-width:0;">
                                            <small class="text-muted d-block mb-1">
                                                File Size
                                            </small>

                                            <span class="small fw-semibold">
                                                <?= formatDocumentSize((int) ($document['file_size'] ?? 0)); ?>
                                            </span>
                                        </div>

                                        <div class="col-7" style="min-width:0;">
                                            <small class="text-muted d-block mb-1">
                                                Date Uploaded
                                            </small>

                                            <span class="small fw-semibold" style="overflow-wrap:anywhere;">
                                                <?= htmlspecialchars($uploadedAt, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                        <div class="col-5" style="min-width:0;">
                                            <small class="text-muted d-block mb-1">
                                                Status
                                            </small>

                                            <span style="color: black;"
                                                class="badge rounded-pill px-3 py-2 <?= $statusClass; ?>"
                                                style="white-space:normal; max-width:100%;">
                                                <?= htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                    </div>
                                    <td class="text-center pe-4">
                                        <div class="d-flex justify-content-center align-items-center gap-2">

                                            <!-- VIEW BUTTON -->

                                            <button type="button" class="btn btn-sm btn-outline-primary" title="View Document"
                                                data-bs-toggle="modal" data-bs-target="#viewDocumentModal" data-document-url="<?= htmlspecialchars(
                                                    asset(
                                                        'assets/uploads/employee_documents/' .
                                                        rawurlencode(basename(str_replace('\\', '/', $document['file_path'])))
                                                    ),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ); ?>" data-document-name="<?= htmlspecialchars(
                                                     $document['original_filename'] ?? 'Untitled Document',
                                                     ENT_QUOTES,
                                                     'UTF-8'
                                                 ); ?>">
                                                <i class="fas fa-eye"></i>
                                                <span class="d-none d-lg-inline ms-1">View</span>
                                            </button>
                                            <!-- DOWNLOAD BUTTON -->
                                            <a href="<?= htmlspecialchars(
                                                appUrl('index.php?url=employee-document-download&id=' . (int) $document['id']),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>" class="btn btn-sm btn-outline-success" title="Download Document">

                                                <i class="fas fa-download"></i>
                                                <span class="d-none d-lg-inline ms-1">Download</span>
                                            </a>

                                        </div>
                                    </td>

                                </div>

                            </div>

                        <?php endforeach; ?>

                        <div id="mobileNoSearchResults" class="text-center text-muted py-4" style="display:none;">
                            <i class="fas fa-search me-2"></i>
                            No matching documents found.
                        </div>

                    </div>

                <?php else: ?>

                    <!-- EMPTY STATE -->
                    <div class="text-center py-5 px-3" style="width:100%; overflow-wrap:anywhere;">

                        <div class="mb-3">
                            <i class="fas fa-folder-open text-muted" style="font-size:50px; opacity:.4;"></i>
                        </div>

                        <h6 class="fw-bold mb-1">
                            No documents uploaded yet
                        </h6>

                        <p class="text-muted small mb-3">
                            Your submitted employee documents will appear here.
                        </p>

                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal"
                            data-bs-target="#uploadDocumentModal">

                            <i class="fas fa-cloud-upload-alt me-2"></i>
                            Upload Your First Document

                        </button>

                    </div>

                <?php endif; ?>

            </div>


            <div class="card-footer bg-white border-0 py-3">
                <small class="text-muted">
                    Showing <?= $totalDocuments; ?> document(s)
                </small>
            </div>

        </div>

    </section>
</div>

<?php require __DIR__ . '/view.php'; ?>
<?php require __DIR__ . '/create.php'; ?>
<script src="<?= asset('js/function/document-recognition.js') ?>"></script>
<script>

    document.addEventListener('DOMContentLoaded', function () {

        // ==========================================
        // DOCUMENT PREVIEW MODAL
        // ==========================================

        const viewModal = document.getElementById('viewDocumentModal');
        const previewFrame = document.getElementById('documentPreviewFrame');
        const fileName = document.getElementById('viewDocumentFileName');

        if (viewModal && previewFrame) {

            viewModal.addEventListener('show.bs.modal', function (event) {

                const button = event.relatedTarget;

                if (!button) {
                    console.error('Document preview trigger not found.');
                    return;
                }

                const documentUrl = button.dataset.documentUrl;
                const documentName = button.dataset.documentName;

                if (!documentUrl) {
                    console.error('Document URL is missing.');
                    previewFrame.src = 'about:blank';

                    if (fileName) {
                        fileName.textContent = 'Unable to load document.';
                    }

                    return;
                }

                try {
                    // Resolve relative URL using the current website origin.
                    const resolvedUrl = new URL(
                        documentUrl,
                        window.location.origin
                    );

                    console.log('Document preview URL:', resolvedUrl.href);

                    // Update iframe.
                    previewFrame.src = resolvedUrl.href;

                    // Update filename.
                    if (fileName) {
                        fileName.textContent =
                            documentName || 'Document Preview';
                    }

                } catch (error) {
                    console.error('Invalid document URL:', error);

                    previewFrame.src = 'about:blank';

                    if (fileName) {
                        fileName.textContent = 'Invalid document URL.';
                    }
                }
            });

            // Reset iframe after closing modal.
            viewModal.addEventListener('hidden.bs.modal', function () {
                previewFrame.src = 'about:blank';

                if (fileName) {
                    fileName.textContent = 'Loading document...';
                }
            });

        } else {
            console.error('Document preview modal elements not found.');
        }


        // ==========================================
        // DOCUMENT SEARCH
        // ==========================================

        const searchInput = document.getElementById('documentSearch');
        const table = document.getElementById('employeeDocumentsTable');
        const noResults = document.getElementById('noSearchResults');

        if (searchInput && table) {

            searchInput.addEventListener('input', function () {

                const searchValue = this.value.toLowerCase().trim();

                const rows = table.querySelectorAll(
                    'tbody tr.document-row'
                );

                let visibleCount = 0;

                rows.forEach(function (row) {

                    const rowText = row.textContent.toLowerCase();
                    const matches = rowText.includes(searchValue);

                    row.style.display = matches ? '' : 'none';

                    if (matches) {
                        visibleCount++;
                    }

                });

                if (noResults) {
                    noResults.style.display =
                        visibleCount === 0 && rows.length > 0 ? '' : 'none';
                }

            });

        }

    });

    document.querySelectorAll('.modal').forEach(modal => {
        document.body.appendChild(modal);
    });

    document.addEventListener('DOMContentLoaded', function () {

        const searchInput = document.getElementById('documentSearch');
        const table = document.getElementById('employeeDocumentsTable');
        const noResults = document.getElementById('noSearchResults');

        if (!searchInput || !table) return;

        searchInput.addEventListener('input', function () {

            const searchValue = this.value.toLowerCase().trim();

            const rows = table.querySelectorAll(
                'tbody tr.document-row'
            );

            let visibleCount = 0;

            rows.forEach(row => {

                const rowText = row.textContent.toLowerCase();
                const matches = rowText.includes(searchValue);

                row.style.display = matches ? '' : 'none';

                if (matches) {
                    visibleCount++;
                }

            });

            noResults.style.display =
                visibleCount === 0 && rows.length > 0 ? '' : 'none';

        });

    });
</script>
<style>
    .modal {
        z-index: 1055 !important;
    }

    .modal-backdrop {
        z-index: 1050 !important;
    }
</style>