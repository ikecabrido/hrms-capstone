<?php

namespace App\Models;

use App\Config\Database;
use PDO;
use PDOException;

class Documents
{
    private $conn;

    private string $employeeDocuments = 'ep_employee_documents';
    private string $documentTypes = 'ep_document_types';

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
    }
    public function getDocumentTypeByName(string $documentName): ?array
    {
        try {
            $sql = "SELECT id, category, document_name
                    FROM {$this->documentTypes}
                    WHERE document_name = :document_name
                    AND is_active = 1
                    LIMIT 1";

            $stmt = $this->conn->prepare($sql);

            $stmt->execute([
                'document_name' => $documentName
            ]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        } catch (PDOException $e) {

            error_log(
                "GET DOCUMENT TYPE ERROR: " .
                $e->getMessage()
            );

            throw $e;
        }
    }

    public function getAllDocumentTypes(): array
    {
        $sql = "SELECT id, category, document_name
            FROM {$this->documentTypes}
            WHERE is_active = 1
            ORDER BY category ASC, document_name ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Check whether a document type exists and is active.
     */
    public function getActiveDocumentTypeById(int $documentTypeId): ?array
    {
        $sql = "SELECT id, category, document_name
            FROM {$this->documentTypes}
            WHERE id = :id
              AND is_active = 1
            LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute(['id' => $documentTypeId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Save an employee document record.
     */
    public function store(array $data): bool
    {
        try {
            $sql = "INSERT INTO {$this->employeeDocuments} (
                    employee_id,
                    document_type_id,
                    document_name,
                    original_filename,
                    file_path,
                    file_type,
                    file_size,
                    extracted_text,
                    classification_confidence,
                    classification_method,
                    classification_status,
                    status
                ) VALUES (
                    :employee_id,
                    :document_type_id,
                    :document_name,
                    :original_filename,
                    :file_path,
                    :file_type,
                    :file_size,
                    :extracted_text,
                    :classification_confidence,
                    :classification_method,
                    :classification_status,
                    'Pending'
                )";

            $stmt = $this->conn->prepare($sql);

            return $stmt->execute([
                ':employee_id' => $data['employee_id'],
                ':document_type_id' => $data['document_type_id'] ?: null,
                ':document_name' => $data['document_name'],
                ':original_filename' => $data['original_filename'],
                ':file_path' => $data['file_path'],
                ':file_type' => $data['file_type'],
                ':file_size' => $data['file_size'],
                ':extracted_text' => $data['extracted_text'] ?? null,
                ':classification_confidence' => $data['classification_confidence'] ?? 0,
                ':classification_method' => $data['classification_method'] ?? 'rule-based',
                ':classification_status' => $data['classification_status'] ?? 'unclassified'
            ]);

        } catch (PDOException $e) {
            error_log("STORE EMPLOYEE DOCUMENT ERROR: " . $e->getMessage());
            throw $e;
        }
    }

    public function getDocumentTypeById(int $id): ?array
    {
        try {
            $sql = "SELECT id, category, document_name
                FROM {$this->documentTypes}
                WHERE id = :id
                AND is_active = 1
                LIMIT 1";

            $stmt = $this->conn->prepare($sql);

            $stmt->execute([
                'id' => $id
            ]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        } catch (PDOException $e) {

            error_log(
                'GET DOCUMENT TYPE BY ID ERROR: ' . $e->getMessage()
            );

            throw $e;
        }
    }

    public function getByUserId(int $userId): array
    {
        try {
            $sql = "SELECT
                    d.id,
                    d.employee_id,
                    d.document_type_id,
                    dt.document_name AS document_type,
                    d.document_name,
                    d.original_filename,
                    d.file_path,
                    d.file_type,
                    d.file_size,
                    d.classification_confidence,
                    d.classification_method,
                    d.classification_status,
                    d.status,
                    d.remarks,
                    d.uploaded_at,
                    d.verified_by,
                    d.verified_at

                FROM {$this->employeeDocuments} d

                INNER JOIN em_employees e
                    ON e.employee_id = d.employee_id

                LEFT JOIN {$this->documentTypes} dt
                    ON dt.id = d.document_type_id

                WHERE e.user_id = :user_id

                ORDER BY d.uploaded_at DESC";

            $stmt = $this->conn->prepare($sql);

            $stmt->execute([
                'user_id' => $userId
            ]);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {

            error_log(
                'GET EMPLOYEE DOCUMENTS ERROR: ' . $e->getMessage()
            );

            throw $e;
        }
    }
    public function getDocumentByIdAndUserId(int $documentId, int $userId): ?array
    {
        $sql = "
        SELECT
            d.id,
            d.employee_id,
            d.original_filename,
            d.file_path,
            d.file_type,
            d.file_size
        FROM {$this->employeeDocuments} d
        INNER JOIN em_employees e
            ON e.employee_id = d.employee_id
        WHERE d.id = :document_id
          AND e.user_id = :user_id
        LIMIT 1
    ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            ':document_id' => $documentId,
            ':user_id' => $userId
        ]);

        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        return $document ?: null;
    }
    public function getByIdAndUserId(int $documentId, int $userId): ?array
    {
        try {
            $sql = "
            SELECT
                d.id,
                d.employee_id,
                d.original_filename,
                d.file_path,
                d.file_type,
                d.file_size
            FROM {$this->employeeDocuments} d
            INNER JOIN em_employees e
                ON e.employee_id = d.employee_id
            WHERE d.id = :document_id
                AND e.user_id = :user_id
            LIMIT 1
        ";

            $stmt = $this->conn->prepare($sql);

            $stmt->execute([
                ':document_id' => $documentId,
                ':user_id' => $userId
            ]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        } catch (PDOException $e) {
            error_log('GET EMPLOYEE DOCUMENT ERROR: ' . $e->getMessage());
            throw $e;
        }
    }
}
