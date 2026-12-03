<?php 
 add_action( 'wp_enqueue_scripts', 'lfr_lending_enqueue_styles' );
 function lfr_lending_enqueue_styles() {
  wp_enqueue_style( 'parent-style', get_template_directory_uri() . '/style.css' ); 
  wp_enqueue_style( 'slide-out-panel', get_stylesheet_directory_uri() . '/css/slide-out-panel.css' ); 
  wp_enqueue_style( 'print-js', get_stylesheet_directory_uri() . '/css/print.min.css' ); 
} 
	
// /**
 // * Enqueue a script in the WordPress admin on edit.php.
 // *
 // * @param int $hook Hook suffix for the current admin page.
 // */
// function custom_script_enqueue_admin_script( $hook ) {

	// wp_enqueue_script( 'jspdf', 'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js', array('jquery'), true );
	// wp_enqueue_script( 'jspdf_autotable', 'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js', array('jquery'), true );
	// wp_enqueue_script( 'my_custom_script', get_stylesheet_directory_uri() . '/js/myscript.js', array('jquery'), '1.0', true );
// }
// add_action( 'admin_enqueue_scripts', 'custom_script_enqueue_admin_script' );

function load_my_scripts( $hook ) {
	wp_enqueue_script( 'jspdf', 'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js', array('jquery'), true );
	wp_enqueue_script( 'jspdf_autotable', 'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js', array('jquery'), true );
	wp_enqueue_script( 'slide-out-panel', get_stylesheet_directory_uri() . '/js/slide-out-panel.js', array('jquery'), '1.0', true );
	wp_enqueue_script( 'print-js', get_stylesheet_directory_uri() . '/js/print.min.js', array('jquery'), '1.0', true );
	wp_enqueue_script( 'my_custom_script', get_stylesheet_directory_uri() . '/js/myscript.js', array('jquery'), '1.0', true );
	wp_enqueue_script( 'printThis', get_stylesheet_directory_uri() . '/js/printThis.js', array('jquery'), '1.0', true );
	wp_enqueue_script( 'html2canvas', get_stylesheet_directory_uri() . '/js/html2canvas.min.js', array('jquery'), '1.0', true );
}
add_action( 'wp_enqueue_scripts', 'load_my_scripts' );

/**
* Register and enqueue a custom stylesheet in the WordPress admin.
*/
function wpdocs_enqueue_custom_admin_style() {
	wp_register_style( 'custom_wp_admin_css', get_stylesheet_directory_uri() . '/css/myscript.css', false, '1.0.0' );
	wp_enqueue_style( 'custom_wp_admin_css' );
}
add_action( 'admin_enqueue_scripts', 'wpdocs_enqueue_custom_admin_style' );


// Ensure schema columns on init if needed
add_action( 'init', 'lfr_check_loan_schema' );
function lfr_check_loan_schema(){
	// Database connection handled on-demand via db-config.php
}

add_filter( 'body_class', function( $classes ) { 
	$user = wp_get_current_user(); $roles = $user->roles; return array_merge( $classes, $roles ); 
});

function my_login_logo() { ?>
    <style type="text/css">
        #login h1 a, .login h1 a {
            background-image: url(<?php echo get_stylesheet_directory_uri(); ?>/images/site-login-logo.png);
		height:230px;
		width:230px;
		background-size: 230px 230px;
		background-repeat: no-repeat;
        	padding-bottom: 30px;
        }
    </style>
<?php }
add_action( 'login_enqueue_scripts', 'my_login_logo' );


//Page Slug Body Class
function add_slug_body_class( $classes ) {
	global $post;
	if ( isset( $post ) ) {
		$classes[] = $post->post_type . '-' . $post->post_name;
	}
	return $classes;
}
add_filter( 'body_class', 'add_slug_body_class' );

// Track Demand Letter 1 Print
add_action('wp_ajax_track_dl1_print', 'track_dl1_print');
add_action('wp_ajax_nopriv_track_dl1_print', 'track_dl1_print');

