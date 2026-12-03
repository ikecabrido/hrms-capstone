<?php

namespace App\Services;

use Smalot\PdfParser\Parser;
use Throwable;

class DocumentAnalyzer
{
    /**
     * Analyze a PDF, JPG, JPEG, or PNG document.
     */
    public function analyze(string $filePath, string $mimeType): array
    {

        if (!is_file($filePath) || !is_readable($filePath)) {
            return $this->failedResult(
                'The uploaded document cannot be accessed.'
            );
        }

        try {

            if ($mimeType === 'application/pdf') {

                $text = $this->extractPdfText($filePath);

                // Use OCR when the PDF has no usable text layer.
                if (mb_strlen(trim($text)) < 20) {
                    $text = $this->ocrPdf($filePath);
                }

            } elseif (
                in_array($mimeType, [
                    'image/jpeg',
                    'image/png'
                ], true)
            ) {

                $text = $this->ocrImage($filePath);

            } else {

                return $this->failedResult(
                    'Unsupported document format.'
                );
            }

        } catch (Throwable $exception) {

            error_log(
                'DocumentAnalyzer error: ' . $exception->getMessage()
            );

            return $this->failedResult(
                'Document extraction failed. Check the server error log.'
            );
        }

        $text = $this->normalizeText($text);

        // Preserve extracted text for debugging.
        if (mb_strlen($text) < 10) {

            return [
                'identified' => false,
                'document_name' => null,
                'confidence' => 0,
                'message' => 'Unable to extract enough text from the document. Check OCR installation, image quality, or file readability.',
                'extracted_text' => $text
            ];
        }

        // ==========================================
        // DOCUMENT CLASSIFICATION RULES
        // Each keyword has an explicit numeric weight.
        // ==========================================

        $rules = [

            'Birth Certificate' => [
                'certificate of live birth' => 7,
                'certificate of birth' => 5,
                'registry number' => 2,
                'date of birth' => 1,
                'place of birth' => 1,
                'office of the civil registrar' => 2,
                'philippine statistics authority' => 2
            ],

            'Marriage Certificate' => [
                'certificate of marriage' => 8,
                'marriage certificate' => 8,
                'contracting parties' => 5,
                'solemnizing officer' => 5,
                'date of marriage' => 4,
                'place of marriage' => 4,
                'registry number' => 2,
                'marriage license' => 3,
                'name of husband' => 3,
                'name of wife' => 3,
                'husband' => 1,
                'wife' => 1,
                'civil registrar' => 2,
                'philippine statistics authority' => 2,
                'psa' => 1,
            ],

            'Valid Government ID' => [
                'republic of the philippines' => 2,
                'date of birth' => 1,
                'national id' => 5,
                'philippine identification card' => 5,
                'identification card' => 3,
                'driver license' => 4,
                'drivers license' => 4,
                'passport' => 4,
                'unified multipurpose identification' => 5,
                'umid' => 4,
                'postal identity card' => 3,
                'voter identification' => 3
            ],

            'Transcript of Records' => [
                'transcript of records' => 8,
                'academic records' => 3,
                'general weighted average' => 3,
                'course description' => 2,
                'semester' => 1,
                'school registrar' => 2
            ],

            'Diploma' => [
                'has conferred upon' => 5,
                'degree of' => 3,
                'diploma' => 4,
                'graduated' => 2,
                'in recognition of' => 1
            ],

            'Resume / CV' => [
                'curriculum vitae' => 7,
                'resume' => 5,
                'work experience' => 2,
                'educational background' => 2,
                'professional experience' => 2,
                'skills' => 1,
                'employment history' => 2
            ],

            'Personal Data Sheet' => [
                'personal data sheet' => 8,
                'civil status' => 2,
                'government issued id' => 2,
                'personal information' => 1,
                'educational background' => 1
            ],

            'Employment Contract' => [
                'employment agreement' => 5,
                'employment contract' => 8,
                'terms and conditions' => 2,
                'employer and employee' => 3,
                'job responsibilities' => 2
            ],

            'Certificate of Employment' => [
                'certificate of employment' => 8,
                'employed with' => 3,
                'date of employment' => 3,
                'this is to certify' => 1,
                'position held' => 2
            ],

            'Payslip' => [
                'payslip' => 7,
                'pay slip' => 7,
                'gross pay' => 3,
                'net pay' => 3,
                'salary period' => 3,
                'deductions' => 1,
                'basic salary' => 2
            ],

            'BIR Form 2316' => [
                'bir form 2316' => 8,
                'certificate of compensation payment' => 7,
                'tax withheld' => 3,
                'bureau of internal revenue' => 3,
                'annual compensation' => 2
            ],

            'Medical Certificate' => [
                'medical certificate' => 8,
                'attending physician' => 3,
                'medical findings' => 3,
                'diagnosis' => 2,
                'physical examination' => 2,
                'fit to work' => 2
            ],

            'Leave Application' => [
                'leave application' => 8,
                'type of leave' => 4,
                'inclusive dates' => 3,
                'leave credits' => 3,
                'date of filing' => 1
            ],

            'Training Certificate' => [
                'certificate of completion' => 4,
                'certificate of participation' => 6,
                'training program' => 3,
                'seminar' => 1,
                'successfully completed' => 2
            ],

            'Performance Evaluation' => [
                'performance evaluation' => 8,
                'performance appraisal' => 8,
                'employee assessment' => 4,
                'performance rating' => 3,
                'evaluation period' => 2
            ],

            'Appointment Letter' => [
                'appointment letter' => 7,
                'hereby appointed' => 5,
                'position assignment' => 3,
                'appointed as' => 3,
                'date of appointment' => 2
            ],

            'SSS Document' => [
                'social security system' => 6,
                'sss number' => 5,
                'social security number' => 4,
                'social security' => 2
            ],

            'PhilHealth Document' => [
                'philhealth' => 7,
                'philippine health insurance' => 5,
                'member data record' => 4,
                'philhealth identification number' => 5
            ],

            'Pag-IBIG Document' => [
                'pag ibig fund' => 6,
                'pagibig fund' => 6,
                'pag ibig' => 4,
                'membership identification number' => 3,
                'membership id number' => 3
            ]
        ];

        // ==========================================
        // SCORE DOCUMENT TYPES
        // ==========================================

        $scores = [];

        foreach ($rules as $documentName => $keywords) {
            $score = 0;

            foreach ($keywords as $keyword => $weight) {
                if (!is_string($keyword) || !is_numeric($weight)) {
                    error_log("Invalid analyzer rule: {$documentName}");
                    continue;
                }

                if (str_contains($text, $keyword)) {
                    $score += (int) $weight;
                }
            }

            $scores[$documentName] = $score;
        }
        arsort($scores);

        $names = array_keys($scores);

        $topName = $names[0] ?? null;
        $topScore = $topName !== null
            ? $scores[$topName]
            : 0;

        $secondScore = $scores[$names[1] ?? ''] ?? 0;

        // ==========================================
        // IDENTIFICATION THRESHOLD
        // ==========================================

        $identified = $topScore >= 4
            && ($topScore - $secondScore) >= 2;

        // This is a heuristic score, not an AI probability.
        $confidence = $topScore > 0
            ? min(
                99,
                round(
                    ($topScore / ($topScore + $secondScore + 1)) * 100,
                    2
                )
            )
            : 0;

        return [
            'identified' => $identified,
            'document_name' => $identified ? $topName : null,
            'confidence' => $identified ? $confidence : 0,
            'message' => $identified
                ? 'Document successfully identified.'
                : 'Document requires manual classification.',
            'extracted_text' => $text
        ];
    }

