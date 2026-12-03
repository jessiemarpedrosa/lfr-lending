<?php
/**
 * API Endpoint: One-time setup action for the "loan fully paid" SMS trigger.
 * Marks every loan that is ALREADY paid/closed as of right now as BASELINE_SKIPPED,
 * so the historical backlog is never notified. Safe to re-run.
 */

ob_start();

try {
    require_once(__DIR__ . '/../../../../../wp-load.php');
    include __DIR__ . '/../db-config.php';
    include __DIR__ . '/../semaphore-sms.php';
    include __DIR__ . '/../loan-paid-sms.php';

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

lfr_ensure_sms_logs_table($conn);

$baselined = lfr_baseline_existing_paid_loans($conn);

echo json_encode(array(
    "statusCode" => 200,
    "baselined" => $baselined
));

mysqli_close($conn);
