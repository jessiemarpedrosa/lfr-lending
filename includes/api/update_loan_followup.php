<?php
/**
 * API Endpoint: Update Loan Follow-up Details
 * Updates memo, promise to pay date, follow-up call date, and needs_follow_up status for a loan.
 */

// Start output buffering to catch any unwanted output
ob_start();

try {
    // Load WordPress to access DB constants
    require_once(__DIR__ . '/../../../../../wp-load.php');
    include __DIR__ . '/../db-config.php';

    // Clear buffer and set JSON header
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

// Ensure required columns exist
$check_col = mysqli_query($conn, "SHOW COLUMNS FROM lfr_loans LIKE 'needs_follow_up'");
if ($check_col && mysqli_num_rows($check_col) == 0) {
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN needs_follow_up VARCHAR(10) NOT NULL DEFAULT 'YES'");
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN promise_to_pay_date DATE DEFAULT NULL");
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN follow_up_date DATE DEFAULT NULL");
}

$loan_id = isset($_POST['loan_id']) ? intval($_POST['loan_id']) : 0;
$loan_no = isset($_POST['loan_no']) ? mysqli_real_escape_string($conn, trim($_POST['loan_no'])) : '';
$needs_follow_up = isset($_POST['needs_follow_up']) ? mysqli_real_escape_string($conn, trim($_POST['needs_follow_up'])) : 'YES';
if (!in_array($needs_follow_up, ['YES', 'NO'])) {
    $needs_follow_up = 'YES';
}

$memo = isset($_POST['memo']) ? mysqli_real_escape_string($conn, trim($_POST['memo'])) : '';

$promise_to_pay_date = isset($_POST['promise_to_pay_date']) && !empty($_POST['promise_to_pay_date']) 
    ? "'" . mysqli_real_escape_string($conn, trim($_POST['promise_to_pay_date'])) . "'" 
    : "NULL";

$follow_up_date = isset($_POST['follow_up_date']) && !empty($_POST['follow_up_date']) 
    ? "'" . mysqli_real_escape_string($conn, trim($_POST['follow_up_date'])) . "'" 
    : "NULL";

if ($loan_id <= 0 && empty($loan_no)) {
    echo json_encode(array("statusCode" => 201, "error" => "Invalid Loan identifier provided."));
    exit;
}

$where_clause = $loan_id > 0 ? "id = $loan_id" : "loan_no = '$loan_no'";

$sql = "UPDATE lfr_loans SET 
    needs_follow_up = '$needs_follow_up',
    promise_to_pay_date = $promise_to_pay_date,
    follow_up_date = $follow_up_date,
    memo = '$memo'
WHERE $where_clause";

if (mysqli_query($conn, $sql)) {
    echo json_encode(array(
        "statusCode" => 200,
        "message" => "Loan follow-up details updated successfully!",
        "loan_id" => $loan_id,
        "loan_no" => $loan_no,
        "needs_follow_up" => $needs_follow_up,
        "promise_to_pay_date" => ($promise_to_pay_date === "NULL" ? "" : trim($_POST['promise_to_pay_date'])),
        "follow_up_date" => ($follow_up_date === "NULL" ? "" : trim($_POST['follow_up_date'])),
        "memo" => stripslashes($memo)
    ));
} else {
    $error_msg = mysqli_error($conn);
    error_log("Update loan follow-up error: " . $error_msg);
    echo json_encode(array("statusCode" => 201, "error" => "Database update failed: " . $error_msg));
}

mysqli_close($conn);
?>