function track_dl1_print() {
	include get_stylesheet_directory() . '/includes/db-config.php';
	$loan_id = intval($_POST['loan_id']);
	if ($loan_id > 0) {
		$sql = "UPDATE lfr_loans SET tracked_dl1 = NOW() WHERE id = $loan_id";
		mysqli_query($conn, $sql);
		mysqli_close($conn);
		wp_send_json_success();
	} else {
		wp_send_json_error('Invalid loan ID');
	}
}

// Track Demand Letter 2 Print
add_action('wp_ajax_track_dl2_print', 'track_dl2_print');
add_action('wp_ajax_nopriv_track_dl2_print', 'track_dl2_print');

function track_dl2_print() {
	include get_stylesheet_directory() . '/includes/db-config.php';
	$loan_id = intval($_POST['loan_id']);
	if ($loan_id > 0) {
		$sql = "UPDATE lfr_loans SET tracked_dl2 = NOW() WHERE id = $loan_id";
		mysqli_query($conn, $sql);
		mysqli_close($conn);
		wp_send_json_success();
	} else {
		wp_send_json_error('Invalid loan ID');
	}
}

// Semaphore SMS: daily scan for loans that just became fully paid/closed.
// Dry-run only unless SEMAPHORE_LIVE_MODE is set to true in wp-config.php.
add_action('lfr_check_paid_loans_sms_cron', 'lfr_run_paid_loan_sms_check');
if (!wp_next_scheduled('lfr_check_paid_loans_sms_cron')) {
	wp_schedule_event(time(), 'daily', 'lfr_check_paid_loans_sms_cron');
}

function lfr_run_paid_loan_sms_check() {
	include get_stylesheet_directory() . '/includes/db-config.php';
	include get_stylesheet_directory() . '/includes/semaphore-sms.php';
	include get_stylesheet_directory() . '/includes/loan-paid-sms.php';

	lfr_ensure_sms_logs_table($conn);
	lfr_process_paid_loan_notifications($conn);

	mysqli_close($conn);
}

// Semaphore SMS: also react instantly when a loan is edited via wpDataTables (modal editor
// or Excel-mode), instead of waiting for the daily cron above. Note: the plugin's real hook
// name has a typo baked in ("frontent", not "frontend") - verified against the installed
// plugin source, not assumed. We re-query the edited row directly rather than trusting the
// hook's $formData (its values are pre-quoted for SQL, e.g. status arrives as "'Closed'"
// including the quote characters) - this also avoids needing to know wpDataTables' internal
// numeric table ID: if the edited row's id exists in lfr_loans, it was a loans edit.
add_action('wpdatatables_after_frontent_edit_row', 'lfr_on_wpdatatable_modal_row_edited', 10, 3);
add_action('wpdatatables_excel_after_frontent_edit_row', 'lfr_on_wpdatatable_excel_row_edited', 10, 5);

function lfr_on_wpdatatable_modal_row_edited($formData, $idVal, $tableId) {
	lfr_maybe_notify_paid_loan_from_wpdatatable_edit((int) $idVal);
}

function lfr_on_wpdatatable_excel_row_edited($tableId, $cellIdValue, $cellData, $qActionFlag, $sqlLastError) {
	lfr_maybe_notify_paid_loan_from_wpdatatable_edit((int) $cellIdValue);
}

function lfr_maybe_notify_paid_loan_from_wpdatatable_edit($row_id) {
	if ($row_id <= 0) {
		return;
	}

	include get_stylesheet_directory() . '/includes/db-config.php';

	$check = mysqli_query($conn, "SELECT id FROM lfr_loans WHERE id = $row_id LIMIT 1");
	if (!$check || mysqli_num_rows($check) === 0) {
		// Edit was on a different wpDataTable (Customers, Transactions, etc.), not Loans - ignore.
		mysqli_close($conn);
		return;
	}

	include get_stylesheet_directory() . '/includes/semaphore-sms.php';
	include get_stylesheet_directory() . '/includes/loan-paid-sms.php';

	lfr_ensure_sms_logs_table($conn);
	lfr_process_paid_loan_notifications($conn); // Idempotent - only newly-qualifying, not-yet-notified loans go out

	mysqli_close($conn);
}