<?php
session_start();
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Check if a string is a valid IPv4 address
 */
function isIPv4($value) {
    return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
}

/**
 * Perform reverse DNS lookup on an IP address
 */
function reverseDNSLookup($ip) {
    $hostname = @gethostbyaddr($ip);
    // gethostbyaddr returns the IP itself if lookup fails
    return ($hostname !== $ip) ? $hostname : null;
}

/**
 * Parse firewall rules from exported file
 */
function parseFirewallRules($filePath = '/var/www/html/firewall-rules.txt') {
    $rules = [];

    if (!file_exists($filePath)) {
        return $rules;
    }

    $content = file_get_contents($filePath);
    $currentZone = null;

    foreach (explode("\n", $content) as $line) {
        // Detect zone
        if (preg_match('/^(\w+)/', $line, $matches)) {
            $currentZone = $matches[1];
        }

        // Parse rich rules
        if (preg_match('/rule family="ipv4" source address="([^"]+)" port port="([^"]+)" protocol="([^"]+)" (accept|reject|drop)/', $line, $matches)) {
            $rules[] = [
                'zone' => $currentZone,
                'source_ip' => $matches[1],
                'port' => $matches[2],
                'protocol' => strtoupper($matches[3]),
                'action' => strtoupper($matches[4])
            ];
        }
    }

    return $rules;
}

/**
 * Get all IPv4 addresses from search results only
 */
function getIPsFromSearchResults($searchResults) {
    $ips = [];

    foreach ($searchResults as $result) {
        foreach ($result['row_data'] as $cellValue) {
            $cellValue = trim((string)$cellValue);
            if (isIPv4($cellValue)) {
                $ips[$cellValue] = true;
            }
        }
    }

    return array_keys($ips);
}

/**
 * Filter firewall rules by IPs found in spreadsheet
 */
function matchFirewallRules($rules, $spreadsheetIPs) {
    $matched = [];

    foreach ($rules as $rule) {
        if (in_array($rule['source_ip'], $spreadsheetIPs)) {
            $matched[] = $rule;
        }
    }

    return $matched;
}

/**
 * Generate firewall-cmd commands to copy rules from one IP to another within each row
 */
function generateFirewallCopyCommands($searchResults, $firewallRules) {
    $commands = [];

    // Create a map of IP -> rules
    $rulesByIP = [];
    foreach ($firewallRules as $rule) {
        $rulesByIP[$rule['source_ip']][] = $rule;
    }

    // For each search result row
    foreach ($searchResults as $result) {
        // Get all IPs in this row
        $ipsInRow = [];
        foreach ($result['row_data'] as $cellValue) {
            $cellValue = trim((string)$cellValue);
            if (isIPv4($cellValue)) {
                $ipsInRow[] = $cellValue;
            }
        }

        // Skip if less than 2 IPs in the row
        if (count($ipsInRow) < 2) {
            continue;
        }

        // Find IPs with rules and IPs without rules
        $ipsWithRules = [];
        $ipsWithoutRules = [];

        foreach ($ipsInRow as $ip) {
            if (isset($rulesByIP[$ip]) && !empty($rulesByIP[$ip])) {
                $ipsWithRules[] = $ip;
            } else {
                $ipsWithoutRules[] = $ip;
            }
        }

        // Skip if no IPs with rules or no IPs without rules
        if (empty($ipsWithRules) || empty($ipsWithoutRules)) {
            continue;
        }

        // Generate commands for each source IP with rules
        foreach ($ipsWithRules as $sourceIP) {
            foreach ($ipsWithoutRules as $targetIP) {
                $commands[] = "# Copy rules from {$sourceIP} to {$targetIP}";

                foreach ($rulesByIP[$sourceIP] as $rule) {
                    $zone = $rule['zone'];
                    $port = $rule['port'];
                    $protocol = strtolower($rule['protocol']);
                    $action = strtolower($rule['action']);

                    $cmd = "firewall-cmd --zone={$zone} --add-rich-rule='rule family=\"ipv4\" source address=\"{$targetIP}\" port port=\"{$port}\" protocol=\"{$protocol}\" {$action}'";
                    $commands[] = $cmd;
                }

                $commands[] = ""; // Empty line for readability
            }
        }
    }

    // Add reload command if there are any commands
    if (!empty($commands)) {
        $commands[] = "# Reload firewall to apply changes";
        $commands[] = "firewall-cmd --reload";
    }

    return $commands;
}

/**
 * Generate Ansible playbook for adding firewall rules
 */