    // ==========================================
    // PDF TEXT EXTRACTION
    // ==========================================

    private function extractPdfText(string $filePath): string
    {
        $parser = new Parser();

        $pdf = $parser->parseFile($filePath);

        return $pdf->getText() ?: '';
    }

    // ==========================================
    // IMAGE OCR
    // ==========================================

    private function ocrImage(string $filePath): string
    {
        $binary = getenv('TESSERACT_PATH') ?: 'tesseract';

        $command = escapeshellarg($binary)
            . ' ' . escapeshellarg($filePath)
            . ' stdout -l eng --psm 6 2>&1';

        $output = [];
        $status = 0;

        exec($command, $output, $status);

        if ($status !== 0) {

            error_log(
                'Tesseract OCR failed: ' . implode("\n", $output)
            );

            return '';
        }

        return implode("\n", $output);
    }

    // ==========================================
    // SCANNED PDF OCR
    // ==========================================

    private function ocrPdf(string $filePath): string
    {
        $prefix = tempnam(
            sys_get_temp_dir(),
            'hrms_pdf_'
        );

        if ($prefix === false) {
            return '';
        }

        $binary = getenv('PDFTOPPM_PATH') ?: 'pdftoppm';

        $command = escapeshellarg($binary)
            . ' -f 1 -l 3 -r 250 -png '
            . escapeshellarg($filePath)
            . ' '
            . escapeshellarg($prefix)
            . ' 2>&1';

        $output = [];
        $status = 0;

        try {

            exec($command, $output, $status);

            if ($status !== 0) {

                error_log(
                    'PDF OCR conversion failed: ' . implode("\n", $output)
                );

                return '';
            }

            $images = glob($prefix . '-*.png') ?: [];

            if (empty($images)) {
                error_log('PDF OCR: No converted page images were generated.');
                return '';
            }

            $text = '';

            foreach ($images as $image) {

                $text .= $this->ocrImage($image) . "\n";

                @unlink($image);
            }

            return $text;

        } finally {

            // Remove temporary files even if OCR fails.
            foreach (glob($prefix . '-*.png') ?: [] as $image) {
                @unlink($image);
            }

            @unlink($prefix);
        }
    }

    // ==========================================
    // TEXT NORMALIZATION
    // ==========================================

    private function normalizeText(string $text): string
    {
        if (function_exists('mb_strtolower')) {
            $text = mb_strtolower($text, 'UTF-8');
        } else {
            $text = strtolower($text);
        }

        // Normalize whitespace.
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    // ==========================================
    // FAILED ANALYSIS RESPONSE
    // ==========================================

    private function failedResult(string $message): array
    {
        return [
            'identified' => false,
            'document_name' => null,
            'confidence' => 0,
            'message' => $message,
            'extracted_text' => ''
        ];
    }
}
