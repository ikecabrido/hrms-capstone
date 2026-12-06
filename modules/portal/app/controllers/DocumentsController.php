<?php

namespace App\Controllers;

use Exception;
use Throwable;
use App\Models\Documents;
use App\Models\Employee;
use App\Services\DocumentAnalyzer;

class DocumentsController
{
    private Employee $employeeModel;
    private Documents $documentsModel;

    public function __construct()
    {
        $this->employeeModel = new Employee();
        $this->documentsModel = new Documents();
    }


    public function index()
    {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                throw new Exception('User session not found.');
            }

            // Fetch only documents belonging to the logged-in user
            $employeeDocuments = $this->documentsModel->getByUserId(
                (int) $userId
            );

            // Fetch available document classifications
            $documentTypes = $this->documentsModel->getAllDocumentTypes();

            $title = "Employee Documents";
            $content = __DIR__ . '/../views/employee-portal/document/content.php';

            require __DIR__ . '/../views/employee-portal/index.php';

        } catch (Throwable $e) {

            error_log('EMPLOYEE DOCUMENT INDEX ERROR: ' . $e->getMessage());

            $_SESSION['error'] = 'Unable to retrieve your personal documents.';

            header('Location: index.php?url=employee-dashboard');
            exit;
        }
    }

    public function analyze()
    {
        header('Content-Type: application/json; charset=utf-8');

        try {

            // 1. Validate request method
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);

                throw new Exception('Invalid request method.');
            }

            // 2. Validate uploaded document
            if (!isset($_FILES['document'])) {
                throw new Exception('No document was received.');
            }

            $file = $_FILES['document'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Document upload failed. Error code: ' . $file['error']);
            }

            if (!is_uploaded_file($file['tmp_name'])) {
                throw new Exception('Invalid uploaded document.');
            }

            if ($file['size'] <= 0) {
                throw new Exception('The uploaded document is empty.');
            }

            if ($file['size'] > 10 * 1024 * 1024) {
                throw new Exception('The document exceeds the 10 MB limit.');
            }

            // 3. Validate MIME type
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);

            $allowedTypes = [
                'application/pdf',
                'image/jpeg',
                'image/png'
            ];

            if (!in_array($mimeType, $allowedTypes, true)) {
                throw new Exception('Unsupported document format.');
            }

            // 4. Analyze document
            $analyzer = new DocumentAnalyzer();

            $analysis = $analyzer->analyze(
                $file['tmp_name'],
                $mimeType
            );

            // 5. Retrieve document types
            $documentTypes = $this->documentsModel->getAllDocumentTypes();

            if (empty($documentTypes)) {
                throw new Exception('No active document types found.');
            }

            // 6. Match detected document type
            $suggestedDocumentName = $analysis['document_name'] ?? null;
            $suggestedType = null;

            if (
                !empty($analysis['identified']) &&
                !empty($suggestedDocumentName)
            ) {
                foreach ($documentTypes as $type) {

                    if (
                        strtolower(trim($type['document_name'])) ===
                        strtolower(trim($suggestedDocumentName))
                    ) {
                        $suggestedType = $type;
                        break;
                    }
                }
            }

            // 7. Log analysis result
            error_log('DOCUMENT ANALYSIS: ' . json_encode([
                'identified' => $analysis['identified'] ?? false,
                'suggested_document_name' => $suggestedDocumentName,
                'suggested_type_id' => $suggestedType['id'] ?? null,
                'available_types' => count($documentTypes)
            ]));

            // 8. Return analysis result
            echo json_encode([
                'success' => true,
                'identified' => $analysis['identified'] ?? false,
                'suggested_document_name' => $suggestedDocumentName,
                'suggested_type_id' => $suggestedType['id'] ?? null,
                'confidence' => $analysis['confidence'] ?? 0,
                'message' => $analysis['message'] ?? 'Document analysis completed.',
                'document_types' => $documentTypes
            ]);

            exit;

        } catch (Throwable $e) {

            error_log('DOCUMENT ANALYSIS ERROR: ' . $e->getMessage());
            error_log('FILE: ' . $e->getFile());
            error_log('LINE: ' . $e->getLine());

            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to analyze document. Please check the server error log.'
            ]);

            exit;
        }
    }

    public function store()
    {
        try {

            // 1. Validate request method
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Invalid request method.');
            }

            // 2. Retrieve employee
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                throw new Exception('User session not found.');
            }

            $employee = $this->employeeModel->getByUserId($userId);

            if (!$employee) {
                throw new Exception('Employee profile not found.');
            }

            $employeeId = $employee['employee_id'] ?? null;

            if (!$employeeId) {
                throw new Exception('Employee ID not found.');
            }

            // 3. Validate uploaded document
            if (!isset($_FILES['document'])) {
                throw new Exception('Please select a document to upload.');
            }

            $file = $_FILES['document'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Document upload failed. Error code: ' . $file['error']);
            }

            if (!is_uploaded_file($file['tmp_name'])) {
                throw new Exception('Invalid uploaded document.');
            }

            if ($file['size'] <= 0) {
                throw new Exception('The uploaded document is empty.');
            }

            if ($file['size'] > 10 * 1024 * 1024) {
                throw new Exception('The document exceeds the 10 MB limit.');
            }

            // 4. Validate file extension
            $originalFilename = basename($file['name']);
            $extension = strtolower(
                pathinfo($originalFilename, PATHINFO_EXTENSION)
            );

            $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];

            if (!in_array($extension, $allowedExtensions, true)) {
                throw new Exception('Only PDF, JPG, JPEG, and PNG files are allowed.');
            }

            // 5. Validate actual MIME type
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);

            $allowedMimeTypes = [
                'pdf' => 'application/pdf',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png'
            ];

            if (
                !isset($allowedMimeTypes[$extension]) ||
                $mimeType !== $allowedMimeTypes[$extension]
            ) {
                throw new Exception('The uploaded file type is invalid.');
            }

            // 6. Validate document classification
            $documentTypeId = trim($_POST['document_type_id'] ?? '');

            if ($documentTypeId === '' || !ctype_digit($documentTypeId)) {
                throw new Exception('Please select a document classification.');
            }

            $documentType = $this->documentsModel->getDocumentTypeById(
                (int) $documentTypeId
            );

            if (!$documentType) {
                throw new Exception('The selected document classification is invalid.');
            }

            // 7. Validate document name
            $documentName = trim($_POST['document_name'] ?? '');

            if ($documentName === '') {
                throw new Exception('Document name is required.');
            }


            // 8. Create the correct upload directory
            $portalRoot = dirname(__DIR__, 2);

            $uploadDirectory = $portalRoot
                . '/public/assets/uploads/employee_documents/';

            if (
                !is_dir($uploadDirectory) &&
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)
            ) {
                throw new Exception('Unable to create document upload directory.');
            }

            // 9. Generate unique filename
            $newFilename = bin2hex(random_bytes(16)) . '.' . $extension;

            $destination = $uploadDirectory . $newFilename;

            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                throw new Exception('Failed to save the uploaded document.');
            }

            // 10. Prepare document information
            $relativePath = 'public/assets/uploads/employee_documents/' . $newFilename;

            $data = [
                'employee_id' => $employeeId,
                'document_type_id' => (int) $documentTypeId,
                'document_name' => $documentName,
                'original_filename' => $originalFilename,
                'file_path' => $relativePath,
                'file_type' => $mimeType,
                'file_size' => $file['size'],
                'extracted_text' => null,
                'classification_confidence' => 0,
                'classification_method' => 'manual',
                'classification_status' => 'identified'
            ];


            // 11. Save document information
            $success = $this->documentsModel->store($data);

            if (!$success) {
                throw new Exception('Document information could not be saved.');
            }

            // 12. Set success notification
            $_SESSION['success'] =
                'Document uploaded successfully and is awaiting HR verification.';

        } catch (Throwable $e) {

            // Remove uploaded file if database insertion failed
            if (isset($destination) && is_file($destination)) {
                unlink($destination);
            }

            error_log('EMPLOYEE DOCUMENT STORE ERROR: ' . $e->getMessage());
            error_log('FILE: ' . $e->getFile());
            error_log('LINE: ' . $e->getLine());

            $_SESSION['error'] = $e->getMessage();
        }

        // 13. Redirect back to employee documents
        header('Location: index.php?url=employee-document');
        exit;
    }


    public function download(): void
    {
        try {
            // 1. Validate logged-in user
            if (empty($_SESSION['user_id'])) {
                http_response_code(401);
                throw new \RuntimeException('Unauthorized access.');
            }

            $userId = (int) $_SESSION['user_id'];

            // 2. Validate document ID
            $documentId = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$documentId || $documentId <= 0) {
                http_response_code(400);
                throw new \RuntimeException('Invalid document ID.');
            }

            // 3. Retrieve document belonging to logged-in user
            $document = $this->documentsModel->getByIdAndUserId(
                $documentId,
                $userId
            );

            if (!$document) {
                http_response_code(404);
                throw new \RuntimeException('Document not found or access denied.');
            }

            // 4. Resolve portal root
            $portalRoot = dirname(__DIR__, 2);

            // 5. Resolve upload directory
            $uploadDirectory = realpath(
                $portalRoot .
                DIRECTORY_SEPARATOR . 'public' .
                DIRECTORY_SEPARATOR . 'assets' .
                DIRECTORY_SEPARATOR . 'uploads' .
                DIRECTORY_SEPARATOR . 'employee_documents'
            );

            if ($uploadDirectory === false || !is_dir($uploadDirectory)) {
                http_response_code(500);
                throw new \RuntimeException('Document upload directory not found.');
            }

            // 6. Normalize stored database path
            $storedPath = str_replace(
                '\\',
                '/',
                $document['file_path'] ?? ''
            );

            $storedFilename = basename($storedPath);

            if (
                $storedFilename === '' ||
                $storedFilename === '.' ||
                $storedFilename === '..'
            ) {
                http_response_code(400);
                throw new \RuntimeException('Invalid document storage filename.');
            }

            // 7. Resolve physical document
            $resolvedFile = realpath(
                $uploadDirectory . DIRECTORY_SEPARATOR . $storedFilename
            );

            // Normalize paths for Windows and Linux comparisons
            $normalizedDirectory = rtrim(
                str_replace('\\', '/', $uploadDirectory),
                '/'
            ) . '/';

            $normalizedFile = $resolvedFile !== false
                ? str_replace('\\', '/', $resolvedFile)
                : '';

            if (
                $resolvedFile === false ||
                !is_file($resolvedFile) ||
                !is_readable($resolvedFile) ||
                strncasecmp(
                    $normalizedFile,
                    $normalizedDirectory,
                    strlen($normalizedDirectory)
                ) !== 0
            ) {
                http_response_code(404);
                throw new \RuntimeException('Document file is unavailable.');
            }

            // 8. Prepare safe download filename
            $filename = basename(
                $document['original_filename'] ?? $storedFilename
            );

            if ($filename === '' || $filename === '.' || $filename === '..') {
                $filename = $storedFilename;
            }

            // 9. Detect actual MIME type
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($resolvedFile);

            if (!$mimeType) {
                $mimeType = 'application/octet-stream';
            }

            // 10. Get file size
            $fileSize = filesize($resolvedFile);

            if ($fileSize === false) {
                http_response_code(500);
                throw new \RuntimeException('Unable to determine document file size.');
            }

            // 11. Clear output buffers
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            // Prevent accidental output
            if (headers_sent($sourceFile, $sourceLine)) {
                error_log(
                    "DOCUMENT DOWNLOAD: Headers already sent at {$sourceFile}:{$sourceLine}"
                );
                exit;
            }

            // 12. Send download headers
            header('Content-Description: File Transfer');
            header('Content-Type: ' . $mimeType);
            header(
                'Content-Disposition: attachment; filename="' .
                addcslashes($filename, "\"\\") .
                '"; filename*=UTF-8\'\'' . rawurlencode($filename)
            );
            header('Content-Length: ' . $fileSize);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store, no-cache, must-revalidate');
            header('Pragma: public');
            header('Expires: 0');

            // 13. Output file
            $result = readfile($resolvedFile);

            if ($result === false) {
                error_log('DOCUMENT DOWNLOAD: readfile() failed.');
            }

            exit;

        } catch (\Throwable $e) {

            error_log(
                'DOCUMENT DOWNLOAD ERROR: ' . $e->getMessage()
            );

            if (!headers_sent()) {
                $statusCode = http_response_code();

                if ($statusCode < 400) {
                    http_response_code(500);
                }

                header('Content-Type: text/plain; charset=UTF-8');

                echo 'Unable to download document: ' .
                    htmlspecialchars(
                        $e->getMessage(),
                        ENT_QUOTES,
                        'UTF-8'
                    );
            }

            exit;
        }
    }

}
