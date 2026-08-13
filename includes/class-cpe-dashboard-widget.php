<?php
if (!defined('ABSPATH'))
    die('No direct access.');

class CPE_Dashboard_Widget
{

    public function __construct()
    {
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
        add_action('wp_ajax_cpe_quick_backup', array($this, 'ajax_quick_backup'));
        add_action('wp_ajax_cpe_check_backup_status', array($this, 'ajax_check_backup_status'));
    }

    public function add_dashboard_widget()
    {
        wp_add_dashboard_widget(
            'cpe_quick_backup_widget',
            'CPE Quick Backup',
            array($this, 'render_widget')
        );
    }

    public function render_widget()
    {
        ?>
        <div id="cpe-quick-backup-container">
            <button id="cpe-quick-backup-btn" class="button button-primary button-hero"
                style="width: 100%; text-align: center;">
                <?php _e('Quick Backup', 'updraftplus'); ?>
            </button>
            <p id="cpe-backup-status" style="margin-top: 10px;"></p>
            <div id="cpe-download-links" style="margin-top: 10px; display: none;"></div>
        </div>

        <script type="text/javascript">
            jQuery(document).ready(function ($) {
                var pollingInterval;
                var backupStartTime = 0;

                $('#cpe-quick-backup-btn').on('click', function (e) {
                    e.preventDefault();
                    var $btn = $(this);
                    var $status = $('#cpe-backup-status');
                    var $downloads = $('#cpe-download-links');

                    if (confirm('<?php echo esc_js(__('Are you sure you want to perform a quick backup?', 'updraftplus')); ?>')) {
                        $btn.prop('disabled', true).text('<?php echo esc_js(__('Backing up...', 'updraftplus')); ?>');
                        $status.text('<?php echo esc_js(__('Backup started...', 'updraftplus')); ?>');
                        $downloads.hide().empty();
                        backupStartTime = Math.floor(Date.now() / 1000);

                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'cpe_quick_backup',
                                nonce: '<?php echo wp_create_nonce('cpe_quick_backup_nonce'); ?>'
                            },
                            success: function (response) {
                                if (response.success) {
                                    $status.text('<?php echo esc_js(__('Backup in progress...', 'updraftplus')); ?>');
                                    // Start polling
                                    if (pollingInterval) clearInterval(pollingInterval);
                                    pollingInterval = setInterval(checkStatus, 5000);
                                } else {
                                    $status.text('<?php echo esc_js(__('Backup failed to start: ', 'updraftplus')); ?>' + (response.data ? response.data : 'Unknown error'));
                                    $btn.prop('disabled', false).text('<?php echo esc_js(__('Quick Backup', 'updraftplus')); ?>');
                                }
                            },
                            error: function () {
                                $status.text('<?php echo esc_js(__('Ajax error occurred.', 'updraftplus')); ?>');
                                $btn.prop('disabled', false).text('<?php echo esc_js(__('Quick Backup', 'updraftplus')); ?>');
                            }
                        });
                    }
                });

