<?php
// process.php - Handles encrypted data from all 5 cipher methods

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Get the JSON data from the request
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['results'])) {
    echo json_encode([
        'success' => false, 
        'message' => 'No data received',
        'received' => $data
    ]);
    exit;
}

// Start session for data storage
session_start();

// Store all data
$_SESSION['encryption_data'] = $data;

// Decryption functions for demonstration
function decryptCaesar($text, $shift) {
    $shift = intval($shift);
    $result = '';
    for ($i = 0; $i < strlen($text); $i++) {
        $char = $text[$i];
        $code = ord($char);
        
        if ($code >= 65 && $code <= 90) {
            $result .= chr((($code - 65 - $shift + 26) % 26) + 65);
        } elseif ($code >= 97 && $code <= 122) {
            $result .= chr((($code - 97 - $shift + 26) % 26) + 97);
        } elseif ($code >= 48 && $code <= 57) {
            $result .= chr((($code - 48 - $shift + 10) % 10) + 48);
        } else {
            $result .= $char;
        }
    }
    return $result;
}

function decryptVigenere($text, $key) {
    $key = strtoupper(preg_replace('/[^A-Z]/', '', $key));
    if (strlen($key) === 0) $key = 'A';
    
    $result = '';
    $keyIndex = 0;
    
    for ($i = 0; $i < strlen($text); $i++) {
        $char = $text[$i];
        $code = ord($char);
        
        if ($code >= 65 && $code <= 90) {
            $shift = ord($key[$keyIndex % strlen($key)]) - 65;
            $result .= chr((($code - 65 - $shift + 26) % 26) + 65);
            $keyIndex++;
        } elseif ($code >= 97 && $code <= 122) {
            $shift = ord($key[$keyIndex % strlen($key)]) - 65;
            $result .= chr((($code - 97 - $shift + 26) % 26) + 97);
            $keyIndex++;
        } else {
            $result .= $char;
        }
    }
    return $result;
}

function decryptRailFence($text, $rails) {
    $rails = intval($rails);
    if ($rails < 2) $rails = 2;
    if ($rails > strlen($text)) $rails = strlen($text);
    
    $result = array_fill(0, strlen($text), ' ');
    $index = 0;
    
    // Calculate the rail pattern
    for ($rail = 0; $rail < $rails; $rail++) {
        $down = true;
        $row = $rail;
        
        for ($col = 0; $col < strlen($text); $col++) {
            if ($row === $rail) {
                $result[$col] = $text[$index++];
            }
            
            if ($down) {
                $row++;
                if ($row === $rails) {
                    $row = $rails - 2;
                    $down = false;
                }
            } else {
                $row--;
                if ($row === -1) {
                    $row = 1;
                    $down = true;
                }
            }
        }
    }
    
    // Find the original order
    $fence = array_fill(0, $rails, array());
    $rail = 0;
    $direction = 1;
    
    for ($i = 0; $i < strlen($text); $i++) {
        $fence[$rail][] = $i;
        $rail += $direction;
        if ($rail === $rails - 1 || $rail === 0) {
            $direction = -$direction;
        }
    }
    
    // Reconstruct the text
    $plaintext = array_fill(0, strlen($text), '');
    $charIndex = 0;
    
    for ($rail = 0; $rail < $rails; $rail++) {
        foreach ($fence[$rail] as $pos) {
            $plaintext[$pos] = $text[$charIndex++];
        }
    }
    
    return implode('', $plaintext);
}

function decryptColumnarTransposition($text, $key) {
    $key = strtoupper(preg_replace('/[^A-Z]/', '', $key));
    if (strlen($key) === 0) $key = 'A';
    
    $numCols = strlen($key);
    $numRows = ceil(strlen($text) / $numCols);
    
    // Get column order based on key
    $order = array();
    $sortedKey = str_split($key);
    sort($sortedKey);
    
    for ($i = 0; $i < strlen($key); $i++) {
        $order[] = array_search($sortedKey[$i], str_split($key));
        $sortedKey[array_search($sortedKey[$i], $sortedKey)] = null;
    }
    
    // Create matrix
    $matrix = array_fill(0, $numRows, array_fill(0, $numCols, ''));
    $index = 0;
    
    // Fill matrix column by column
    for ($colIndex = 0; $colIndex < $numCols; $colIndex++) {
        $col = array_search($colIndex, $order);
        for ($row = 0; $row < $numRows; $row++) {
            if ($index < strlen($text)) {
                $matrix[$row][$col] = $text[$index++];
            }
        }
    }
    
    // Read matrix row by row
    $result = '';
    for ($row = 0; $row < $numRows; $row++) {
        for ($col = 0; $col < $numCols; $col++) {
            $result .= $matrix[$row][$col];
        }
    }
    
    // Remove padding
    $result = rtrim($result, 'X');
    
    return $result;
}

