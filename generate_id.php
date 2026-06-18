<?php
require_once 'db.php';

function generateUniqueUserId($conn, $section, $designation, $officeSuffix = 'ukitps') {
    // Sanitize and abbreviate inputs
    $sectionCode = strtolower(substr(preg_replace('/[^a-zA-Z]/', '', $section), 0, 3));
    $desigCode   = strtolower(substr(preg_replace('/[^a-zA-Z]/', '', $designation), 0, 3));
    $officeCode  = strtolower(preg_replace('/[^a-zA-Z0-9\-]/', '', $officeSuffix));

    if (empty($sectionCode)) $sectionCode = 'sec';
    if (empty($desigCode))   $desigCode   = 'usr';

    $base = $desigCode . '-' . $sectionCode . '-' . $officeCode;
    $candidate = $base;
    $counter = 1;

    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param('s', $candidate);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 0) {
            $stmt->close();
            return $candidate;
        }
        $stmt->close();
        $candidate = $base . $counter;
        $counter++;
    }
}
?>