CREATE TABLE ep_document_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(100) NOT NULL,
    document_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO ep_document_types
(category, document_name, description)
VALUES
('Personal & Identification', 'Birth Certificate', 'PSA Certificate of Live Birth'),
('Personal & Identification', 'Valid Government ID', 'Government-issued identification'),
('Personal & Identification', 'Marriage Certificate', 'Marriage certificate'),
('Educational Records', 'Transcript of Records', 'Academic transcript'),
('Educational Records', 'Diploma', 'Educational diploma'),
('Educational Records', 'Training Certificate', 'Training or seminar certificate'),
('Employment Records', 'Resume / CV', 'Employee resume'),
('Employment Records', 'Personal Data Sheet', 'Employee personal data sheet'),
('Employment Records', 'Employment Contract', 'Employment agreement'),
('Employment Records', 'Certificate of Employment', 'Proof of employment'),
('Employment Records', 'Appointment Letter', 'Employee appointment'),
('Government Records', 'SSS Document', 'Social Security System document'),
('Government Records', 'PhilHealth Document', 'PhilHealth document'),
('Government Records', 'Pag-IBIG Document', 'Pag-IBIG document'),
('Government Records', 'BIR Form 2316', 'Certificate of compensation payment and tax withheld'),
('Payroll Records', 'Payslip', 'Employee salary statement'),
('Leave Records', 'Medical Certificate', 'Medical supporting document'),
('Leave Records', 'Leave Application', 'Employee leave application'),
('Performance Records', 'Performance Evaluation', 'Employee performance assessment'),
('Other Documents', 'Unclassified Document', 'Document requiring manual classification');

CREATE TABLE ep_employee_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    document_type_id INT NULL,

    document_name VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_type VARCHAR(50) NOT NULL,
    file_size BIGINT NOT NULL,

    extracted_text LONGTEXT NULL,

    classification_confidence DECIMAL(5,2) DEFAULT 0,
    classification_method VARCHAR(50) DEFAULT 'rule-based',
    classification_status ENUM(
        'identified',
        'unclassified',
        'needs_review'
    ) DEFAULT 'unclassified',

    status ENUM(
        'Pending',
        'Approved',
        'Rejected'
    ) DEFAULT 'Pending',

    remarks TEXT NULL,

    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    verified_by INT NULL,
    verified_at DATETIME NULL,

    INDEX idx_employee (employee_id),
    INDEX idx_document_type (document_type_id),

    CONSTRAINT fk_employee_document_type
        FOREIGN KEY (document_type_id)
        REFERENCES ep_document_types(id)
        ON DELETE SET NULL
);