function decryptHill($text, $matrixStr) {
    $nums = array_map('intval', preg_split('/\s+/', trim($matrixStr)));
    if (count($nums) < 4) return $text;
    
    // Matrix: [[a, b], [c, d]]
    $a = $nums[0]; $b = $nums[1];
    $c = $nums[2]; $d = $nums[3];
    
    // Calculate determinant
    $det = ($a * $d - $b * $c) % 26;
    if ($det < 0) $det += 26;
    
    // Find modular inverse of determinant
    $detInv = null;
    for ($i = 1; $i < 26; $i++) {
        if (($det * $i) % 26 === 1) {
            $detInv = $i;
            break;
        }
    }
    
    if ($detInv === null) return $text;
    
    // Calculate inverse matrix
    $invA = ($d * $detInv) % 26;
    $invB = ((-$b + 26) * $detInv) % 26;
    $invC = ((-$c + 26) * $detInv) % 26;
    $invD = ($a * $detInv) % 26;
    
    $matrix = [[$invA, $invB], [$invC, $invD]];
    
    // Process text in pairs
    $result = '';
    for ($i = 0; $i < strlen($text); $i += 2) {
        if ($i + 1 >= strlen($text)) break;
        
        $c1 = ord($text[$i]) - 65;
        $c2 = ord($text[$i + 1]) - 65;
        
        $p1 = ($matrix[0][0] * $c1 + $matrix[0][1] * $c2) % 26;
        $p2 = ($matrix[1][0] * $c1 + $matrix[1][1] * $c2) % 26;
        
        if ($p1 < 0) $p1 += 26;
        if ($p2 < 0) $p2 += 26;
        
        $result .= chr($p1 + 65) . chr($p2 + 65);
    }
    
    return $result;
}

// Decrypt received data
$decryptedResults = array();
foreach ($data['results'] as $result) {
    $decryptedValue = '';
    
    switch ($result['cipher']) {
        case 'caesar':
            $decryptedValue = decryptCaesar($result['encrypted'], $data['keys']['caesar']);
            break;
        case 'vigenere':
            $decryptedValue = decryptVigenere($result['encrypted'], $data['keys']['vigenere']);
            break;
        case 'rail':
            $decryptedValue = decryptRailFence($result['encrypted'], $data['keys']['rail']);
            break;
        case 'columnar':
            $decryptedValue = decryptColumnarTransposition($result['encrypted'], $data['keys']['columnar']);
            break;
        case 'hill':
            $decryptedValue = decryptHill($result['encrypted'], $data['keys']['hill']);
            break;
        default:
            $decryptedValue = $result['encrypted'];
    }
    
    $decryptedResults[] = [
        'field' => $result['field'],
        'encrypted' => $result['encrypted'],
        'decrypted' => $decryptedValue,
        'cipher' => $result['cipher'],
        'key' => $result['key']
    ];
}

// Store decrypted results
$_SESSION['decrypted_data'] = $decryptedResults;

// Log to file
$logEntry = "=== MULTI-CIPHER ENCRYPTION LOG ===\n";
$logEntry .= "Timestamp: " . ($data['timestamp'] ?? date('Y-m-d H:i:s')) . "\n\n";

$logEntry .= "ENCRYPTION KEYS:\n";
foreach ($data['keys'] as $cipher => $key) {
    $logEntry .= "  " . strtoupper($cipher) . ": $key\n";
}

$logEntry .= "\nENCRYPTED DATA:\n";
foreach ($data['results'] as $result) {
    $logEntry .= "  " . strtoupper($result['field']) . " (" . $result['cipher'] . "): " . $result['encrypted'] . "\n";
}

$logEntry .= "\nDECRYPTED DATA:\n";
foreach ($decryptedResults as $result) {
    $logEntry .= "  " . strtoupper($result['field']) . ": " . $result['decrypted'] . "\n";
}

$logEntry .= str_repeat('=', 50) . "\n\n";

file_put_contents('encryption_log.txt', $logEntry, FILE_APPEND);

// Send success response
echo json_encode([
    'success' => true,
    'message' => 'Data received and processed successfully',
    'encrypted_data' => $data['results'],
    'decrypted_data' => $decryptedResults,
    'keys_used' => $data['keys'],
    'timestamp' => date('Y-m-d H:i:s'),
    'log_file' => 'encryption_log.txt',
    'session_id' => session_id()
]);
?>