                function checkStatus() {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'cpe_check_backup_status',
                            nonce: '<?php echo wp_create_nonce('cpe_check_backup_status_nonce'); ?>',
                            start_time: backupStartTime
                        },
                        success: function (response) {
                            if (response.success && response.data) {
                                if (response.data.status === 'finished') {
                                    clearInterval(pollingInterval);
                                    $('#cpe-backup-status').text('<?php echo esc_js(__('Backup completed successfully!', 'updraftplus')); ?>');
                                    $('#cpe-quick-backup-btn').prop('disabled', false).text('<?php echo esc_js(__('Quick Backup', 'updraftplus')); ?>');

                                    var linksHtml = '';
                                    if (response.data.links && response.data.links.length > 0) {
                                        $.each(response.data.links, function (index, link) {
                                            linksHtml += '<a href="' + link.url + '" class="button button-secondary" style="margin-right: 5px; margin-bottom: 5px;" target="_blank">' +
                                                '<?php echo esc_js(__('Download ', 'updraftplus')); ?>' + link.label + '</a>';
                                        });
                                    } else {
                                        linksHtml = '<p><?php echo esc_js(__('No download links available.', 'updraftplus')); ?></p>';
                                    }
                                    $('#cpe-download-links').html(linksHtml).show();
                                }
                                // If still processing, do nothing, just wait for next poll
                            }
                        }
                    });
                }
            });
        </script>
        <?php
    }

    public function ajax_quick_backup()
    {
        check_ajax_referer('cpe_quick_backup_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'updraftplus'));
        }

        global $updraftplus_admin;
        if (empty($updraftplus_admin)) {
            if (file_exists(UPDRAFTPLUS_DIR . '/admin.php')) {
                include_once(UPDRAFTPLUS_DIR . '/admin.php');
            }
            if (class_exists('UpdraftPlus_Admin')) {
                $updraftplus_admin = new UpdraftPlus_Admin();
            }
        }

        if (empty($updraftplus_admin)) {
            wp_send_json_error(__('UpdraftPlus Admin not found', 'updraftplus'));
        }

        $params = array(
            'always_keep' => false,
            'log' => 'quick_backup',
            'backup_files' => true,
            'backup_database' => true
        );

        ob_start();
        $results = $updraftplus_admin->request_backupnow($params);
        ob_end_clean();

        if ($results) {
            wp_send_json_success(array('message' => 'Backup started'));
        } else {
            wp_send_json_error('Failed to start backup');
        }
    }

    public function ajax_check_backup_status()
    {
        check_ajax_referer('cpe_check_backup_status_nonce', 'nonce');

        $start_time = isset($_POST['start_time']) ? intval($_POST['start_time']) : 0;

        // Ensure UpdraftPlus_Backup_History is available
        if (!class_exists('UpdraftPlus_Backup_History')) {
            if (file_exists(UPDRAFTPLUS_DIR . '/includes/class-backup-history.php')) {
                include_once(UPDRAFTPLUS_DIR . '/includes/class-backup-history.php');
            }
        }

        if (class_exists('UpdraftPlus_Backup_History')) {
            $history = UpdraftPlus_Backup_History::get_history();

            // Look for a backup started after start_time
            // UpdraftPlus history keys are timestamps.
            // We want the *latest* backup that is newer than start_time.

            $found_backup = null;
            $found_timestamp = 0;

            foreach ($history as $timestamp => $backup) {
                // Check if this backup is recent enough
                if ($timestamp >= $start_time) {
                    // Check if seemingly complete (has db and at least one other component, or whatever logic)
                    // Usually if it's in history, it's done. But verify keys.
                    if (isset($backup['db']) || isset($backup['plugins']) || isset($backup['themes']) || isset($backup['uploads'])) {
                        $found_backup = $backup;
                        $found_timestamp = $timestamp;
                        break; // Found the most recent matching (history is sorted descending? usually)
                    }
                }
            }

            if ($found_backup) {
                $nonce = wp_create_nonce('updraftplus_download');
                $links = array();

                $entities = array('db', 'plugins', 'themes', 'uploads', 'others');
                foreach ($entities as $entity) {
                    if (isset($found_backup[$entity])) {
                        // Create download link
                        // Format: admin-ajax.php?action=updraft_download_backup&timestamp=...&type=...&findex=0&stage=2&_wpnonce=...
                        // If it's an array (multiple files), we might need multiple links, but for simplicity, let's just do findex 0 first or iterate.

                        $files = is_array($found_backup[$entity]) ? $found_backup[$entity] : array($found_backup[$entity]);

                        foreach ($files as $findex => $file) {
                            $label = ucfirst($entity);
                            if (count($files) > 1)
                                $label .= ' ' . ($findex + 1);

                            $url = admin_url('admin-ajax.php?action=updraft_download_backup&timestamp=' . $found_timestamp . '&type=' . $entity . '&findex=' . $findex . '&stage=2&_wpnonce=' . $nonce);
                            $links[] = array('label' => $label, 'url' => $url);
                        }
                    }
                }

                wp_send_json_success(array('status' => 'finished', 'links' => $links));
            } else {
                wp_send_json_success(array('status' => 'processing'));
            }
        } else {
            wp_send_json_error('Backup history class not found');
        }
    }
}

add_action('plugins_loaded', function () {
    new CPE_Dashboard_Widget();
});
