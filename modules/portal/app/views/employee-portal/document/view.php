
<style>
    /* DOCUMENT PREVIEW MODAL */
    #viewDocumentModal .modal-dialog {
        width: calc(100% - 32px);
        max-width: 1100px;
        margin: 1.75rem auto;
    }

    #viewDocumentModal .modal-content {
        height: 85vh;
        max-height: 900px;
        border-radius: 12px;
        overflow: hidden;
    }

    #viewDocumentModal .modal-header {
        flex-shrink: 0;
    }

    #viewDocumentModal .modal-body {
        height: 100%;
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
        background: white;
    }

    #viewDocumentModal .modal-footer {
        flex-shrink: 0;
    }

    /* TABLET */
    @media (max-width: 991.98px) {
        #viewDocumentModal .modal-dialog {
            max-width: 95%;
        }

        #viewDocumentModal .modal-content {
            height: 85vh;
        }
    }

    /* MOBILE */
    @media (max-width: 767.98px) {
        #viewDocumentModal .modal-dialog {
            width: calc(100% - 16px);
            max-width: none;
            margin: 8px auto;
        }

        #viewDocumentModal .modal-content {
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

        #viewDocumentModal .modal-body {
            flex: 1 1 auto;
        }
    }

    /* SMALL MOBILE */
    @media (max-width: 375px) {
        #viewDocumentModal .modal-dialog {
            width: calc(100% - 10px);
            margin: 5px auto;
        }

        #viewDocumentModal .modal-content {
            height: calc(100dvh - 10px);
        }
    }
</style>

<div class="modal fade" id="viewDocumentModal" tabindex="-1"
    aria-labelledby="viewDocumentModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-xl modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header">
                <div class="min-w-0">
                    <h5 class="modal-title" id="viewDocumentModalLabel">
                        <i class="fas fa-file-alt me-2"></i>
                        Document Preview
                    </h5>

                    <small class="text-muted text-break d-block"
                        id="viewDocumentFileName">
                        Loading document...
                    </small>
                </div>

                <button type="button" class="btn-close ms-2"
                    data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">

                <iframe id="documentPreviewFrame"
                    src="about:blank"
                    title="Document Preview">
                </iframe>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary"
                    data-bs-dismiss="modal">
                    Close
                </button>
            </div>

        </div>
    </div>
</div>
