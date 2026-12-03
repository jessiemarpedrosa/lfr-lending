<?php
/**
 * API Endpoint: Add or Update a Collector
 * On rename, cascades the new name into lfr_loans.account and lfr_transactions.account
 * so every existing report page keeps working without changes.
 */

ob_start();

try {
    require_once(__DIR__ . '/../../../../../wp-load.php');
    include __DIR__ . '/../db-config.php';
    include __DIR__ . '/../collector-schema.php';

    ob_end_clean();
    header('Content-Type: application/json');
} catch (Exception $e) {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(array("statusCode" => 201, "error" => "Initialization error: " . $e->getMessage()));
    exit;
}

if (!$conn) {
    echo json_encode(array("statusCode" => 201, "error" => "Database connection failed"));
    exit;
}

lfr_ensure_collectors_table($conn);

$collector_id = isset($_POST['collector_id']) ? intval($_POST['collector_id']) : 0;
$full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';

if ($full_name === '') {
    echo json_encode(array("statusCode" => 201, "error" => "Full Name is required."));
    exit;
}

$nickname = mysqli_real_escape_string($conn, trim($_POST['nickname'] ?? ''));
$birthday = !empty($_POST['birthday']) ? "'" . mysqli_real_escape_string($conn, trim($_POST['birthday'])) . "'" : "NULL";
$contact_number = mysqli_real_escape_string($conn, trim($_POST['contact_number'] ?? ''));
$email = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
$address = mysqli_real_escape_string($conn, trim($_POST['address'] ?? ''));
$date_hired = !empty($_POST['date_hired']) ? "'" . mysqli_real_escape_string($conn, trim($_POST['date_hired'])) . "'" : "NULL";
$date_resigned = !empty($_POST['date_resigned']) ? "'" . mysqli_real_escape_string($conn, trim($_POST['date_resigned'])) . "'" : "NULL";

$employment_status = isset($_POST['employment_status']) ? trim($_POST['employment_status']) : 'Active';
if (!in_array($employment_status, ['Active', 'On Leave', 'Resigned'])) {
    $employment_status = 'Active';
}

$photo_url = mysqli_real_escape_string($conn, trim($_POST['photo_url'] ?? ''));
$emergency_contact_name = mysqli_real_escape_string($conn, trim($_POST['emergency_contact_name'] ?? ''));
$emergency_contact_number = mysqli_real_escape_string($conn, trim($_POST['emergency_contact_number'] ?? ''));
$bio = mysqli_real_escape_string($conn, trim($_POST['bio'] ?? ''));
$notes = mysqli_real_escape_string($conn, trim($_POST['notes'] ?? ''));

$replaces_collector_id = isset($_POST['replaces_collector_id']) ? intval($_POST['replaces_collector_id']) : 0;
if ($replaces_collector_id > 0 && $replaces_collector_id === $collector_id) {
    echo json_encode(array("statusCode" => 201, "error" => "A collector cannot replace themselves."));
    exit;
}
$replaces_sql = $replaces_collector_id > 0 ? $replaces_collector_id : "NULL";

// Enforce unique full_name (excluding this collector's own row when editing)
$escaped_name = mysqli_real_escape_string($conn, $full_name);
$dupe_check = mysqli_query($conn, "SELECT id FROM lfr_collectors WHERE full_name = '$escaped_name' AND id != $collector_id");
if ($dupe_check && mysqli_num_rows($dupe_check) > 0) {
    echo json_encode(array("statusCode" => 201, "error" => "Another collector already uses the name '$full_name'."));
    exit;
}

$loans_updated = 0;
$transactions_updated = 0;

