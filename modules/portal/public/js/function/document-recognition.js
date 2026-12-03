
document.addEventListener("DOMContentLoaded", () => {

    // ==========================================
    // 1. DOM ELEMENTS
    // ==========================================

    const modal = document.getElementById("uploadDocumentModal");
    const form = document.getElementById("uploadDocumentForm");
    const fileInput = document.getElementById("documentFile");

    const analyzeBtn = document.getElementById("analyzeDocumentBtn");
    const saveBtn = document.getElementById("saveDocumentBtn");

    const analysisStatus = document.getElementById("analysisStatus");
    const analysisResult = document.getElementById("analysisResult");
    const documentDetails = document.getElementById("documentDetails");
    const analysisError = document.getElementById("analysisError");

    const documentType = document.getElementById("documentType");
    const documentName = document.getElementById("documentName");
    const documentDescription = document.getElementById("documentDescription");

    let analysisCompleted = false;

    // Required elements.
    const requiredElements = [
        modal,
        form,
        fileInput,
        analyzeBtn,
        saveBtn,
        analysisStatus,
        analysisResult,
        documentDetails,
        analysisError,
        documentType,
        documentName
    ];

    if (requiredElements.some(element => !element)) {
        console.error("Document upload modal elements are missing.");
        return;
    }

    // ==========================================
    // 2. HELPER FUNCTIONS
    // ==========================================

    function normalizeName(value) {
        return String(value || "")
            .toLowerCase()
            .replace(/\.[^/.]+$/, "")
            .replace(/[^a-z0-9]+/g, " ")
            .trim()
            .replace(/\s+/g, " ");
    }

    function showError(message) {
        analysisError.textContent = message;
        analysisError.classList.remove("d-none");
    }

    function hideError() {
        analysisError.textContent = "";
        analysisError.classList.add("d-none");
    }

    function setAnalyzing(loading) {
        analyzeBtn.disabled = loading;
        fileInput.disabled = loading;
    }

    function resetAnalysis() {

        analysisCompleted = false;

        analysisStatus.classList.add("d-none");
        analysisResult.classList.add("d-none");
        documentDetails.classList.add("d-none");

        hideError();

        // Restore initial button visibility.
        analyzeBtn.classList.remove("d-none");
        saveBtn.classList.add("d-none");

        analyzeBtn.disabled = false;
        saveBtn.disabled = false;

        // Reset document type dropdown.
        documentType.replaceChildren();

        const placeholder = document.createElement("option");
        placeholder.value = "";
        placeholder.textContent = "Select document type";

        documentType.appendChild(placeholder);
        documentType.disabled = false;

        // Reset document details.
        documentName.value = "";

        if (documentDescription) {
            documentDescription.value = "";
        }
    }

    async function parseJsonResponse(response, actionName) {

        const responseText = await response.text();

        console.log(`${actionName} HTTP status:`, response.status);

        let result;

        try {
            result = JSON.parse(responseText);
        } catch (error) {

            console.error(
                `${actionName} returned invalid JSON:`,
                responseText
            );

            throw new Error(
                "The server returned an invalid response. Check your PHP error logs."
            );
        }

        if (!response.ok || result.success !== true) {
            throw new Error(
                result.message || `${actionName} failed.`
            );
        }

        return result;
    }

    // ==========================================
    // 3. DOCUMENT TYPE MATCHING
    // ==========================================

    function findDocumentTypeByName(name) {

        const normalizedName = normalizeName(name);

        if (!normalizedName) {
            return null;
        }

        return Array.from(documentType.options).find(option => {

            if (!option.value) {
                return false;
            }

            return normalizeName(option.textContent) === normalizedName;

        }) || null;
    }

    function findDocumentTypeByFilename(filename) {

        const normalizedFilename = normalizeName(filename);

        const filenameRules = [
            {
                keywords: ["marriage", "certificate"],
                documentName: "Marriage Certificate"
            },
            {
                keywords: ["birth", "certificate"],
                documentName: "Birth Certificate"
            },
            {
                keywords: ["transcript", "records"],
                documentName: "Transcript of Records"
            },
            {
                keywords: ["diploma"],
                documentName: "Diploma"
            },
            {
                keywords: ["resume"],
                documentName: "Resume / CV"
            },
            {
                keywords: ["curriculum", "vitae"],
                documentName: "Resume / CV"
            },
            {
                keywords: ["cv"],
                documentName: "Resume / CV"
            },
            {
                keywords: ["personal", "data", "sheet"],
                documentName: "Personal Data Sheet"
            },
            {
                keywords: ["employment", "contract"],
                documentName: "Employment Contract"
            },
            {
                keywords: ["certificate", "employment"],
                documentName: "Certificate of Employment"
            },
            {
                keywords: ["medical", "certificate"],
                documentName: "Medical Certificate"
            },
            {
                keywords: ["payslip"],
                documentName: "Payslip"
            },
            {
                keywords: ["training", "certificate"],
                documentName: "Training Certificate"
            },
            {
                keywords: ["performance", "evaluation"],
                documentName: "Performance Evaluation"
            },
            {
                keywords: ["appointment", "letter"],
                documentName: "Appointment Letter"
            },
            {
                keywords: ["leave", "application"],
                documentName: "Leave Application"
            },
            {
                keywords: ["government", "id"],
                documentName: "Valid Government ID"
            },
            {
                keywords: ["sss"],
                documentName: "SSS Document"
            },
            {
                keywords: ["philhealth"],
                documentName: "PhilHealth Document"
            },
            {
                keywords: ["pag", "ibig"],
                documentName: "Pag-IBIG Document"
            },
            {
                keywords: ["bir", "2316"],
                documentName: "BIR Form 2316"
            }
        ];

        for (const rule of filenameRules) {

            const matches = rule.keywords.every(keyword =>
                normalizedFilename.split(" ").includes(keyword)
            );

            if (matches) {

                const option = findDocumentTypeByName(
                    rule.documentName
                );

                if (option) {
                    return option;
                }
            }
        }

        return null;
    }

    // ==========================================
    // 4. POPULATE DOCUMENT TYPE DROPDOWN
    // ==========================================

    function populateDocumentTypes(
        types,
        suggestedId,
        suggestedName,
        filename
    ) {

        console.log("Received document types:", types);

        if (!Array.isArray(types) || types.length === 0) {
            throw new Error(
                "No document types were received from the server."
            );
        }

        documentType.replaceChildren();

        const placeholder = document.createElement("option");
        placeholder.value = "";
        placeholder.textContent = "Select document type";

        documentType.appendChild(placeholder);

        types.forEach(type => {

            if (
                type.id === undefined ||
                type.id === null ||
                !type.document_name
            ) {
                console.warn("Invalid document type:", type);
                return;
            }

            const option = document.createElement("option");

            option.value = String(type.id);
            option.textContent = type.document_name;

            documentType.appendChild(option);
        });

        if (documentType.options.length <= 1) {
            throw new Error(
                "No valid document types were available."
            );
        }

        documentType.disabled = false;

        let matchedOption = null;

        // Priority 1: Database document type ID.
        if (
            suggestedId !== undefined &&
            suggestedId !== null &&
            String(suggestedId).trim() !== ""
        ) {

            matchedOption = Array.from(documentType.options).find(
                option => option.value === String(suggestedId)
            ) || null;
        }

        // Priority 2: Analyzer document name.
        if (!matchedOption && suggestedName) {
            matchedOption = findDocumentTypeByName(suggestedName);
        }

        // Priority 3: Filename fallback.
        if (!matchedOption && filename) {
            matchedOption = findDocumentTypeByFilename(filename);
        }

        if (matchedOption) {

            documentType.value = matchedOption.value;

            console.log(
                "Automatically selected:",
                matchedOption.textContent
            );

            console.log(
                "Selected document type ID:",
                documentType.value
            );

        } else {

            documentType.value = "";

            console.log(
                "No automatic match. Manual selection is available."
            );
        }

        console.log(
            "Dropdown option count:",
            documentType.options.length
        );

        console.log(
            "Final dropdown value:",
            documentType.value
        );

        return Boolean(matchedOption);
    }

    // ==========================================
    // 5. FILE VALIDATION
    // ==========================================

    function validateFile(file) {

        if (!file) {
            throw new Error("Please select a document first.");
        }

        const allowedExtensions = [
            "pdf",
            "jpg",
            "jpeg",
            "png"
        ];

        const extension = file.name
            .split(".")
            .pop()
            .toLowerCase();

        if (!allowedExtensions.includes(extension)) {
            throw new Error(
                "Only PDF, JPG, JPEG, and PNG files are allowed."
            );
        }

        if (file.size > 10 * 1024 * 1024) {
            throw new Error(
                "The maximum file size is 10 MB."
            );
        }

        if (file.size === 0) {
            throw new Error("The selected file is empty.");
        }
    }

    // ==========================================
    // 6. FILE SELECTION
    // ==========================================

    fileInput.addEventListener("change", () => {

        resetAnalysis();

        const file = fileInput.files[0];

        if (file) {
            console.log("Selected document:", file.name);
        }
    });

    // ==========================================
    // 7. DOCUMENT TYPE CHANGE
    // ==========================================

    documentType.addEventListener("change", () => {

        saveBtn.disabled = !analysisCompleted || !documentType.value;

    });

    // ==========================================
    // 8. ANALYZE DOCUMENT
    // ==========================================

    analyzeBtn.addEventListener("click", async () => {

        resetAnalysis();

        try {

            const file = fileInput.files[0];

            validateFile(file);

            setAnalyzing(true);

            analysisStatus.classList.remove("d-none");

            const formData = new FormData();
            formData.append("document", file);

            const response = await fetch(
                "index.php?url=document-analyze",
                {
                    method: "POST",
                    body: formData
                }
            );

            const result = await parseJsonResponse(
                response,
                "Document analysis"
            );

            console.log("Complete analysis response:", result);

            // Populate document types.
            const selected = populateDocumentTypes(
                result.document_types,
                result.suggested_type_id,
                result.suggested_document_name,
                file.name
            );

            // Populate document name.
            documentName.value =
                result.suggested_document_name ||
                file.name.replace(/\.[^/.]+$/, "");

            // Display analysis results.
            analysisCompleted = true;

            analysisResult.classList.remove("d-none");
            documentDetails.classList.remove("d-none");

            // Hide Analyze and reveal Upload.
            analyzeBtn.classList.add("d-none");
            saveBtn.classList.remove("d-none");

            // Enable Upload only if a document type is selected.
            saveBtn.disabled = !documentType.value;

            if (selected) {

                console.log(
                    "Document identified:",
                    documentType.selectedOptions[0].textContent
                );

            } else {

                console.log(
                    "Document requires manual classification."
                );
            }

        } catch (error) {

            console.error(
                "DOCUMENT ANALYSIS ERROR:",
                error
            );

            showError(error.message);

        } finally {

            analysisStatus.classList.add("d-none");
            setAnalyzing(false);
        }
    });

    // ==========================================
    // 9. RESET MODAL
    // ==========================================

    modal.addEventListener("hidden.bs.modal", () => {

        form.reset();

        resetAnalysis();
    });

    // ==========================================
    // 10. INITIAL STATE
    // ==========================================

    resetAnalysis();

});
