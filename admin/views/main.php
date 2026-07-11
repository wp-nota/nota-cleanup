<?php
defined( 'ABSPATH' ) || exit;

$ncup_scan     = NCUP_Scanner::scan();
$ncup_cats     = NCUP_Categories::all();
$ncup_settings = NCUP_Settings::all();
$ncup_log      = NCUP_Logger::all();
$ncup_status   = NCUP_Executor::status();

$ncup_risk_labels = array(
	'low'    => __( 'Low risk', 'nota-cleanup' ),
	'medium' => __( 'Medium risk', 'nota-cleanup' ),
	'high'   => __( 'High risk', 'nota-cleanup' ),
);
$ncup_total  = array_sum( $ncup_scan['counts'] );
$ncup_tables = NCUP_Tables::list_tables();
?>
<div class="wrap ncup-wrap">
	<div class="ncup-page-header">
		<div class="ncup-logo-icon"><span class="dashicons dashicons-database-view"></span></div>
		<div>
			<h1><?php esc_html_e( 'Nota Cleanup', 'nota-cleanup' ); ?></h1>
			<span class="ncup-subtitle"><?php esc_html_e( 'Database & Site Optimizer', 'nota-cleanup' ); ?></span>
		</div>
	</div>

	<h2 class="nav-tab-wrapper ncup-tab-wrapper">
		<a href="#" class="nav-tab nav-tab-active" data-tab="clean">
			<span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Clean', 'nota-cleanup' ); ?></a>
		<a href="#" class="nav-tab" data-tab="autoload">
			<span class="dashicons dashicons-chart-bar"></span> <?php esc_html_e( 'Autoload Report', 'nota-cleanup' ); ?></a>
		<a href="#" class="nav-tab" data-tab="unused-options">
			<span class="dashicons dashicons-editor-help"></span> <?php esc_html_e( 'Unused Options', 'nota-cleanup' ); ?></a>
		<a href="#" class="nav-tab" data-tab="tables">
			<span class="dashicons dashicons-editor-table"></span> <?php esc_html_e( 'Tables', 'nota-cleanup' ); ?></a>
		<a href="#" class="nav-tab" data-tab="history">
			<span class="dashicons dashicons-backup"></span> <?php esc_html_e( 'History', 'nota-cleanup' ); ?></a>
		<a href="#" class="nav-tab" data-tab="settings">
			<span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Settings', 'nota-cleanup' ); ?></a>
	</h2>

	<!-- ============================== Clean tab ============================== -->
	<div class="ncup-tab-panel active" data-tab="clean">

		<div class="ncup-card ncup-summary">
			<div class="ncup-summary-item">
				<strong><?php echo esc_html( number_format_i18n( $ncup_total ) ); ?></strong>
				<?php esc_html_e( 'cleanable rows found', 'nota-cleanup' ); ?>
			</div>
			<div class="ncup-summary-item">
				<?php
				if ( ! empty( $ncup_log[0]['finished_at'] ) ) {
					printf(
						/* translators: %s: human readable time diff */
						esc_html__( 'Last cleanup: %s ago', 'nota-cleanup' ),
						esc_html( human_time_diff( $ncup_log[0]['finished_at'] ) )
					);
				} else {
					esc_html_e( 'No cleanup has run yet.', 'nota-cleanup' );
				}
				?>
			</div>
			<button type="button" class="button" id="ncup-rescan-btn"><?php esc_html_e( 'Re-scan', 'nota-cleanup' ); ?></button>
		</div>

		<?php if ( ! empty( $ncup_scan['ext_object_cache'] ) ) : ?>
			<div class="notice notice-info inline"><p>
				<?php esc_html_e( 'Your site uses an external object cache — transients live there, not in the database, so the transient category is hidden.', 'nota-cleanup' ); ?>
			</p></div>
		<?php endif; ?>

		<div class="ncup-card" id="ncup-scan-panel" <?php echo $ncup_status['active'] ? 'style="display:none"' : ''; ?>>
			<table class="widefat striped" id="ncup-scan-table">
				<thead><tr>
					<th class="ncup-col-check"></th>
					<th><?php esc_html_e( 'Category', 'nota-cleanup' ); ?></th>
					<th><?php esc_html_e( 'Found', 'nota-cleanup' ); ?></th>
					<th><?php esc_html_e( 'Risk', 'nota-cleanup' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $ncup_cats as $ncup_id => $ncup_def ) : ?>
					<tr>
						<td><input type="checkbox" class="ncup-cat-checkbox" value="<?php echo esc_attr( $ncup_id ); ?>"
							data-risk="<?php echo esc_attr( $ncup_def['risk'] ); ?>"
							<?php checked( $ncup_def['default_on'] ); ?> /></td>
						<td>
							<?php if ( ! empty( $ncup_def['row_level'] ) ) : ?>
								<button type="button" class="ncup-row-toggle" data-cat="<?php echo esc_attr( $ncup_id ); ?>" aria-label="<?php esc_attr_e( 'Show individual rows', 'nota-cleanup' ); ?>">
									<span class="dashicons dashicons-arrow-right-alt2"></span>
								</button>
							<?php endif; ?>
							<span class="dashicons <?php echo esc_attr( $ncup_def['icon'] ); ?> ncup-cat-icon"></span>
							<strong><?php echo esc_html( $ncup_def['label'] ); ?></strong>
							<?php if ( ! empty( $ncup_def['note'] ) ) : ?>
								<p class="description"><?php echo esc_html( $ncup_def['note'] ); ?></p>
							<?php endif; ?>
							<?php if ( 'revisions' === $ncup_id ) : ?>
								<p class="description">
									<label><?php esc_html_e( 'Keep the most recent', 'nota-cleanup' ); ?>
									<input type="number" id="ncup-keep-revisions" min="0" max="100"
										value="<?php echo esc_attr( $ncup_settings['keep_revisions'] ); ?>" />
									<?php esc_html_e( 'revisions per post', 'nota-cleanup' ); ?></label>
								</p>
							<?php endif; ?>
							<?php if ( 'wc_old_logs' === $ncup_id ) : ?>
								<p class="description">
									<label><?php esc_html_e( 'Keep logs newer than', 'nota-cleanup' ); ?>
									<input type="number" id="ncup-wc-log-days" min="1" max="365"
										value="<?php echo esc_attr( $ncup_settings['wc_log_days'] ); ?>" />
									<?php esc_html_e( 'days', 'nota-cleanup' ); ?></label>
								</p>
							<?php endif; ?>
						</td>
						<td class="ncup-count" data-cat="<?php echo esc_attr( $ncup_id ); ?>">
							<?php echo esc_html( number_format_i18n( $ncup_scan['counts'][ $ncup_id ] ) ); ?>
						</td>
						<td><span class="badge ncup-badge-<?php echo esc_attr( $ncup_def['risk'] ); ?>">
							<?php echo esc_html( $ncup_risk_labels[ $ncup_def['risk'] ] ); ?></span></td>
					</tr>
					<?php if ( ! empty( $ncup_def['row_level'] ) ) : ?>
						<tr class="ncup-row-panel" data-cat="<?php echo esc_attr( $ncup_id ); ?>" style="display:none">
							<td colspan="4">
								<div class="ncup-row-panel-inner" data-cat="<?php echo esc_attr( $ncup_id ); ?>"></div>
							</td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="button" class="button button-primary button-hero" id="ncup-clean-btn">
				<?php esc_html_e( 'Clean selected', 'nota-cleanup' ); ?></button></p>
		</div>

		<div class="ncup-card" id="ncup-progress" <?php echo $ncup_status['active'] ? '' : 'style="display:none"'; ?>>
			<h2><?php esc_html_e( 'Cleaning…', 'nota-cleanup' ); ?></h2>
			<div class="progress" id="ncup-progress-track"></div>
			<p id="ncup-progress-text"></p>
			<p>
				<button type="button" class="button" id="ncup-cancel-btn"><?php esc_html_e( 'Cancel', 'nota-cleanup' ); ?></button>
				<button type="button" class="button button-primary" id="ncup-resume-btn" style="display:none">
					<?php esc_html_e( 'Resume', 'nota-cleanup' ); ?></button>
			</p>
		</div>
	</div>

	<!-- ========================== Autoload Report tab ========================= -->
	<div class="ncup-tab-panel" data-tab="autoload">
		<div class="ncup-card">
			<h2><?php esc_html_e( 'Autoloaded options report', 'nota-cleanup' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: formatted size */
					esc_html__( 'Options loaded into memory on EVERY page load. Total autoload size: %s. Deleting an option can break the plugin that owns it — ask your developer before touching these.', 'nota-cleanup' ),
					esc_html( size_format( (int) $ncup_scan['autoload']['total'] ) )
				);
				?>
			</p>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Option name', 'nota-cleanup' ); ?></th>
					<th><?php esc_html_e( 'Size', 'nota-cleanup' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $ncup_scan['autoload']['top'] as $ncup_row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $ncup_row['option_name'] ); ?></code></td>
						<td><?php echo esc_html( size_format( (int) $ncup_row['size'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<!-- =========================== Unused Options tab =========================== -->
	<div class="ncup-tab-panel" data-tab="unused-options">
		<div class="ncup-card">
			<h2><?php esc_html_e( 'Unused options', 'nota-cleanup' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Options that no currently installed plugin, theme, or must-use plugin file appears to reference.', 'nota-cleanup' ); ?>
			</p>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'This is a strong hint, not proof. A plugin that builds its option name dynamically (e.g. by combining a prefix and a variable at runtime) can be missed by this scan — its option would still be in use even though it appears here. Always verify manually (search the plugin\'s own code, or ask on its support forum) before deleting anything below — deletion here is permanent and cannot be undone by re-scanning.', 'nota-cleanup' ); ?>
			</p></div>
			<div id="ncup-options-scan-summary"></div>
			<div class="progress" id="ncup-options-scan-progress-track" style="display:none">
				<div class="progress-bar" id="ncup-options-scan-progress-bar" style="width:0%"></div>
			</div>
			<p id="ncup-options-scan-current" class="description"></p>
			<div id="ncup-options-delete-controls" style="display:none">
				<label><input type="checkbox" id="ncup-options-select-all" /> <?php esc_html_e( 'Select all', 'nota-cleanup' ); ?></label>
				<button type="button" class="button" id="ncup-options-delete-btn" disabled><?php esc_html_e( 'Delete selected', 'nota-cleanup' ); ?></button>
			</div>
			<table class="widefat striped" id="ncup-options-scan-table" style="display:none">
				<thead><tr>
					<th class="ncup-col-check"></th>
					<th><?php esc_html_e( 'Option name', 'nota-cleanup' ); ?></th>
					<th><?php esc_html_e( 'Note', 'nota-cleanup' ); ?></th>
				</tr></thead>
				<tbody id="ncup-options-scan-tbody"></tbody>
			</table>
			<p>
				<button type="button" class="button" id="ncup-options-scan-btn"><?php esc_html_e( 'Scan now', 'nota-cleanup' ); ?></button>
				<button type="button" class="button" id="ncup-options-scan-stop-btn" style="display:none"><?php esc_html_e( 'Stop', 'nota-cleanup' ); ?></button>
			</p>
			<p id="ncup-options-scan-footer" class="description"></p>
			<p id="ncup-options-scan-early-exit" class="description"></p>
		</div>
	</div>

	<!-- ================================ Tables tab ============================= -->
	<div class="ncup-tab-panel" data-tab="tables">
		<div class="ncup-card">
			<h2><?php esc_html_e( 'Table health', 'nota-cleanup' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Optimizing rebuilds a table\'s storage — it can briefly lock the table and take a while on large tables.', 'nota-cleanup' ); ?></p>
			<?php
			$ncup_shared_tablespace = false;
			foreach ( $ncup_tables as $ncup_table ) {
				if ( null === $ncup_table['overhead'] ) {
					$ncup_shared_tablespace = true;
					break;
				}
			}
			?>
			<?php if ( $ncup_shared_tablespace ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'Some InnoDB tables on this server report shared, not per-table, free space — those rows show "N/A" instead of a misleading number. Optimize still works normally for them.', 'nota-cleanup' ); ?>
				</p></div>
			<?php endif; ?>
			<?php if ( ! $ncup_tables ) : ?>
				<p class="description"><?php esc_html_e( 'No tables found.', 'nota-cleanup' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Table', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Engine', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Rows', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Size', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Overhead', 'nota-cleanup' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $ncup_tables as $ncup_table ) : ?>
						<tr>
							<td><code><?php echo esc_html( $ncup_table['name'] ); ?></code></td>
							<td>
								<?php echo esc_html( $ncup_table['engine'] ); ?>
								<?php if ( 'MyISAM' === $ncup_table['engine'] ) : ?>
									<span class="badge ncup-badge-medium"><?php esc_html_e( 'MyISAM', 'nota-cleanup' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( number_format_i18n( $ncup_table['rows'] ) ); ?></td>
							<td><?php echo esc_html( size_format( $ncup_table['data_size'] + $ncup_table['index_size'] ) ); ?></td>
							<td class="ncup-table-overhead">
								<?php if ( null === $ncup_table['overhead'] ) : ?>
									<span title="<?php esc_attr_e( 'Not available per-table on this server — see the note above.', 'nota-cleanup' ); ?>"><?php esc_html_e( 'N/A', 'nota-cleanup' ); ?></span>
								<?php elseif ( $ncup_table['overhead'] > 0 ) : ?>
									<?php echo esc_html( size_format( $ncup_table['overhead'] ) ); ?>
								<?php else : ?>
									—
								<?php endif; ?>
							</td>
							<td>
								<button type="button" class="button ncup-table-optimize-btn"
									data-table="<?php echo esc_attr( $ncup_table['name'] ); ?>"><?php esc_html_e( 'Optimize', 'nota-cleanup' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<!-- =============================== History tab ============================ -->
	<div class="ncup-tab-panel" data-tab="history">
		<div class="ncup-card">
			<h2><?php esc_html_e( 'Cleanup history', 'nota-cleanup' ); ?></h2>
			<?php if ( ! $ncup_log ) : ?>
				<p class="description"><?php esc_html_e( 'No cleanups yet.', 'nota-cleanup' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Date', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Type', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Status', 'nota-cleanup' ); ?></th>
						<th><?php esc_html_e( 'Rows removed', 'nota-cleanup' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $ncup_log as $ncup_entry ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $ncup_entry['finished_at'] ) ); ?></td>
							<td><?php echo esc_html( $ncup_entry['run_type'] ); ?></td>
							<td><?php echo esc_html( $ncup_entry['status'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $ncup_entry['total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<!-- ============================== Settings tab ============================= -->
	<div class="ncup-tab-panel" data-tab="settings">
		<div class="ncup-card">
			<h2><?php esc_html_e( 'Settings', 'nota-cleanup' ); ?></h2>
			<form id="ncup-settings-form">
				<p><label>
					<input type="checkbox" id="ncup-weekly-enabled" <?php checked( $ncup_settings['weekly_enabled'] ); ?> />
					<?php esc_html_e( 'Run a weekly automatic cleanup (low-risk categories only)', 'nota-cleanup' ); ?>
				</label></p>
				<p><label>
					<?php esc_html_e( 'Keep the most recent', 'nota-cleanup' ); ?>
					<input type="number" id="ncup-settings-keep" min="0" max="100"
						value="<?php echo esc_attr( $ncup_settings['keep_revisions'] ); ?>" />
					<?php esc_html_e( 'revisions per post', 'nota-cleanup' ); ?>
				</label></p>
				<?php if ( class_exists( 'WooCommerce' ) ) : ?>
				<p><label>
					<?php esc_html_e( 'Keep WooCommerce logs newer than', 'nota-cleanup' ); ?>
					<input type="number" id="ncup-settings-wc-log-days" min="1" max="365"
						value="<?php echo esc_attr( $ncup_settings['wc_log_days'] ); ?>" />
					<?php esc_html_e( 'days', 'nota-cleanup' ); ?>
				</label></p>
				<?php endif; ?>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'nota-cleanup' ); ?></button></p>
			</form>
		</div>
	</div>

	<!-- Confirmation modal — the lifeblood of the funnel (global, outside tabs) -->
	<div id="ncup-modal" class="ncup-modal-overlay" style="display:none">
		<div class="ncup-modal-box">
			<h2>⚠️ <span id="ncup-modal-count"></span></h2>
			<p class="ncup-modal-irreversible"><?php esc_html_e( 'This cannot be undone.', 'nota-cleanup' ); ?></p>
			<p id="ncup-modal-highrisk" class="ncup-modal-highrisk" style="display:none"></p>
			<div id="ncup-modal-partial-info"></div>
			<p><?php esc_html_e( 'We recommend taking a backup first.', 'nota-cleanup' ); ?></p>
			<p class="ncup-modal-actions">
				<a href="#" class="button button-primary" id="ncup-modal-backup" target="_blank" rel="noopener"></a>
				<button type="button" class="button" id="ncup-modal-proceed"></button>
				<button type="button" class="button-link" id="ncup-modal-cancel"></button>
			</p>
		</div>
	</div>

	<!-- Table optimize confirmation modal (global, outside tabs) -->
	<div id="ncup-table-modal" class="ncup-modal-overlay" style="display:none">
		<div class="ncup-modal-box">
			<h2>⚠️ <span id="ncup-table-modal-title"></span></h2>
			<p id="ncup-table-modal-warning"></p>
			<p><?php esc_html_e( 'We recommend taking a backup first.', 'nota-cleanup' ); ?></p>
			<p class="ncup-modal-actions">
				<a href="#" class="button button-primary" id="ncup-table-modal-backup" target="_blank" rel="noopener"></a>
				<button type="button" class="button" id="ncup-table-modal-proceed"></button>
				<button type="button" class="button-link" id="ncup-table-modal-cancel"></button>
			</p>
		</div>
	</div>

	<!-- Unused Options delete confirmation modal (global, outside tabs) -->
	<div id="ncup-options-delete-modal" class="ncup-modal-overlay" style="display:none">
		<div class="ncup-modal-box">
			<h2>⚠️ <span id="ncup-options-delete-modal-title"></span></h2>
			<p class="ncup-modal-irreversible"><?php esc_html_e( 'This cannot be undone.', 'nota-cleanup' ); ?></p>
			<p><?php esc_html_e( 'We recommend taking a backup first.', 'nota-cleanup' ); ?></p>
			<p class="ncup-modal-actions">
				<a href="#" class="button button-primary" id="ncup-options-delete-modal-backup" target="_blank" rel="noopener"></a>
				<button type="button" class="button" id="ncup-options-delete-modal-proceed"></button>
				<button type="button" class="button-link" id="ncup-options-delete-modal-cancel"></button>
			</p>
		</div>
	</div>
</div>
