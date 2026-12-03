<!-- Upload Document Modal -->
<div class="modal fade" id="uploadDocumentModal" tabindex="-1" aria-labelledby="uploadDocumentModalLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">

            <!-- Header -->
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="uploadDocumentModalLabel">
                        <i class="fas fa-file-upload text-primary me-2"></i>
                        Upload Document
                    </h5>
                    <small class="text-muted">
                        Upload and automatically identify your document.
                    </small>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Form -->
            <form id="uploadDocumentForm" method="POST"
            action="<?= htmlspecialchars(appUrl('index.php?url=employee-documents-store'), ENT_QUOTES, 'UTF-8') ?>"
            enctype="multipart/form-data">

                <div class="modal-body">

                    <!-- File Upload -->
                    <div class="mb-4">
                        <label for="documentFile" class="form-label fw-semibold">
                            Select Document <span class="text-danger">*</span>
                        </label>

                        <div class="border border-2 border-dashed rounded-3 p-4 text-center">
                            <i class="fas fa-cloud-upload-alt text-primary fs-1 mb-3"></i>

                            <p class="fw-semibold mb-1">
                                Choose a document to upload
                            </p>

                            <p class="text-muted small mb-3">
                                PDF, JPG, JPEG, or PNG
                            </p>

                            <input type="file" class="form-control" id="documentFile" name="document"
                                accept=".pdf,.jpg,.jpeg,.png" required>

                            <small class="text-muted d-block mt-2">
                                Maximum file size: 10 MB
                            </small>
                        </div>
                    </div>

                    <!-- Analysis Status -->
                    <div id="analysisStatus" class="alert alert-info d-none">
                        <div class="d-flex align-items-center">
                            <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                            <span>Analyzing document. Please wait...</span>
                        </div>
                    </div>

                    <!-- Analysis Result -->
                    <div id="analysisResult" class="card border-success mb-3 d-none">
                        <div class="card-body">

                            <div class="d-flex align-items-center mb-3">
                                <i class="fas fa-check-circle text-success fs-4 me-2"></i>
                                <h6 class="fw-bold mb-0">Document Analysis Complete</h6>
                            </div>

                            <label for="documentType" class="form-label fw-semibold">
                                Identified Document Type
                                <span class="text-danger">*</span>
                            </label>

                            <select class="form-select" id="documentType" name="document_type_id" required>
                                <option value="">Select document type</option>
                            </select>

                            <small class="text-muted">
                                Select the correct document type. The system will automatically
                                select a suggested type when one is identified.
                            </small>

                        </div>
                    </div>

                    <!-- Document Details -->
                    <div id="documentDetails" class="d-none">

                        <div class="mb-3">
                            <label for="documentName" class="form-label fw-semibold">
                                Document Name
                            </label>

                            <input type="text" class="form-control" id="documentName" name="document_name"
                                placeholder="Enter document name">
                        </div>

                        <div class="mb-3">
                            <label for="documentDescription" class="form-label fw-semibold">
                                Description
                            </label>

                            <textarea class="form-control" id="documentDescription" name="description" rows="3"
                                placeholder="Optional document description"></textarea>
                        </div>

                    </div>

                    <div id="analysisError" class="alert alert-danger d-none"></div>

                </div>

                <!-- Footer -->
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="button" class="btn btn-primary" id="analyzeDocumentBtn">
                        <i class="fas fa-search me-2"></i>
                        Analyze Document
                    </button>

                    <button type="submit" class="btn btn-success d-none" id="saveDocumentBtn">
                        <i class="fas fa-save me-2"></i>
                        Upload Document
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>