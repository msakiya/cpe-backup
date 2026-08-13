<?php if (!defined('UPDRAFTPLUS_DIR'))
	die('No direct access allowed'); ?>

<div class="wrap" id="updraft-wrap">

	<h1><?php echo esc_html($updraftplus->plugin_title); ?></h1>
	<div class="updraftplus-top-menu">
		<span tabindex="0"><?php esc_html_e('Version', 'updraftplus'); ?>:
			<?php echo esc_html($updraftplus->version); ?></span>
	</div>