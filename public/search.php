<?php
session_start();
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if file is uploaded
if (!isset($_SESSION['uploaded_file'])) {
    $_SESSION['message'] = 'Please upload a file first.';
    $_SESSION['message_type'] = 'error';
    header('Location: index.php');
    exit;
}

define('UPLOAD_DIR', __DIR__ . '/../uploads/');
$filepath = UPLOAD_DIR . $_SESSION['uploaded_file'];

// Verify file exists
if (!file_exists($filepath)) {
    $_SESSION['message'] = 'Uploaded file not found. Please upload again.';
    $_SESSION['message_type'] = 'error';
    unset($_SESSION['uploaded_file']);
    header('Location: index.php');
    exit;
}

/**
 * Search through spreadsheet for matching text
 * Returns all rows that contain the search term
 */
function searchSpreadsheet($filepath, $searchTerm) {
    $results = [];

    try {
        $spreadsheet = IOFactory::load($filepath);

        // Search through all sheets
        foreach ($spreadsheet->getAllSheets() as $sheetIndex => $sheet) {
            $sheetName = $sheet->getTitle();
            $highestRow = $sheet->getHighestRow();
            $highestColumn = $sheet->getHighestColumn();

            // Iterate through each row
            for ($row = 1; $row <= $highestRow; $row++) {
                $rowData = [];
                $rowHasMatch = false;
                $matchingColumns = [];

                // Get all cells in the row
                $columnIterator = $sheet->getRowIterator($row)->current()->getCellIterator();
                $columnIterator->setIterateOnlyExistingCells(false);

                $colIndex = 0;
                foreach ($columnIterator as $cell) {
                    $cellValue = (string)$cell->getValue();
                    $rowData[] = $cellValue;

                    // Check if this cell contains the search term (case-insensitive)
                    if (stripos($cellValue, $searchTerm) !== false) {
                        $rowHasMatch = true;
                        $matchingColumns[] = $colIndex;
                    }

                    $colIndex++;
                }

                // If row contains match, add to results
                if ($rowHasMatch) {
                    $results[] = [
                        'sheet_name' => $sheetName,
                        'sheet_index' => $sheetIndex,
                        'row_number' => $row,
                        'row_data' => $rowData,
                        'matching_columns' => $matchingColumns
                    ];
                }
            }
        }

    } catch (Exception $e) {
        throw new Exception('Error searching spreadsheet: ' . $e->getMessage());
    }

    return $results;
}

// Handle search request
$searchResults = null;
$searchTerm = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search_term'])) {
    $searchTerm = trim($_POST['search_term']);

    if (empty($searchTerm)) {
        $errorMessage = 'Please enter a search term.';
    } else {
        try {
            $searchResults = searchSpreadsheet($filepath, $searchTerm);
        } catch (Exception $e) {
            $errorMessage = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Spreadsheet</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .header {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 30px;
            margin-bottom: 20px;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        .file-info {
            background: #f8f9ff;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #666;
        }
        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        .search-input {
            flex: 1;
            padding: 15px;
            border: 2px solid #667eea;
            border-radius: 5px;
            font-size: 16px;
            outline: none;
        }
        .search-input:focus {
            border-color: #764ba2;
        }
        .search-btn {
            padding: 15px 30px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
        }
        .search-btn:hover {
            background: #764ba2;
        }
        .upload-new {
            display: inline-block;
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-size: 14px;
            transition: background 0.3s;
        }
        .upload-new:hover {
            background: #5a6268;
        }
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .results {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 30px;
        }
        .result-summary {
            margin-bottom: 20px;
            color: #666;
            font-size: 18px;
        }
        .result-item {
            background: #f8f9ff;
            border-left: 4px solid #667eea;
            padding: 20px;
            margin-bottom: 15px;
            border-radius: 5px;
        }
        .result-meta {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
            font-weight: 600;
        }
        .row-data {
            background: white;
            border-radius: 5px;
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        th {
            background: #667eea;
            color: white;
            font-weight: 600;
        }
        td {
            color: #333;
        }
        .highlight {
            background: #fff3cd;
            padding: 2px 4px;
            border-radius: 3px;
            font-weight: 600;
        }
        .no-results {
            text-align: center;
            padding: 40px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔍 Search Spreadsheet</h1>

            <div class="file-info">
                <strong>File:</strong> <?= htmlspecialchars($_SESSION['original_name']) ?><br>
                <strong>Sheets:</strong> <?= $_SESSION['sheet_count'] ?> |
                <strong>Rows:</strong> <?= $_SESSION['row_count'] ?>
            </div>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-<?= $_SESSION['message_type'] ?? 'success' ?>">
                    <?= htmlspecialchars($_SESSION['message']) ?>
                </div>
                <?php unset($_SESSION['message'], $_SESSION['message_type']); ?>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
                <div class="alert alert-error">
                    <?= htmlspecialchars($errorMessage) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="search-form">
                <input
                    type="text"
                    name="search_term"
                    class="search-input"
                    placeholder="Enter text to search for..."
                    value="<?= htmlspecialchars($searchTerm) ?>"
                    autofocus
                    required
                >
                <button type="submit" class="search-btn">Search</button>
            </form>

            <a href="index.php" class="upload-new">← Upload New File</a>
        </div>

        <?php if ($searchResults !== null): ?>
            <div class="results">
                <div class="result-summary">
                    <?php if (count($searchResults) > 0): ?>
                        Found <strong><?= count($searchResults) ?></strong> matching row(s) for "<?= htmlspecialchars($searchTerm) ?>"
                    <?php else: ?>
                        <div class="no-results">
                            No results found for "<?= htmlspecialchars($searchTerm) ?>"
                        </div>
                    <?php endif; ?>
                </div>

                <?php foreach ($searchResults as $result): ?>
                    <div class="result-item">
                        <div class="result-meta">
                            Sheet: <?= htmlspecialchars($result['sheet_name']) ?> |
                            Row: <?= $result['row_number'] ?>
                        </div>

                        <div class="row-data">
                            <table>
                                <thead>
                                    <tr>
                                        <?php foreach ($result['row_data'] as $index => $cell): ?>
                                            <th>Col <?= chr(65 + $index) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <?php foreach ($result['row_data'] as $index => $cell): ?>
                                            <td>
                                                <?php if (in_array($index, $result['matching_columns'])): ?>
                                                    <?php
                                                    // Highlight the matching text
                                                    $highlighted = preg_replace(
                                                        '/(' . preg_quote($searchTerm, '/') . ')/i',
                                                        '<span class="highlight">$1</span>',
                                                        htmlspecialchars($cell)
                                                    );
                                                    echo $highlighted;
                                                    ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars($cell) ?>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
