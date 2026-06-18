<?php
header('Content-Type: application/json');

// Prevent any stray PHP warnings/notices from corrupting the JSON output
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Invalid request.']); exit;
}

$rawInput = file_get_contents('php://input');
$input    = json_decode($rawInput, true);

if (!$input || empty($input['updates'])) {
    echo json_encode(['error' => 'No user data received.']); exit;
}

$updates = $input['updates'];
$saved   = 0;
$errors  = [];

foreach ($updates as $i => $u) {
    $userNum      = $i + 1;
    $userId       = trim($u['login_id']    ?? '');
    $section      = trim($u['section']     ?? '');
    $employeeName = trim($u['full_name']   ?? '');
    $designation  = trim($u['designation'] ?? '');
    $mobileNo     = trim($u['phone']       ?? '');
    $emailId      = trim($u['email']       ?? '');
    $dob          = trim($u['dob']         ?? '');
    $officeName   = trim($u['office_name'] ?? '');

    if (empty($userId)) {
        $errors[] = 'User ' . $userNum . ' (' . ($employeeName ?: 'Unnamed') . '): Login ID is required to locate the record to update.';
        continue;
    }

    // The user MUST already exist — this is an update, not an insert.
    $stmt = $conn->prepare("SELECT id FROM users WHERE user_id = ? LIMIT 1");
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows === 0) {
        $errors[] = 'User ' . $userNum . ' (' . ($employeeName ?: 'Unnamed') . '): No existing record found for Login ID "' . $userId . '". Update skipped (not found).';
        $stmt->close();
        continue;
    }
    $stmt->close();

    // Build the SET clause dynamically, skipping blank / placeholder
    // values so we never overwrite good existing data with nothing.
    $columnValues = [
        'office_name'         => $officeName,
        'section'             => $section,
        'employee_name'       => $employeeName,
        'designation_english' => $designation,
        'mobile_no'           => $mobileNo,
        'email_id'            => $emailId,
        'dob'                 => $dob,
    ];

    $setParts = [];
    $params   = [];
    $types    = '';

    foreach ($columnValues as $col => $val) {
        if ($val === '' || $val === '—') continue;
        $setParts[] = "$col = ?";
        $params[]   = $val;
        $types     .= 's';
    }

    if (empty($setParts)) {
        $errors[] = 'User ' . $userNum . ' (' . $userId . '): Nothing to update — no changed values provided.';
        continue;
    }

    $sql = "UPDATE users SET " . implode(', ', $setParts) . " WHERE user_id = ?";
    $params[] = $userId;
    $types   .= 's';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
        $saved++;
    } else {
        $errors[] = 'User ' . $userNum . ' (' . $userId . '): DB error — ' . $stmt->error;
    }
    $stmt->close();
}

$conn->close();

if ($saved === 0 && !empty($errors)) {
    echo json_encode(['error' => implode(' | ', $errors)]);
} else {
    $msg = $saved . ' user record(s) updated successfully!';
    if (!empty($errors)) $msg .= ' Skipped: ' . implode('; ', $errors);
    echo json_encode(['success' => true, 'saved' => $saved, 'message' => $msg]);
}
?>