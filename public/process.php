<?php
session_start();
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

// Configuration
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 50 * 1024 * 1024); // 50 MB
define('ALLOWED_EXTENSIONS', ['csv', 'xls', 'xlsx']);

/**
 * Handle file upload
 */
function handleUpload() {
    if (!isset($_FILES['spreadsheet']) || $_FILES['spreadsheet']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload failed. Please try again.');
    }

    $file = $_FILES['spreadsheet'];

    // Validate file size
    if ($file['size'] > MAX_FILE_SIZE) {
        throw new Exception('File is too large. Maximum size is 50 MB.');
    }

    // Validate extension
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($fileExtension, ALLOWED_EXTENSIONS)) {
        throw new Exception('Invalid file type. Only CSV, XLS, and XLSX are allowed.');
    }

    // Create uploads directory if it doesn't exist
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    // Generate unique filename
    $filename = uniqid('spreadsheet_', true) . '.' . $fileExtension;
    $destination = UPLOAD_DIR . $filename;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception('Failed to save uploaded file.');
    }

    return [
        'filename' => $filename,
        'original_name' => $file['name'],
        'size' => $file['size'],
        'extension' => $fileExtension
    ];
}

/**
 * Validate spreadsheet by attempting to load it
 */
function validateSpreadsheet($filepath) {
    try {
        $spreadsheet = IOFactory::load($filepath);
        $sheetCount = $spreadsheet->getSheetCount();
        $rowCount = $spreadsheet->getActiveSheet()->getHighestRow();

        return [
            'valid' => true,
            'sheet_count' => $sheetCount,
            'row_count' => $rowCount
        ];
    } catch (Exception $e) {
        return [
            'valid' => false,
            'error' => $e->getMessage()
        ];
    }
}

// Process upload
try {
    $fileInfo = handleUpload();
    $filepath = UPLOAD_DIR . $fileInfo['filename'];

    // Validate the spreadsheet
    $validation = validateSpreadsheet($filepath);

    if (!$validation['valid']) {
        unlink($filepath); // Delete invalid file
        throw new Exception('Invalid spreadsheet: ' . $validation['error']);
    }

    // Store file info in session
    $_SESSION['uploaded_file'] = $fileInfo['filename'];
    $_SESSION['original_name'] = $fileInfo['original_name'];
    $_SESSION['sheet_count'] = $validation['sheet_count'];
    $_SESSION['row_count'] = $validation['row_count'];

    $_SESSION['message'] = 'File uploaded successfully! Found ' . $validation['sheet_count'] . ' sheet(s) with ' . $validation['row_count'] . ' rows.';
    $_SESSION['message_type'] = 'success';

    header('Location: search.php');
    exit;

} catch (Exception $e) {
    $_SESSION['message'] = 'Error: ' . $e->getMessage();
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}
