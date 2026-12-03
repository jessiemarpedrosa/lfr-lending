<?php
/**
 * Template Name: Delinquent Customer Reports
 * Template Post Type: page, post
 */

get_header(); 
?>

<main id="primary" class="site-main delinquent-reports-page" role="main">

	<div id="lfrReportLoadingOverlay" class="lfrReportLoadingOverlay">
		<div class="lfrReportLoadingBox">
			<i class="fa fa-spinner fa-spin lfrReportLoadingIcon"></i>
			<p>Loading delinquent customer reports, please wait&hellip;</p>
		</div>
	</div>
	<style>
	.lfrReportLoadingOverlay {
		position: fixed;
		top: 0; left: 0; right: 0; bottom: 0;
		background: rgba(255, 255, 255, 0.94);
		z-index: 99999;
		display: flex;
		align-items: center;
		justify-content: center;
	}
	.lfrReportLoadingBox { text-align: center; }
	.lfrReportLoadingIcon { font-size: 42px; color: #0d6efd; }
	.lfrReportLoadingBox p { margin-top: 14px; font-weight: 600; color: #333; }
	</style>
	<?php
	// Flush the overlay to the browser now, before the slow report queries below run,
	// so the user sees a loading state instead of a blank tab while PHP blocks on the DB.
	if ( function_exists( 'ob_flush' ) ) { @ob_flush(); }
	@flush();
	?>

	<?php
	while ( have_posts() ) :
		the_post();
		
		if ( is_single() ) {
			get_template_part( 'template-parts/content', get_post_type() );
		} else {
			get_template_part( 'template-parts/content', 'page' );
		}

	endwhile; // End of the loop.
	?>

<?php
/*
**  DB CONFIG 
*/
include __DIR__ . '/../includes/db-config.php';

// Ensure required columns exist in lfr_loans
$check_col = mysqli_query($conn, "SHOW COLUMNS FROM lfr_loans LIKE 'needs_follow_up'");
if ($check_col && mysqli_num_rows($check_col) == 0) {
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN needs_follow_up VARCHAR(10) NOT NULL DEFAULT 'YES'");
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN promise_to_pay_date DATE DEFAULT NULL");
    mysqli_query($conn, "ALTER TABLE lfr_loans ADD COLUMN follow_up_date DATE DEFAULT NULL");
}

// Get filter and pagination values from GET/POST
$sel_account = isset($_REQUEST['account']) ? trim($_REQUEST['account']) : '';
$min_days = isset($_REQUEST['min_days']) && $_REQUEST['min_days'] !== '' ? intval($_REQUEST['min_days']) : 3;
$as_of_date = isset($_REQUEST['as_of_date']) && !empty($_REQUEST['as_of_date']) ? trim($_REQUEST['as_of_date']) : date('Y-m-d');
$search_loan = isset($_REQUEST['loan_no']) ? trim($_REQUEST['loan_no']) : '';
$search_cust = isset($_REQUEST['cust_no']) ? trim($_REQUEST['cust_no']) : '';
$search_name = isset($_REQUEST['cust_name']) ? trim($_REQUEST['cust_name']) : '';

// Pagination controls
$per_page = isset($_REQUEST['per_page']) && intval($_REQUEST['per_page']) > 0 ? intval($_REQUEST['per_page']) : 50;
$current_page = isset($_REQUEST['paged']) && intval($_REQUEST['paged']) > 0 ? intval($_REQUEST['paged']) : 1;

// Query Distinct Active Accounts for filter dropdown
$sql_get_accounts = "SELECT DISTINCT account FROM lfr_loans WHERE `status` = 'Active' AND account != '' ORDER BY account ASC";
$res_accounts = mysqli_query($conn, $sql_get_accounts);
?>

<div class="delinquentReportsHeader mb-4">
    <div class="row align-items-center">
        <div class="col-md-7">
            <h2 class="mb-1">Delinquent Customer Reports & Follow-ups</h2>
            <p class="text-muted mb-0">Track consecutive unpaid days, manage follow-up calls, promise to pay dates, and demand letter statuses.</p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0">
            <button class="btn btn-outline-primary px-3 me-2" onclick="window.print()" type="button">
                <i class="fa fa-print me-1"></i> Print Page
            </button>
            <a href="<?php echo get_permalink(); ?>" class="btn btn-outline-secondary px-3">
                <i class="fa fa-refresh me-1"></i> Refresh
            </a>
        </div>
    </div>
</div>

<!-- FILTER BAR -->
<div class="filterActionsCard mb-4 p-3 bg-light rounded border shadow-sm">
    <form class="row g-2 align-items-end" action="<?php echo esc_url(get_permalink()); ?>" method="GET">
        
        <div class="col-lg-3 col-md-4 col-sm-6">
            <label class="form-label fw-bold small mb-1">Account / Collector:</label>
            <select class="form-select form-select-sm" name="account">
                <option value="">All Collectors / Accounts</option>
                <?php 
                if ($res_accounts) {
                    while($acc_row = mysqli_fetch_array($res_accounts)){
                        $selected = ($sel_account === $acc_row['account']) ? 'selected' : '';
                        echo "<option value='" . esc_attr($acc_row['account']) . "' $selected>" . esc_html($acc_row['account']) . "</option>"; 
                    }
                }
                ?>
            </select>
        </div>

        <div class="col-lg-2 col-md-3 col-sm-6">
            <label class="form-label fw-bold small mb-1">Consecutive Unpaid:</label>
            <select class="form-select form-select-sm" name="min_days">
                <option value="3" <?php echo ($min_days === 3) ? 'selected' : ''; ?>>3+ Days (Default)</option>
                <option value="5" <?php echo ($min_days === 5) ? 'selected' : ''; ?>>5+ Days</option>
                <option value="10" <?php echo ($min_days === 10) ? 'selected' : ''; ?>>10+ Days</option>
                <option value="1" <?php echo ($min_days === 1) ? 'selected' : ''; ?>>All Active (1+ Day)</option>
            </select>
        </div>

        <div class="col-lg-2 col-md-3 col-sm-6">
            <label class="form-label fw-bold small mb-1">As-Of Date:</label>
            <input type="date" class="form-control form-control-sm" name="as_of_date" value="<?php echo esc_attr($as_of_date); ?>" title="Date to evaluate delinquency against">
        </div>

        <div class="col-lg-2 col-md-2 col-sm-6">
            <label class="form-label fw-bold small mb-1">Show Per Page:</label>
            <select class="form-select form-select-sm" name="per_page">
                <option value="50" <?php echo ($per_page === 50) ? 'selected' : ''; ?>>50 Accounts (Default)</option>
                <option value="25" <?php echo ($per_page === 25) ? 'selected' : ''; ?>>25 Accounts</option>
                <option value="100" <?php echo ($per_page === 100) ? 'selected' : ''; ?>>100 Accounts</option>
                <option value="200" <?php echo ($per_page === 200) ? 'selected' : ''; ?>>200 Accounts</option>
            </select>
        </div>

        <div class="col-lg-1 col-md-2 col-sm-4">
            <label class="form-label fw-bold small mb-1">Loan #:</label>
            <input type="text" class="form-control form-control-sm" placeholder="L1234" name="loan_no" value="<?php echo esc_attr($search_loan); ?>">
        </div>

        <div class="col-lg-1 col-md-2 col-sm-4">
            <label class="form-label fw-bold small mb-1">Cust #:</label>
            <input type="text" class="form-control form-control-sm" placeholder="C1234" name="cust_no" value="<?php echo esc_attr($search_cust); ?>">
        </div>

        <div class="col-lg-1 col-md-2 col-sm-4">
            <label class="form-label fw-bold small mb-1">Name:</label>
            <input type="text" class="form-control form-control-sm" placeholder="Name" name="cust_name" value="<?php echo esc_attr($search_name); ?>">
        </div>

        <div class="col-12 mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-success btn-sm px-4">
                <i class="fa fa-filter me-1"></i> Apply Filter
            </button>
            <a href="<?php echo esc_url(get_permalink()); ?>" class="btn btn-secondary btn-sm px-3">Reset to Today</a>
        </div>
    </form>
</div>

<?php
/**
 * HELPER: Calculate Consecutive Unpaid Collection Days (Excluding Sundays)
 */
function calculate_consecutive_unpaid_days($last_payment_date, $as_of_date = null) {
    if (empty($last_payment_date) || $last_payment_date === '0000-00-00') {
        return 0;
    }

    $last_date = new DateTime($last_payment_date);
    $target_date = !empty($as_of_date) ? new DateTime($as_of_date) : new DateTime('today');

    if ($last_date >= $target_date) {
        return 0; // Paid on or after target date
    }

    // Interval: from day after last payment to target date
    $start_date = clone $last_date;
    $start_date->modify('+1 day');

    $end_date = clone $target_date;
    $end_date->modify('+1 day'); // inclusive

    $interval = DateInterval::createFromDateString('1 day');
    $period = new DatePeriod($start_date, $interval, $end_date);

    $unpaid_days_count = 0;
    foreach ($period as $d) {
        if ($d->format('l') !== 'Sunday') {
            $unpaid_days_count++;
        }
    }

    return $unpaid_days_count;
}

// -------------------------------------------------------------
// STEP 1: Query Latest Transaction Date Per Active Loan
// -------------------------------------------------------------
$latest_payments = [];
$account_filter_sub = !empty($sel_account) ? "AND l.account = '" . mysqli_real_escape_string($conn, $sel_account) . "'" : "";
$sql_latest_pmts = "SELECT t.loan_no, MAX(t.transaction_date) AS last_pmt_date 
                    FROM lfr_transactions t 
                    INNER JOIN lfr_loans l ON l.loan_no = t.loan_no 
                    WHERE l.status = 'Active' $account_filter_sub AND (t.amt_received > 0 OR t.paid = 'TRUE')
                    GROUP BY t.loan_no";
if ($res_pmts = mysqli_query($conn, $sql_latest_pmts)) {
    while ($pmt = mysqli_fetch_assoc($res_pmts)) {
        $latest_payments[$pmt['loan_no']] = $pmt['last_pmt_date'];
    }
    mysqli_free_result($res_pmts);
}

// -------------------------------------------------------------
// STEP 2: Query All Active Loans with Customer Info
// -------------------------------------------------------------
$where_clauses = ["loans.status = 'Active'", "loans.balance > 0"];

if (!empty($sel_account)) {
    $where_clauses[] = "loans.account = '" . mysqli_real_escape_string($conn, $sel_account) . "'";
}
if (!empty($search_loan)) {
    $where_clauses[] = "loans.loan_no LIKE '%" . mysqli_real_escape_string($conn, $search_loan) . "%'";
}
if (!empty($search_cust)) {
    $where_clauses[] = "loans.cust_no LIKE '%" . mysqli_real_escape_string($conn, $search_cust) . "%'";
}
if (!empty($search_name)) {
    $escaped_name = mysqli_real_escape_string($conn, $search_name);
    $where_clauses[] = "(cust.fname LIKE '%$escaped_name%' OR cust.lname LIKE '%$escaped_name%' OR cust.bname LIKE '%$escaped_name%')";
}

$where_sql = implode(' AND ', $where_clauses);

$sql_loans = "SELECT 
    loans.id AS loan_id,
    loans.loan_no,
    loans.cust_no,
    loans.account,
    loans.route_no,
    loans.loan_date,
    loans.dailyrate,
    loans.totalloanamt,
    loans.balance,
    loans.status,
    loans.memo,
    loans.needs_follow_up,
    loans.promise_to_pay_date,
    loans.follow_up_date,
    loans.tracked_dl1,
    loans.tracked_dl2,
    cust.fname,
    cust.lname,
    cust.bname,
    cust.wcell,
    cust.waddress1
FROM lfr_loans loans
LEFT JOIN lfr_customers cust ON cust.custnum = loans.cust_no
WHERE $where_sql
ORDER BY loans.route_no ASC, loans.loan_date DESC";

$all_loans = [];
$urgent_followups = [];
$today_str = !empty($as_of_date) ? $as_of_date : date('Y-m-d');
$tomorrow_str = date('Y-m-d', strtotime($today_str . ' +1 day'));

if ($result_loans = mysqli_query($conn, $sql_loans)) {
    while ($row = mysqli_fetch_assoc($result_loans)) {
        $loan_no = $row['loan_no'];
        $last_pmt = isset($latest_payments[$loan_no]) && !empty($latest_payments[$loan_no]) 
            ? $latest_payments[$loan_no] 
            : $row['loan_date'];

        $row['last_payment_date'] = $last_pmt;
        $row['consecutive_unpaid_days'] = calculate_consecutive_unpaid_days($last_pmt, $as_of_date);

        // Check if urgent follow-up applies
        $f_date = $row['follow_up_date'];
        $needs_f = strtoupper(trim($row['needs_follow_up'] ?? 'YES'));
        
        if ($needs_f === 'YES' && !empty($f_date) && $f_date !== '0000-00-00') {
            if ($f_date <= $tomorrow_str) {
                $urgent_followups[] = $row;
            }
        }

        // Check if matches consecutive unpaid days filter
        if ($row['consecutive_unpaid_days'] >= $min_days) {
            $all_loans[] = $row;
        }
    }
    mysqli_free_result($result_loans);
}

// -------------------------------------------------------------
// STEP 3: Apply Pagination Slicing for Main Report Table
// -------------------------------------------------------------
$total_matching_loans = count($all_loans);
$total_pages = max(1, ceil($total_matching_loans / $per_page));

if ($current_page > $total_pages) {
    $current_page = $total_pages;
}

$offset = ($current_page - 1) * $per_page;
$paged_loans = array_slice($all_loans, $offset, $per_page);

$from_record = $total_matching_loans > 0 ? $offset + 1 : 0;
$to_record = min($offset + $per_page, $total_matching_loans);

// Helper function to build pagination URLs preserving all GET query parameters
function lfr_get_pagination_url($page_num) {
    $params = $_GET;
    $params['paged'] = $page_num;
    return '?' . http_build_query($params);
}
?>

<!-- ------------------------------------------------------------- -->
<!-- TABLE 1: URGENT FOLLOW-UPS TABLE (TOP ALERT SECTION)            -->
<!-- ------------------------------------------------------------- -->
<div class="urgentFollowUpSection mb-5">
    <div class="urgent-followup-card p-3 rounded">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="m-0 text-orange-dark d-flex align-items-center gap-2">
                <span class="urgent-badge-icon">⚠️</span> 
                <strong>To Follow-up (Due Today / Upcoming)</strong>
                <span class="badge bg-warning text-dark ms-2"><?php echo count($urgent_followups); ?> Urgent</span>
            </h4>
            <span class="small text-muted">Accounts where Follow-up Call Date is today, tomorrow, or overdue.</span>
        </div>

        <?php if (!empty($urgent_followups)): ?>
            <div class="table-responsive bg-white rounded border border-warning shadow-sm">
                <table class="table table-hover table-sm align-middle mb-0 urgent-table">
                    <thead class="table-warning text-dark small">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th style="width: 90px;">Cust #</th>
                            <th style="width: 95px;">Loan #</th>
                            <th>Customer Name</th>
                            <th style="width: 130px;">Phone No.</th>
                            <th style="width: 100px;">Balance</th>
                            <th style="width: 110px;">Unpaid Days</th>
                            <th style="width: 140px;">Follow-up Call Date</th>
                            <th style="width: 140px;">Promise to Pay</th>
                            <th>Memo / Remarks</th>
                            <th style="width: 110px;">DL Status</th>
                            <th style="width: 95px; text-align: center;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $u_idx = 1;
                        foreach ($urgent_followups as $u_loan): 
                            $is_overdue_call = (!empty($u_loan['follow_up_date']) && $u_loan['follow_up_date'] < $today_str);
                            $is_today_call = (!empty($u_loan['follow_up_date']) && $u_loan['follow_up_date'] === $today_str);
                            $call_badge_class = $is_overdue_call ? 'text-danger fw-bold' : ($is_today_call ? 'text-primary fw-bold' : 'text-dark');
                        ?>
                        <tr class="urgent-row loan-row-<?php echo esc_attr($u_loan['loan_id']); ?>" data-loan-id="<?php echo esc_attr($u_loan['loan_id']); ?>" data-loan-no="<?php echo esc_attr($u_loan['loan_no']); ?>">
                            <td class="text-muted small"><?php echo $u_idx++; ?></td>
                            <td><strong class="text-secondary"><?php echo esc_html($u_loan['cust_no']); ?></strong></td>
                            <td><strong class="text-primary"><?php echo esc_html($u_loan['loan_no']); ?></strong></td>
                            <td>
                                <div class="fw-bold"><?php echo esc_html($u_loan['fname'] . ' ' . $u_loan['lname']); ?></div>
                                <?php if (!empty($u_loan['bname'])): ?>
                                    <small class="text-muted d-block"><?php echo esc_html($u_loan['bname']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($u_loan['wcell'])): ?>
                                    <a href="tel:<?php echo esc_attr($u_loan['wcell']); ?>" class="btn btn-outline-secondary btn-sm py-0 px-1 text-nowrap" title="Click to call">
                                        <i class="fa fa-phone text-success"></i> <?php echo esc_html($u_loan['wcell']); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">No Phone</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-bold text-danger">₱ <?php echo number_format($u_loan['balance'], 2); ?></td>
                            <td>
                                <span class="badge bg-danger">
                                    <?php echo $u_loan['consecutive_unpaid_days']; ?> days
                                </span>
                                <small class="d-block text-muted" style="font-size: 10px;">Last: <?php echo esc_html($u_loan['last_payment_date']); ?></small>
                            </td>
                            <td>
                                <input type="date" class="form-control form-control-sm input-followup-date <?php echo $call_badge_class; ?>" value="<?php echo esc_attr($u_loan['follow_up_date']); ?>">
                                <?php if ($is_overdue_call): ?>
                                    <span class="badge bg-danger text-white mt-1" style="font-size: 9px;">OVERDUE CALL</span>
                                <?php elseif ($is_today_call): ?>
                                    <span class="badge bg-primary text-white mt-1" style="font-size: 9px;">DUE TODAY</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="date" class="form-control form-control-sm input-promise-date" value="<?php echo esc_attr($u_loan['promise_to_pay_date']); ?>">
                            </td>
                            <td>
                                <textarea class="form-control form-control-sm input-memo" rows="1" placeholder="Add follow-up notes..."><?php echo esc_textarea($u_loan['memo']); ?></textarea>
                            </td>
                            <td>
                                <?php
                                $has_dl1 = !empty($u_loan['tracked_dl1']);
                                $has_dl2 = !empty($u_loan['tracked_dl2']);
                                if ($has_dl1 && $has_dl2) {
                                    echo '<span class="badge bg-danger" title="DL1 & DL2 Issued">DL1 & DL2</span>';
                                } elseif ($has_dl1) {
                                    echo '<span class="badge bg-warning text-dark" title="DL1 Issued on ' . date('M d, Y', strtotime($u_loan['tracked_dl1'])) . '">DL1 Served</span>';
                                } elseif ($has_dl2) {
                                    echo '<span class="badge bg-danger" title="DL2 Issued on ' . date('M d, Y', strtotime($u_loan['tracked_dl2'])) . '">DL2 Served</span>';
                                } else {
                                    echo '<span class="badge bg-light text-muted border">None</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-success btn-sm btn_save_followup py-1 px-2 mb-1" title="Save changes">
                                    <i class="fa fa-save"></i> Save
                                </button>
                                <button type="button" class="btn btn-outline-info btn-sm btn_view_payments py-0 px-2" data-loan_no="<?php echo esc_attr($u_loan['loan_no']); ?>" data-cust_name="<?php echo esc_attr($u_loan['fname']); ?>" title="View Payments">
                                    <i class="fa fa-history"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="alert alert-light border border-warning text-dark mb-0 py-2 px-3 small">
                <i class="fa fa-check-circle text-success me-1"></i> Great! There are currently no urgent follow-up calls due today or approaching within 1 day.
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ------------------------------------------------------------- -->
<!-- TABLE 2: MAIN DELINQUENT CUSTOMER REPORT TABLE                  -->
<!-- ------------------------------------------------------------- -->
<div class="mainDelinquentReportSection">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h4 class="mb-0">
            <strong>Delinquent Customer Accounts (<?php echo intval($min_days); ?>+ Days Unpaid)</strong>
            <span class="badge bg-secondary ms-2"><?php echo number_format($total_matching_loans); ?> Accounts Found</span>
        </h4>
        <div class="text-muted small">
            Showing <strong><?php echo $from_record; ?>–<?php echo $to_record; ?></strong> of <strong><?php echo number_format($total_matching_loans); ?></strong> accounts (Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>)
        </div>
    </div>

    <?php if (!empty($paged_loans)): ?>
        <div class="table-responsive bg-white rounded border shadow-sm mb-4">
            <table class="table table-bordered table-striped table-hover align-middle mb-0 delinquent-main-table">
                <thead class="table-dark small">
                    <tr>
                        <th style="width: 40px;">#</th>
                        <th style="width: 85px;">Cust #</th>
                        <th style="width: 90px;">Loan #</th>
                        <th>Customer Name</th>
                        <th style="width: 130px;">Phone No.</th>
                        <th style="width: 120px;">Collector / Route</th>
                        <th style="width: 105px;">Balance</th>
                        <th style="width: 125px;">Unpaid Days</th>
                        <th style="width: 170px;">Needs Follow-up?</th>
                        <th style="width: 135px;">Follow-up Call Date</th>
                        <th style="width: 135px;">Promise to Pay Date</th>
                        <th style="min-width: 160px;">Memo / Remarks</th>
                        <th style="width: 110px;">Demand Letter</th>
                        <th style="width: 100px; text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $row_idx = $offset + 1;
                    foreach ($paged_loans as $loan): 
                        $unpaid = $loan['consecutive_unpaid_days'];
                        $unpaid_badge = 'bg-warning text-dark';
                        if ($unpaid >= 10) {
                            $unpaid_badge = 'bg-danger text-white';
                        } elseif ($unpaid >= 5) {
                            $unpaid_badge = 'bg-orange text-white';
                        }

                        $needs_val = strtoupper(trim($loan['needs_follow_up'] ?? 'YES'));
                    ?>
                    <tr class="loan-row loan-row-<?php echo esc_attr($loan['loan_id']); ?>" data-loan-id="<?php echo esc_attr($loan['loan_id']); ?>" data-loan-no="<?php echo esc_attr($loan['loan_no']); ?>">
                        <td class="text-muted small"><?php echo $row_idx++; ?></td>
                        <td><strong class="text-secondary"><?php echo esc_html($loan['cust_no']); ?></strong></td>
                        <td>
                            <strong class="text-primary"><?php echo esc_html($loan['loan_no']); ?></strong>
                            <small class="d-block text-muted" style="font-size: 10px;">Rate: ₱<?php echo number_format($loan['dailyrate'], 0); ?>/day</small>
                        </td>
                        <td>
                            <div class="fw-bold"><?php echo esc_html($loan['fname'] . ' ' . $loan['lname']); ?></div>
                            <?php if (!empty($loan['bname'])): ?>
                                <small class="text-muted d-block"><?php echo esc_html($loan['bname']); ?></small>
                            <?php endif; ?>
                            <?php if (!empty($loan['waddress1'])): ?>
                                <small class="text-muted d-block text-truncate" style="max-width: 200px;" title="<?php echo esc_attr($loan['waddress1']); ?>">
                                    <?php echo esc_html($loan['waddress1']); ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($loan['wcell'])): ?>
                                <a href="tel:<?php echo esc_attr($loan['wcell']); ?>" class="btn btn-outline-secondary btn-sm py-0 px-1 text-nowrap" title="Click to call">
                                    <i class="fa fa-phone text-success"></i> <?php echo esc_html($loan['wcell']); ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted small">No Phone</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="small fw-bold"><?php echo esc_html($loan['account']); ?></div>
                            <small class="text-muted"><?php echo esc_html($loan['route_no']); ?></small>
                        </td>
                        <td>
                            <strong class="text-danger">₱ <?php echo number_format($loan['balance'], 2); ?></strong>
                            <small class="d-block text-muted" style="font-size: 10px;">Total: ₱<?php echo number_format($loan['totalloanamt'], 0); ?></small>
                        </td>
                        <td>
                            <span class="badge <?php echo $unpaid_badge; ?> px-2 py-1">
                                <?php echo $unpaid; ?> Days
                            </span>
                            <small class="d-block text-muted mt-1" style="font-size: 10px;">
                                Last: <?php echo esc_html($loan['last_payment_date']); ?>
                            </small>
                        </td>
                        <td>
                            <select class="form-select form-select-sm input-needs-followup <?php echo ($needs_val === 'YES') ? 'border-primary fw-bold text-primary' : 'text-muted'; ?>">
                                <option value="YES" <?php echo ($needs_val === 'YES') ? 'selected' : ''; ?>>YES</option>
                                <option value="NO" <?php echo ($needs_val === 'NO') ? 'selected' : ''; ?>>NO</option>
                            </select>
                        </td>
                        <td>
                            <input type="date" class="form-control form-control-sm input-followup-date" value="<?php echo esc_attr($loan['follow_up_date']); ?>">
                        </td>
                        <td>
                            <input type="date" class="form-control form-control-sm input-promise-date" value="<?php echo esc_attr($loan['promise_to_pay_date']); ?>">
                        </td>
                        <td>
                            <textarea class="form-control form-control-sm input-memo" rows="2" placeholder="Call notes, customer response, etc..."><?php echo esc_textarea($loan['memo']); ?></textarea>
                        </td>
                        <td>
                            <?php
                            $has_dl1 = !empty($loan['tracked_dl1']);
                            $has_dl2 = !empty($loan['tracked_dl2']);
                            
                            if ($has_dl1) {
                                echo '<a href="/demand-letter-1/?loan_no=' . urlencode($loan['loan_no']) . '" target="_blank" class="badge bg-warning text-dark text-decoration-none d-block mb-1" title="DL1 issued on ' . date('M d, Y', strtotime($loan['tracked_dl1'])) . '">';
                                echo 'DL1: ' . date('m/d/y', strtotime($loan['tracked_dl1']));
                                echo '</a>';
                            } else {
                                echo '<a href="/demand-letter-1/?loan_no=' . urlencode($loan['loan_no']) . '" target="_blank" class="badge bg-light text-primary border text-decoration-none d-block mb-1">+ Issue DL1</a>';
                            }

                            if ($has_dl2) {
                                echo '<a href="/demand-letter-2/?loan_no=' . urlencode($loan['loan_no']) . '" target="_blank" class="badge bg-danger text-white text-decoration-none d-block" title="DL2 issued on ' . date('M d, Y', strtotime($loan['tracked_dl2'])) . '">';
                                echo 'DL2: ' . date('m/d/y', strtotime($loan['tracked_dl2']));
                                echo '</a>';
                            } elseif ($has_dl1) {
                                echo '<a href="/demand-letter-2/?loan_no=' . urlencode($loan['loan_no']) . '" target="_blank" class="badge bg-light text-danger border text-decoration-none d-block">+ Issue DL2</a>';
                            }
                            ?>
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-success btn-sm btn_save_followup w-100 py-1 mb-1" title="Save follow-up details">
                                <i class="fa fa-save"></i> Save
                            </button>
                            <button type="button" class="btn btn-outline-info btn-sm btn_view_payments w-100 py-1" data-loan_no="<?php echo esc_attr($loan['loan_no']); ?>" data-cust_name="<?php echo esc_attr($loan['fname']); ?>" title="View Payments History">
                                <i class="fa fa-history"></i> Payments
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- PAGINATION BAR -->
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mb-5 d-flex flex-wrap justify-content-between align-items-center">
            <div class="text-muted small mb-2 mb-md-0">
                Page <strong><?php echo $current_page; ?></strong> of <strong><?php echo $total_pages; ?></strong> (<?php echo number_format($total_matching_loans); ?> total accounts)
            </div>
            <ul class="pagination pagination-sm mb-0">
                <!-- First & Previous -->
                <?php if ($current_page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?php echo esc_url(lfr_get_pagination_url(1)); ?>" aria-label="First">&laquo; First</a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="<?php echo esc_url(lfr_get_pagination_url($current_page - 1)); ?>" aria-label="Previous">&lsaquo; Prev</a>
                    </li>
                <?php else: ?>
                    <li class="page-item disabled"><span class="page-link">&laquo; First</span></li>
                    <li class="page-item disabled"><span class="page-link">&lsaquo; Prev</span></li>
                <?php endif; ?>

                <!-- Page numbers window -->
                <?php
                $start_p = max(1, $current_page - 3);
                $end_p = min($total_pages, $current_page + 3);

                if ($start_p > 1) {
                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                }

                for ($p = $start_p; $p <= $end_p; $p++) {
                    $active_class = ($p === $current_page) ? 'active fw-bold' : '';
                    echo '<li class="page-item ' . $active_class . '">';
                    echo '<a class="page-link" href="' . esc_url(lfr_get_pagination_url($p)) . '">' . $p . '</a>';
                    echo '</li>';
                }

                if ($end_p < $total_pages) {
                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                }
                ?>

                <!-- Next & Last -->
                <?php if ($current_page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?php echo esc_url(lfr_get_pagination_url($current_page + 1)); ?>" aria-label="Next">Next &rsaquo;</a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="<?php echo esc_url(lfr_get_pagination_url($total_pages)); ?>" aria-label="Last">Last &raquo;</a>
                    </li>
                <?php else: ?>
                    <li class="page-item disabled"><span class="page-link">Next &rsaquo;</span></li>
                    <li class="page-item disabled"><span class="page-link">Last &raquo;</span></li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>

    <?php else: ?>
        <div class="alert alert-info py-4 text-center">
            <h5>No delinquent accounts found matching your filter criteria.</h5>
            <p class="mb-0">Try selecting a different collector or lowering the consecutive unpaid days threshold.</p>
        </div>
    <?php endif; ?>
</div>

<!-- SLIDE-OUT PANEL FOR VIEWING PAYMENTS -->
<div id="slide-out-panel" class="slide-out-panel">
	<section class="p-4">
		<h3 class="mb-4">Payments for <span class='slidePanel_custName text-primary'></span> (Loan <span class='slidePanel_loanNo'></span>)</h3>
		<div class="loanDetails_main">
			<table class="table table-hover table-sm">
				<thead class="table-light">
					<tr>
						<th>Payment Date</th>
						<th>Desc 1</th>
						<th>Desc 2</th>
						<th>Paid?</th>
						<th>Amt Received</th>
					</tr>
				</thead>
				<tbody>
				</tbody>
			</table>
			<div class="message_box" style='text-align: center;'></div>
		</div>
	</section>
</div>

<div class="mb-5"></div>

</main><!-- #primary -->

<style>
/* Delinquent Customer Reports - 1700px Container Width */
.delinquent-reports-page,
.delinquent-reports-page.site-main,
body.page-template-delinquent-customer-reports .container,
body.page-template-delinquent-customer-reports .site-main,
body.page-delinquent-customer-reports .container {
    max-width: 1700px !important;
    width: 98% !important;
    margin-left: auto !important;
    margin-right: auto !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
}

.delinquent-reports-page .filterActionsCard {
    background: #f8f9fa;
}
.urgent-followup-card {
    background-color: rgba(255, 152, 0, 0.15) !important;
    border: 2px solid #ff9800 !important;
}
.text-orange-dark {
    color: #e65100 !important;
}
.bg-orange {
    background-color: #fd7e14 !important;
}
.urgent-badge-icon {
    font-size: 1.3rem;
}
.urgent-table tr:hover {
    background-color: rgba(255, 193, 7, 0.15) !important;
}
.delinquent-main-table th, .delinquent-main-table td {
    font-size: 12.5px;
    vertical-align: middle;
}
.delinquent-main-table .input-memo,
.urgent-table .input-memo {
    font-size: 12px;
    resize: vertical;
    min-height: 38px;
}
.delinquent-main-table .input-promise-date,
.delinquent-main-table .input-followup-date,
.urgent-table .input-promise-date,
.urgent-table .input-followup-date {
    font-size: 11.5px;
    padding: 3px 6px;
}
.row-saved-flash {
    animation: flashGreen 1.5s ease-out;
}
@keyframes flashGreen {
    0% { background-color: #c8e6c9 !important; }
    100% { background-color: transparent; }
}

/* Pagination Styling */
.pagination .page-link {
    color: #0d6efd;
    padding: 0.35rem 0.65rem;
    font-size: 13px;
}
.pagination .page-item.active .page-link {
    background-color: #0d6efd;
    border-color: #0d6efd;
    color: #fff;
}

@media print {
    .filterActionsCard, .delinquentReportsHeader .btn, .btn_save_followup, .btn_view_payments, .pagination, header, footer, #wpadminbar {
        display: none !important;
    }
    .urgent-followup-card {
        border: 1px solid #333 !important;
        background: transparent !important;
    }
}
</style>

<script>
jQuery(function($) {

    // Report tables have finished rendering by this point, so dismiss the loading overlay.
    $('#lfrReportLoadingOverlay').fadeOut(250, function() { $(this).remove(); });

    // When Promise to Pay Date changes, auto-suggest Follow-up Call Date if empty
    $(document).on('change', '.input-promise-date', function() {
        var $row = $(this).closest('tr');
        var ptpDate = $(this).val();
        var $fDate = $row.find('.input-followup-date');

        if (ptpDate && !$fDate.val()) {
            // Auto-fill follow-up date with the same promise date
            $fDate.val(ptpDate);
        }
    });

    // Save Follow-up Details via AJAX
    $(document).on('click', '.btn_save_followup', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var $row = $btn.closest('tr');
        var loanId = $row.data('loan-id');
        var loanNo = $row.data('loan-no');

        var needsFollowUp = $row.find('.input-needs-followup').val() || 'YES';
        var promiseDate = $row.find('.input-promise-date').val() || '';
        var followUpDate = $row.find('.input-followup-date').val() || '';
        var memo = $row.find('.input-memo').val() || '';

        var origBtnHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');

        $.ajax({
            url: '/wp-content/themes/lfr-lending/includes/api/update_loan_followup.php',
            type: 'POST',
            dataType: 'json',
            data: {
                loan_id: loanId,
                loan_no: loanNo,
                needs_follow_up: needsFollowUp,
                promise_to_pay_date: promiseDate,
                follow_up_date: followUpDate,
                memo: memo
            },
            success: function(response) {
                if (response && response.statusCode == 200) {
                    $btn.html('<i class="fa fa-check"></i> Saved!').removeClass('btn-success').addClass('btn-outline-success');
                    $row.addClass('row-saved-flash');

                    // Sync corresponding row in the other table if exists
                    var $matchedRows = $('.loan-row-' + loanId);
                    $matchedRows.find('.input-needs-followup').val(needsFollowUp);
                    $matchedRows.find('.input-promise-date').val(promiseDate);
                    $matchedRows.find('.input-followup-date').val(followUpDate);
                    $matchedRows.find('.input-memo').val(memo);

                    setTimeout(function() {
                        $btn.prop('disabled', false).html(origBtnHtml).removeClass('btn-outline-success').addClass('btn-success');
                        $row.removeClass('row-saved-flash');
                    }, 1800);
                } else {
                    alert('Error saving details: ' + (response.error || 'Unknown error occurred.'));
                    $btn.prop('disabled', false).html(origBtnHtml);
                }
            },
            error: function(xhr, status, error) {
                console.error('Save Follow-up Error:', status, error, xhr.responseText);
                alert('AJAX error saving follow-up details: ' + error);
                $btn.prop('disabled', false).html(origBtnHtml);
            }
        });
    });

});
</script>

<?php
mysqli_close($conn);
get_footer();
