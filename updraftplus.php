<?php
/*
Plugin Name: CPE Backup
Description: Backup and restore: take backups locally, or backup to Amazon S3, Dropbox, Google Drive, Rackspace, (S)FTP, WebDAV & email, on automatic schedules.
Author: Comunidad CPE
Version: 2.24.4.26
Text Domain: updraftplus
Domain Path: /languages
*/

if (!defined('ABSPATH'))
	die('No direct access allowed');

if ((isset($updraftplus) && is_object($updraftplus) && is_a($updraftplus, 'UpdraftPlus')) || function_exists('updraftplus_modify_cron_schedules'))
	return;

define('UPDRAFTPLUS_DIR', dirname(__FILE__));
define('UPDRAFTPLUS_URL', plugins_url('', __FILE__));
define('UPDRAFTPLUS_PLUGIN_SLUG', plugin_basename(__FILE__));
define('UPDRAFT_DEFAULT_OTHERS_EXCLUDE', 'upgrade,cache,updraft,backup*,*backups,mysql.sql,debug.log');
define('UPDRAFT_DEFAULT_UPLOADS_EXCLUDE', 'backup*,*backups,backwpup*,wp-clone,snapshots,wp-staging');

if (!defined('UPDRAFTPLUS_DATA_OPTIONAL_TABLES'))
	define('UPDRAFTPLUS_DATA_OPTIONAL_TABLES', 'bwps_log,statpress,slim_stats,redirection_logs,Counterize,Counterize_Referers,Counterize_UserAgents,wbz404_logs,wbz404_redirects,tts_trafficstats,tts_referrer_stats,wponlinebackup_generations,svisitor_stat,simple_feed_stats,itsec_log,relevanssi_log,blc_instances,wysija_email_user_stat,woocommerce_sessions,et_bloom_stats,redirection_404,lbakut_activity_log,stream_meta,wfFileMods,wffilemods,wfBlockedIPLog,wfblockediplog,page_visit_history,strack_st');
if (!defined('UPDRAFTPLUS_ZIP_EXECUTABLE'))
	define('UPDRAFTPLUS_ZIP_EXECUTABLE', "/usr/bin/zip,/bin/zip,/usr/local/bin/zip,/usr/sfw/bin/zip,/usr/xdg4/bin/zip,/opt/bin/zip");
if (!defined('UPDRAFTPLUS_MYSQLDUMP_EXECUTABLE'))
	define('UPDRAFTPLUS_MYSQLDUMP_EXECUTABLE', updraftplus_build_mysqldump_list());
if (!defined('UPDRAFTPLUS_WARN_FILE_SIZE'))
	define('UPDRAFTPLUS_WARN_FILE_SIZE', 1024 * 1024 * 250);
if (!defined('UPDRAFTPLUS_WARN_DB_ROWS'))
	define('UPDRAFTPLUS_WARN_DB_ROWS', 150000);
if (!defined('UPDRAFTPLUS_SPLIT_MIN'))
	define('UPDRAFTPLUS_SPLIT_MIN', 25);
if (!defined('UPDRAFTPLUS_SET_TIME_LIMIT'))
	define('UPDRAFTPLUS_SET_TIME_LIMIT', 900);
if (!defined('UPDRAFTPLUS_NOAUTOBACKUP'))
	define('UPDRAFTPLUS_NOAUTOBACKUP', true);
if (!defined('UPDRAFTPLUS_NOADS_B'))
	define('UPDRAFTPLUS_NOADS_B', true);

function updraft_try_include_file($file, $method = 'include_once', $warn = true)
{
	$file_to_include = UPDRAFTPLUS_DIR . '/' . $file;
	if (file_exists($file_to_include)) {
		if ('include' === $method) {
			include($file_to_include);
		} elseif ('include_once' === $method) {
			include_once($file_to_include);
		} elseif ('require' === $method) {
			require($file_to_include);
		} else {
			require_once($file_to_include);
		}
	} elseif ($warn) {
		error_log("UpdraftPlus: Expected file not found: $file_to_include");
	}
}

require_once(UPDRAFTPLUS_DIR . '/class-updraftplus.php');

function updraftplus_build_mysqldump_list()
{
	if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
		$drives = array();
		foreach (range('C', 'Z') as $letter) {
			$drives[] = $letter;
		}
		$directories = array();
		foreach ($drives as $drive_letter) {
			$dir = glob("$drive_letter:\\{Program Files\\MySQL\\{,MySQL*,etc}{,\\bin,\\?},mysqldump}\\mysqldump*", GLOB_BRACE);
			if (is_array($dir))
				$directories = array_merge($directories, $dir);
		}
		return implode(',', $directories);
	} else {
		return "/usr/bin/mysqldump,/bin/mysqldump,/usr/local/bin/mysqldump,/usr/sfw/bin/mysqldump,/usr/xdg4/bin/mysqldump,/opt/bin/mysqldump";
	}
}

function updraftplus_list_cron_schedules($schedules = array())
{
	global $wp_current_filter;
	if (empty($wp_current_filter))
		$wp_current_filter = array();

	if (((function_exists('doing_action') && !doing_action('after_setup_theme')) || !in_array('after_setup_theme', $wp_current_filter, true)) && !did_action('after_setup_theme')) {
		$every_particular_hour_label = 'Every %s hours';
		$every_hour = 'Every hour';
	} else {
		$every_particular_hour_label = __('Every %s hours', 'updraftplus');
		$every_hour = __('Every hour', 'updraftplus');
	}

	$new_schedules = array(
		'everyhour' => array(
			'interval' => 3600,
			'display' => apply_filters('updraftplus_cron_schedule_description', $every_hour, 'everyhour'),
		),
		'every2hours' => array(
			'interval' => 7200,
			'display' => sprintf($every_particular_hour_label, 2),
		),
		'every4hours' => array(
			'interval' => 14400,
			'display' => sprintf($every_particular_hour_label, 4),
		),
		'every8hours' => array(
			'interval' => 28800,
			'display' => sprintf($every_particular_hour_label, 8),
		),
		'every12hours' => array(
			'interval' => 43200,
			'display' => sprintf($every_particular_hour_label, 12),
		),
		'weekly' => array(
			'interval' => 604800,
			'display' => __('Weekly', 'updraftplus'),
		),
		'fortnightly' => array(
			'interval' => 1209600,
			'display' => __('Fortnightly', 'updraftplus'),
		),
		'monthly' => array(
			'interval' => 2592000,
			'display' => __('Monthly', 'updraftplus'),
		),
	);

	return array_merge($schedules, $new_schedules);
}
add_filter('cron_schedules', 'updraftplus_list_cron_schedules');

if (!class_exists('UpdraftPlus_Options'))
	updraft_try_include_file('options.php', 'require_once');

// CPE Dashboard Widget
if (file_exists(UPDRAFTPLUS_DIR . '/includes/class-cpe-dashboard-widget.php')) {
	include_once(UPDRAFTPLUS_DIR . '/includes/class-cpe-dashboard-widget.php');
}

$GLOBALS['updraftplus'] = new UpdraftPlus();
