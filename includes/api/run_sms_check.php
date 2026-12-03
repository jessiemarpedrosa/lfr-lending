<?php
/**
 * API Endpoint: Manually run the "loan fully paid" SMS check (prototype tool).
 * Runs the same logic as the daily cron, on demand, so results can be reviewed
 * immediately. Respects SEMAPHORE_LIVE_MODE - dry-run unless explicitly enabled.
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

$outcome = lfr_process_paid_loan_notifications($conn);

echo json_encode(array(
    "statusCode" => 200,
    "live_mode" => defined('SEMAPHORE_LIVE_MODE') && SEMAPHORE_LIVE_MODE === true,
    "processed" => count($outcome['results']),
    "results" => $outcome['results'],
    "debug" => $outcome['debug']
));

mysqli_close($conn);
