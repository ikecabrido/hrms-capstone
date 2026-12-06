<style>
    #viewDocumentModal .modal-dialog {
        width: calc(100% - 32px);
        max-width: 1100px;
        margin: 1rem auto;
    }

    #viewDocumentModal .modal-content {
        display: flex;
        flex-direction: column;
        height: 85vh;
        max-height: 900px;
        border: 0;
        border-radius: 12px;
        overflow: hidden;
    }

    #viewDocumentModal .modal-header,
    #viewDocumentModal .modal-footer {
        flex: 0 0 auto;
    }

    #viewDocumentModal .modal-header {
        align-items: center;
        gap: 12px;
    }

    #viewDocumentModal .modal-body {
        flex: 1 1 auto;
        min-height: 0;
        padding: 0;
        overflow: hidden;
        background: #f1f3f5;
    }

    #viewDocumentModal #documentPreviewFrame {
        display: block;
        width: 100%;
        height: 100%;
        border: 0;
        background: #fff;
    }

    /* =========================================
   TABLET
========================================= */

    @media (max-width: 991.98px) {
        #viewDocumentModal .modal-dialog {
            max-width: 95%;
        }

        #viewDocumentModal .modal-content {
            height: 85vh;
        }
    }

    /* =========================================
   MOBILE
========================================= */

    @media (max-width: 767.98px) {
        #viewDocumentModal .modal-dialog {
            width: calc(100% - 16px);
            max-width: none;
            margin: 8px auto;
        }

        #viewDocumentModal .modal-content {
            height: calc(100vh - 16px);
            height: calc(100dvh - 16px);
            max-height: none;
            border-radius: 10px;
        }

        #viewDocumentModal .modal-header {
            padding: 12px 14px;
        }

        #viewDocumentModal .modal-title {
            font-size: 1rem;
        }

        #viewDocumentModal .modal-footer {
            padding: 10px 14px;
        }
    }

    /* =========================================
   SMALL MOBILE
========================================= */

    @media (max-width: 375px) {
        #viewDocumentModal .modal-dialog {
            width: calc(100% - 10px);
            margin: 5px auto;
        }

        #viewDocumentModal .modal-content {
            height: calc(100vh - 10px);
            height: calc(100dvh - 10px);
        }
    }
</style>

<div class="modal fade" id="viewDocumentModal" tabindex="-1" aria-labelledby="viewDocumentModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">

        <div class="modal-content">

            <!-- HEADER -->
            <div class="modal-header">

                <div class="min-w-0 flex-grow-1">

                    <h5 class="modal-title" id="viewDocumentModalLabel">
                        <i class="fas fa-file-alt me-2"></i>
                        Document Preview
                    </h5>

                    <small class="text-muted text-break d-block" id="viewDocumentFileName">
                        Select a document to preview
                    </small>

                </div>

                <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="modal"
                    aria-label="Close"></button>

            </div>

            <!-- DOCUMENT PREVIEW -->
            <div class="modal-body">

                <iframe id="documentPreviewFrame" src="about:blank" title="Employee Document Preview" loading="lazy"
                    allowfullscreen></iframe>

            </div>

            <!-- FOOTER -->
            <div class="modal-footer">

                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i>
                    Close
                </button>

            </div>

        </div>

    </div>
</div>

<script>

    document.addEventListener('DOMContentLoaded', function () {

        const modal = document.getElementById('viewDocumentModal');
        const previewFrame = document.getElementById('documentPreviewFrame');
        const fileName = document.getElementById('viewDocumentFileName');

        if (!modal || !previewFrame) {
            console.error('Document preview elements not found.');
            return;
        }

        // Open document preview
        modal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            const documentUrl = button.dataset.documentUrl;
            const documentName = button.dataset.documentName;

            if (!documentUrl) {
                console.error('Document preview URL is missing.');
                previewFrame.src = 'about:blank';

                if (fileName) {
                    fileName.textContent = 'Unable to load document.';
                }

                return;
            }

            // Set document preview
            previewFrame.src = documentUrl;

            if (fileName) {
                fileName.textContent = documentName || 'Document Preview';
            }

        });

        // Clear iframe when modal closes
        modal.addEventListener('hidden.bs.modal', function () {

            previewFrame.src = 'about:blank';

            if (fileName) {
                fileName.textContent = 'Select a document to preview';
            }

        });

    });

</script>