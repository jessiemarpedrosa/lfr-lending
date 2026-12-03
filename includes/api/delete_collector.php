<?php
/**
 * API Endpoint: Delete a Collector
 * Blocked while any lfr_loans row still references this collector's name -
 * loan/transaction history must never be silently orphaned. Mark the collector
 * "Resigned" instead if they still have linked loans.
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

if ($collector_id <= 0) {
    echo json_encode(array("statusCode" => 201, "error" => "Invalid collector."));
    exit;
}

$row = mysqli_query($conn, "SELECT full_name FROM lfr_collectors WHERE id = $collector_id");
if (!$row || mysqli_num_rows($row) == 0) {
    echo json_encode(array("statusCode" => 201, "error" => "Collector not found."));
    exit;
}
$full_name = mysqli_fetch_assoc($row)['full_name'];
$escaped_name = mysqli_real_escape_string($conn, $full_name);

$loan_count_res = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM lfr_loans WHERE account = '$escaped_name'");
$loan_count = $loan_count_res ? (int) mysqli_fetch_assoc($loan_count_res)['cnt'] : 0;

if ($loan_count > 0) {
    echo json_encode(array(
        "statusCode" => 201,
        "error" => "Cannot delete '$full_name' - still linked to $loan_count loan record(s). Mark them as Resigned instead, or reassign those loans first."
    ));
    exit;
}

if (mysqli_query($conn, "DELETE FROM lfr_collectors WHERE id = $collector_id")) {
    // Clean up any dangling succession pointer left on other collectors
    mysqli_query($conn, "UPDATE lfr_collectors SET replaces_collector_id = NULL WHERE replaces_collector_id = $collector_id");

    echo json_encode(array(
        "statusCode" => 200,
        "message" => "Collector '$full_name' deleted successfully."
    ));
} else {
    $error_msg = mysqli_error($conn);
    error_log("Delete collector error: " . $error_msg);
    echo json_encode(array("statusCode" => 201, "error" => "Database delete failed: " . $error_msg));
}

mysqli_close($conn);