if ($collector_id > 0) {
    // ---- Update existing collector ----
    $old_row = mysqli_query($conn, "SELECT full_name FROM lfr_collectors WHERE id = $collector_id");
    if (!$old_row || mysqli_num_rows($old_row) == 0) {
        echo json_encode(array("statusCode" => 201, "error" => "Collector not found."));
        exit;
    }
    $old_name = mysqli_fetch_assoc($old_row)['full_name'];
    $name_changed = ($old_name !== $full_name);

    mysqli_begin_transaction($conn);

    // On rename, remember the immediately-preceding name for traceability
    $previous_name_clause = '';
    if ($name_changed) {
        $escaped_prev_name = mysqli_real_escape_string($conn, $old_name);
        $previous_name_clause = ", previous_name = '$escaped_prev_name'";
    }

    $sql_update = "UPDATE lfr_collectors SET
        full_name = '$escaped_name',
        nickname = '$nickname',
        birthday = $birthday,
        contact_number = '$contact_number',
        email = '$email',
        address = '$address',
        date_hired = $date_hired,
        date_resigned = $date_resigned,
        employment_status = '$employment_status',
        photo_url = '$photo_url',
        emergency_contact_name = '$emergency_contact_name',
        emergency_contact_number = '$emergency_contact_number',
        bio = '$bio',
        notes = '$notes',
        replaces_collector_id = $replaces_sql
        $previous_name_clause
    WHERE id = $collector_id";

    if (!mysqli_query($conn, $sql_update)) {
        $error_msg = mysqli_error($conn);
        mysqli_rollback($conn);
        error_log("Save collector error (update): " . $error_msg);
        echo json_encode(array("statusCode" => 201, "error" => "Database update failed: " . $error_msg));
        exit;
    }

    if ($name_changed) {
        $escaped_old_name = mysqli_real_escape_string($conn, $old_name);

        if (!mysqli_query($conn, "UPDATE lfr_loans SET account = '$escaped_name' WHERE account = '$escaped_old_name'")) {
            $error_msg = mysqli_error($conn);
            mysqli_rollback($conn);
            error_log("Save collector error (loans cascade): " . $error_msg);
            echo json_encode(array("statusCode" => 201, "error" => "Failed to update linked loans: " . $error_msg));
            exit;
        }
        $loans_updated = mysqli_affected_rows($conn);

        if (!mysqli_query($conn, "UPDATE lfr_transactions SET account = '$escaped_name' WHERE account = '$escaped_old_name'")) {
            $error_msg = mysqli_error($conn);
            mysqli_rollback($conn);
            error_log("Save collector error (transactions cascade): " . $error_msg);
            echo json_encode(array("statusCode" => 201, "error" => "Failed to update linked transactions: " . $error_msg));
            exit;
        }
        $transactions_updated = mysqli_affected_rows($conn);
    }

    mysqli_commit($conn);

    echo json_encode(array(
        "statusCode" => 200,
        "message" => $name_changed
            ? "Collector renamed. Updated $loans_updated loan(s) and $transactions_updated transaction(s)."
            : "Collector updated successfully!",
        "collector_id" => $collector_id,
        "loans_updated" => $loans_updated,
        "transactions_updated" => $transactions_updated
    ));
} else {
    // ---- Insert new collector ----
    $sql_insert = "INSERT INTO lfr_collectors (
        full_name, nickname, birthday, contact_number, email, address,
        date_hired, date_resigned, employment_status, photo_url,
        emergency_contact_name, emergency_contact_number, bio, notes, replaces_collector_id
    ) VALUES (
        '$escaped_name', '$nickname', $birthday, '$contact_number', '$email', '$address',
        $date_hired, $date_resigned, '$employment_status', '$photo_url',
        '$emergency_contact_name', '$emergency_contact_number', '$bio', '$notes', $replaces_sql
    )";

    if (mysqli_query($conn, $sql_insert)) {
        echo json_encode(array(
            "statusCode" => 200,
            "message" => "Collector added successfully!",
            "collector_id" => mysqli_insert_id($conn)
        ));
    } else {
        $error_msg = mysqli_error($conn);
        error_log("Save collector error (insert): " . $error_msg);
        echo json_encode(array("statusCode" => 201, "error" => "Database insert failed: " . $error_msg));
    }
}

mysqli_close($conn);