function generateAnsiblePlaybook($searchResults, $firewallRules) {
    // Create a map of IP -> rules
    $rulesByIP = [];
    foreach ($firewallRules as $rule) {
        $rulesByIP[$rule['source_ip']][] = $rule;
    }

    // Collect target IPs and their rules to add
    $targetIPsWithRules = [];

    foreach ($searchResults as $result) {
        $ipsInRow = [];
        foreach ($result['row_data'] as $cellValue) {
            $cellValue = trim((string)$cellValue);
            if (isIPv4($cellValue)) {
                $ipsInRow[] = $cellValue;
            }
        }

        if (count($ipsInRow) < 2) {
            continue;
        }

        $ipsWithRules = [];
        $ipsWithoutRules = [];

        foreach ($ipsInRow as $ip) {
            if (isset($rulesByIP[$ip]) && !empty($rulesByIP[$ip])) {
                $ipsWithRules[] = $ip;
            } else {
                $ipsWithoutRules[] = $ip;
            }
        }

        if (empty($ipsWithRules) || empty($ipsWithoutRules)) {
            continue;
        }

        // For each target IP, copy rules from source IPs
        foreach ($ipsWithoutRules as $targetIP) {
            foreach ($ipsWithRules as $sourceIP) {
                foreach ($rulesByIP[$sourceIP] as $rule) {
                    $targetIPsWithRules[$targetIP][] = [
                        'zone' => $rule['zone'],
                        'port' => $rule['port'],
                        'protocol' => strtolower($rule['protocol']),
                        'action' => strtolower($rule['action'])
                    ];
                }
            }
        }
    }

    // Return empty if no rules to add
    if (empty($targetIPsWithRules)) {
        return '';
    }

    // Get zone from first rule (assuming all same zone)
    $zone = 'ushr';
    if (!empty($firewallRules)) {
        $zone = $firewallRules[0]['zone'];
    }

    // Build playbook
    $playbook = "---\n";
    $playbook .= "- name: Manage firewall rich rules for zone {$zone}\n";
    $playbook .= "  hosts: all\n";
    $playbook .= "  become: yes\n";
    $playbook .= "  tasks:\n\n";

    foreach ($targetIPsWithRules as $targetIP => $rules) {
        // Deduplicate rules by port/protocol
        $uniqueRules = [];
        foreach ($rules as $rule) {
            $key = $rule['port'] . '_' . $rule['protocol'];
            $uniqueRules[$key] = $rule;
        }

        $safeIP = str_replace('.', '_', $targetIP);
        $playbook .= "    - name: Add rich rules for {$targetIP}\n";
        $playbook .= "      ansible.posix.firewalld:\n";
        $playbook .= "        zone: {$zone}\n";
        $playbook .= "        rich_rule: 'rule family=\"ipv4\" source address=\"{$targetIP}\" port port=\"{{ item.port }}\" protocol=\"{{ item.proto }}\" accept'\n";
        $playbook .= "        permanent: true\n";
        $playbook .= "        state: enabled\n";
        $playbook .= "      loop:\n";

        foreach ($uniqueRules as $rule) {
            $playbook .= "        - { port: \"{$rule['port']}\", proto: \"{$rule['protocol']}\" }\n";
        }

        $playbook .= "      tags:\n";
        $playbook .= "        - {$safeIP}\n";
        $playbook .= "\n";
    }

    $playbook .= "    - name: Reload firewalld\n";
    $playbook .= "      ansible.builtin.command: firewall-cmd --reload\n";
    $playbook .= "\n";
    $playbook .= "    - name: Ensure /data/firewalld directory exists\n";
    $playbook .= "      ansible.builtin.file:\n";
    $playbook .= "        path: /data/firewalld\n";
    $playbook .= "        state: directory\n";
    $playbook .= "        mode: '0755'\n";
    $playbook .= "\n";
    $playbook .= "    - name: Dump active firewalld rules\n";
    $playbook .= "      ansible.builtin.command: >\n";
    $playbook .= "        firewall-cmd --list-all-zones\n";
    $playbook .= "      register: firewalld_rules\n";
    $playbook .= "\n";
    $playbook .= "    - name: Write rules dump to timestamped file\n";
    $playbook .= "      ansible.builtin.copy:\n";
    $playbook .= "        content: \"{{ firewalld_rules.stdout }}\"\n";
    $playbook .= "        dest: \"/data/firewalld/firewalld-rules-{{ ansible_date_time.iso8601_basic[:12] }}.txt\"\n";
    $playbook .= "        mode: '0644'\n";

    return $playbook;
}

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
                $dnsLookups = [];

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

                    // Check if cell value is an IPv4 address and perform reverse DNS lookup
                    if (isIPv4(trim($cellValue))) {
                        $hostname = reverseDNSLookup(trim($cellValue));
                        $dnsLookups[$colIndex] = $hostname;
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
                        'matching_columns' => $matchingColumns,
                        'dns_lookups' => $dnsLookups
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
$firewallRules = [];
$firewallCopyCommands = [];
$ansiblePlaybook = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search_term'])) {
    $searchTerm = trim($_POST['search_term']);

    if (empty($searchTerm)) {
        $errorMessage = 'Please enter a search term.';
    } else {
        try {
            $searchResults = searchSpreadsheet($filepath, $searchTerm);

            // Get firewall rules and match with IPs in search results only
            $allFirewallRules = parseFirewallRules();
            $searchResultIPs = getIPsFromSearchResults($searchResults);
            $firewallRules = matchFirewallRules($allFirewallRules, $searchResultIPs);

            // Generate firewall copy commands
            $firewallCopyCommands = generateFirewallCopyCommands($searchResults, $firewallRules);

            // Generate Ansible playbook
            $ansiblePlaybook = generateAnsiblePlaybook($searchResults, $firewallRules);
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
        .dns-result {
            display: block;
            font-size: 11px;
            color: #28a745;
            margin-top: 4px;
            font-weight: 500;
        }
        .dns-result::before {
            content: "🌐 ";
        }
        .dns-failed {
            color: #999;
        }
        .dns-failed::before {
            content: "🔍 ";
        }
        .firewall-rules {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 30px;
            margin-top: 20px;
        }
        .firewall-header {
            color: #333;
            font-size: 20px;
            margin-bottom: 15px;
            font-weight: 600;
        }
        .firewall-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .firewall-table th {
            background: #28a745;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #218838;
        }
        .firewall-table td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
            color: #333;
        }
        .firewall-table tr:hover {
            background: #f8f9ff;
        }
        .fw-ip {
            font-family: 'Courier New', monospace;
            color: #667eea;
            font-weight: 600;
        }
        .fw-port {
            font-family: 'Courier New', monospace;
            color: #e83e8c;
        }
        .fw-protocol {
            background: #e7f3ff;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
        }
        .fw-action {
            background: #d4edda;
            color: #155724;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
        }
        .firewall-commands {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 30px;
            margin-top: 20px;
        }
        .commands-header {
            color: #333;
            font-size: 20px;
            margin-bottom: 15px;
            font-weight: 600;
        }
        .command-block {
            background: #2d2d2d;
            border-radius: 5px;
            padding: 20px;
            overflow-x: auto;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            line-height: 1.6;
            color: #f8f8f2;
            margin-top: 15px;
        }
        .command-block pre {
            margin: 0;
            white-space: pre-wrap;
            word-wrap: break-word;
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

                                                <?php if (array_key_exists($index, $result['dns_lookups'] ?? [])): ?>
                                                    <?php if ($result['dns_lookups'][$index] !== null): ?>
                                                        <span class="dns-result"><?= htmlspecialchars($result['dns_lookups'][$index]) ?></span>
                                                    <?php else: ?>
                                                        <span class="dns-result dns-failed">No reverse DNS</span>
                                                    <?php endif; ?>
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

        <?php if (!empty($firewallRules)): ?>
            <div class="firewall-rules">
                <div class="firewall-header">🔥 Firewall Rules (Matched IPs from Search Results)</div>
                <table class="firewall-table">
                    <thead>
                        <tr>
                            <th>Source IP</th>
                            <th>Zone</th>
                            <th>Port</th>
                            <th>Protocol</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($firewallRules as $rule): ?>
                            <tr>
                                <td><span class="fw-ip"><?= htmlspecialchars($rule['source_ip']) ?></span></td>
                                <td><?= htmlspecialchars($rule['zone']) ?></td>
                                <td><span class="fw-port"><?= htmlspecialchars($rule['port']) ?></span></td>
                                <td><span class="fw-protocol"><?= htmlspecialchars($rule['protocol']) ?></span></td>
                                <td><span class="fw-action"><?= htmlspecialchars($rule['action']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (!empty($firewallCopyCommands)): ?>
            <div class="firewall-commands">
                <div class="commands-header">📋 Firewall Rule Copy Commands</div>
                <p style="color: #666; margin-top: 10px;">Copy rules from IPs with existing firewall rules to other IPs in the same row:</p>
                <div class="command-block">
                    <pre><?= htmlspecialchars(implode("\n", $firewallCopyCommands)) ?></pre>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($ansiblePlaybook)): ?>
            <div class="firewall-commands">
                <div class="commands-header">🤖 Ansible Playbook</div>
                <p style="color: #666; margin-top: 10px;">Run this playbook to add firewall rules. Use tags to target specific IPs (e.g., <code>ansible-playbook playbook.yml --tags 192_168_1_1</code>):</p>
                <div class="command-block">
                    <pre><?= htmlspecialchars($ansiblePlaybook) ?></pre>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
