<?php
/**
 * Ensures the lfr_collectors table (and supporting indexes on lfr_loans/lfr_transactions)
 * exist, and seeds it from the distinct collector names already used in lfr_loans.
 * Self-installing, same pattern as the inline SHOW COLUMNS checks elsewhere in this theme -
 * no WP-CLI/migration runner needed, works on plain shared hosting.
 */
function lfr_ensure_collectors_table($conn) {
    $check_table = mysqli_query($conn, "SHOW TABLES LIKE 'lfr_collectors'");
    if ($check_table && mysqli_num_rows($check_table) == 0) {
        mysqli_query($conn, "CREATE TABLE lfr_collectors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(150) NOT NULL,
            nickname VARCHAR(100) DEFAULT NULL,
            birthday DATE DEFAULT NULL,
            contact_number VARCHAR(50) DEFAULT NULL,
            email VARCHAR(150) DEFAULT NULL,
            address VARCHAR(255) DEFAULT NULL,
            date_hired DATE DEFAULT NULL,
            date_resigned DATE DEFAULT NULL,
            employment_status VARCHAR(20) NOT NULL DEFAULT 'Active',
            photo_url VARCHAR(255) DEFAULT NULL,
            emergency_contact_name VARCHAR(150) DEFAULT NULL,
            emergency_contact_number VARCHAR(50) DEFAULT NULL,
            bio TEXT,
            notes TEXT,
            replaces_collector_id INT DEFAULT NULL,
            previous_name VARCHAR(150) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_full_name (full_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // One-time seed from existing collector names already in use on loans
        mysqli_query($conn, "INSERT IGNORE INTO lfr_collectors (full_name)
            SELECT DISTINCT account FROM lfr_loans WHERE account IS NOT NULL AND account != ''");
    } else {
        // Table already existed from an earlier version - add previous_name if missing
        $check_col = mysqli_query($conn, "SHOW COLUMNS FROM lfr_collectors LIKE 'previous_name'");
        if ($check_col && mysqli_num_rows($check_col) == 0) {
            mysqli_query($conn, "ALTER TABLE lfr_collectors ADD COLUMN previous_name VARCHAR(150) DEFAULT NULL");
        }
    }

    lfr_ensure_account_index($conn, 'lfr_loans');
    lfr_ensure_account_index($conn, 'lfr_transactions');
}

/**
 * Defensively adds an index on the `account` column if the table has one and isn't indexed yet.
 * Both lfr_loans and lfr_transactions are already filtered/joined on account everywhere.
 */
function lfr_ensure_account_index($conn, $table) {
    $check_col = mysqli_query($conn, "SHOW COLUMNS FROM $table LIKE 'account'");
    if (!$check_col || mysqli_num_rows($check_col) == 0) {
        return; // Table has no account column, nothing to index
    }

    $check_index = mysqli_query($conn, "SHOW INDEX FROM $table WHERE Key_name = 'idx_account'");
    if ($check_index && mysqli_num_rows($check_index) == 0) {
        mysqli_query($conn, "ALTER TABLE $table ADD INDEX idx_account (account)");
    }
}
