/* global ncup, jQuery */
( function ( $ ) {
	'use strict';

	var polling = null;
	var autoResumeTried = false;
	var isCleaningActive = false;
	var SEGMENT_COLORS = [ '#2271b1', '#7c3aed', '#0ea5e9', '#e86f00', '#0061ff', '#1e8449' ];

	// ---------------- Tabs ----------------

	$( '.ncup-tab-wrapper .nav-tab' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '.ncup-tab-wrapper .nav-tab' ).removeClass( 'nav-tab-active' );
		$( this ).addClass( 'nav-tab-active' );
		var tab = $( this ).data( 'tab' );
		$( '.ncup-tab-panel' ).removeClass( 'active' );
		$( '.ncup-tab-panel[data-tab="' + tab + '"]' ).addClass( 'active' );
	} );

	function ajax( action, data ) {
		return $.post( ncup.ajaxUrl, $.extend( { action: 'ncup_' + action, nonce: ncup.nonce }, data || {} ) );
	}

	function sprintf( tpl, val ) {
		return tpl.replace( '%s', val );
	}

	// ---------------- View transitions ----------------

	function showProgress() {
		isCleaningActive = true;
		$( '#ncup-scan-panel' ).hide();
		$( '#ncup-progress' ).show();
	}

	// ---------------- Polling ----------------

	function startPolling() {
		if ( polling ) {
			return;
		}
		polling = setInterval( poll, 2000 );
		poll();
	}

	function stopPolling() {
		clearInterval( polling );
		polling = null;
	}

	function poll() {
		ajax( 'status' ).done( function ( res ) {
			if ( ! res.success ) {
				return;
			}
			var s = res.data;
			if ( ! s.active ) {
				stopPolling();
				finishUi( s.last_log );
				return;
			}
			renderProgress( s );
			if ( s.stalled ) {
				handleStalled();
			}
		} );
	}

	function renderProgress( s ) {
		var $track = $( '#ncup-progress-track' );
		var catIds = Object.keys( s.totals );
		if ( $track.children().length !== catIds.length ) {
			$track.empty();
			$.each( catIds, function ( i, cat ) {
				$( '<div class="progress-bar" data-cat="' + cat + '"></div>' )
					.css( 'background-color', SEGMENT_COLORS[ i % SEGMENT_COLORS.length ] )
					.appendTo( $track );
			} );
		}
		var overallTotal = 0;
		$.each( s.totals, function ( cat, n ) {
			overallTotal += n;
		} );
		$.each( s.deleted, function ( cat, n ) {
			var pct = overallTotal ? ( n / overallTotal * 100 ) : 0;
			$track.find( '.progress-bar[data-cat="' + cat + '"]' ).css( 'width', pct + '%' );
		} );
		var parts = [];
		$.each( s.deleted, function ( cat, n ) {
			parts.push( ( ncup.categories[ cat ] || cat ) + ': ' + n + '/' + s.totals[ cat ] );
		} );
		$( '#ncup-progress-text' ).text( ncup.i18n.cleaning + ' ' + s.progress_pct + '% — ' + parts.join( ' · ' ) );
	}

	function handleStalled() {
		if ( ! autoResumeTried ) {
			autoResumeTried = true;
			ajax( 'resume' );
			return;
		}
		$( '#ncup-progress-text' ).text( ncup.i18n.stalled );
		$( '#ncup-resume-btn' ).show();
	}

	function finishUi( lastLog ) {
		isCleaningActive = false;
		var msg = ncup.i18n.error;
		if ( lastLog && 'completed' === lastLog.status ) {
			msg = sprintf( ncup.i18n.completed, lastLog.total );
		} else if ( lastLog && 'cancelled' === lastLog.status ) {
			msg = ncup.i18n.cancelled;
		}
		$( '#ncup-progress-text' ).text( msg );
		$( '#ncup-cancel-btn, #ncup-resume-btn' ).hide();
		// Reload the page for fresh counts and log.
		setTimeout( function () {
			window.location.reload();
		}, 1800 );
	}

	// Stop polling while the browser tab is hidden (avoid unnecessary requests).
	// Uses isCleaningActive rather than DOM visibility: switching to another
	// plugin tab (Settings/History/Autoload) hides #ncup-progress via
	// .ncup-tab-panel, which must NOT be mistaken for "no cleanup running".
	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			stopPolling();
		} else if ( isCleaningActive ) {
			startPolling();
		}
	} );

	// ---------------- Row-level view (Trashed Posts, Orphaned User Meta) ----------------

	var rowSelections = {}; // cat -> { mode: 'all'|'partial'|'none', ids: Set }
	var rowPanels = {};     // cat -> { page, totalPages, perPage }

	$.each( ncup.rowLevel || [], function ( i, cat ) {
		var isChecked = $( '.ncup-cat-checkbox[value="' + cat + '"]' ).is( ':checked' );
		rowSelections[ cat ] = { mode: isChecked ? 'all' : 'none', ids: new Set() };
	} );

	function sprintf2( tpl, a, b ) {
		return tpl.replace( '%1$s', a ).replace( '%2$s', b );
	}

	function sprintf3( tpl, a, b, c ) {
		return tpl.replace( '%1$s', a ).replace( '%2$s', b ).replace( '%3$s', c );
	}

	function sprintf4( tpl, a, b, c, d ) {
		return tpl.replace( '%1$s', a ).replace( '%2$s', b ).replace( '%3$s', c ).replace( '%4$s', d );
	}

	function isRowLevel( cat ) {
		return ( ncup.rowLevel || [] ).indexOf( cat ) !== -1;
	}

	function syncCategoryCheckbox( cat ) {
		var sel = rowSelections[ cat ];
		var $cb = $( '.ncup-cat-checkbox[value="' + cat + '"]' );
		$cb.prop( 'indeterminate', 'partial' === sel.mode );
		$cb.prop( 'checked', 'all' === sel.mode );
	}

	function renderRowLevelRows( cat, data ) {
		var $panel = $( '.ncup-row-panel-inner[data-cat="' + cat + '"]' );
		var totalPages = Math.max( 1, Math.ceil( data.total / data.per_page ) );
		rowPanels[ cat ] = { page: data.page, totalPages: totalPages, perPage: data.per_page };

		var sel = rowSelections[ cat ];
		var $table = $( '<table></table>' );
		$.each( data.rows, function ( i, row ) {
			var checked = 'all' === sel.mode || sel.ids.has( row.id );
			var $checkbox = $( '<input type="checkbox" class="ncup-row-checkbox" />' )
				.attr( 'data-cat', cat )
				.attr( 'data-id', row.id )
				.prop( 'checked', checked );
			var $label = $( '<td></td>' );
			if ( 'trashed_posts' === cat ) {
				$label.text( row.title + ' — ' + row.trashed_human );
			} else {
				$label.text( '#' + row.user_id + ' · ' + row.meta_key + ' · ' + row.value_preview );
			}
			$table.append( $( '<tr></tr>' ).append( $( '<td></td>' ).append( $checkbox ) ).append( $label ) );
		} );

		var $selectAll = $( '<input type="checkbox" class="ncup-row-select-all" />' )
			.attr( 'data-cat', cat )
			.prop( 'checked', 'all' === sel.mode );
		var $selectAllLabel = $( '<label class="ncup-row-panel-select-all"></label>' )
			.append( $selectAll )
			.append( ' ' + ncup.i18n.select_all + ' (' + data.total + ')' );

		var $prev = $( '<button type="button" class="button"></button>' ).text( ncup.i18n.prev_page ).prop( 'disabled', data.page <= 1 );
		var $next = $( '<button type="button" class="button"></button>' ).text( ncup.i18n.next_page ).prop( 'disabled', data.page >= totalPages );
		var $pageLabel = $( '<span></span>' ).text( sprintf2( ncup.i18n.page_of, data.page, totalPages ) );
		var $pagination = $( '<div class="ncup-row-panel-pagination"></div>' ).append( $prev ).append( $pageLabel ).append( $next );

		$prev.on( 'click', function () { fetchRowLevelPage( cat, rowPanels[ cat ].page - 1 ); } );
		$next.on( 'click', function () { fetchRowLevelPage( cat, rowPanels[ cat ].page + 1 ); } );

		$panel.empty().append( $selectAllLabel ).append( $table ).append( $pagination );
	}

	function fetchRowLevelPage( cat, page ) {
		var $panel = $( '.ncup-row-panel-inner[data-cat="' + cat + '"]' );
		$panel.text( ncup.i18n.loading_rows );
		ajax( 'list_rows', { category: cat, page: page } ).done( function ( res ) {
			if ( res.success ) {
				renderRowLevelRows( cat, res.data );
			}
		} );
	}

	$( '.ncup-row-toggle' ).on( 'click', function () {
		var $btn = $( this );
		var cat  = $btn.data( 'cat' );
		var $panelRow = $( '.ncup-row-panel[data-cat="' + cat + '"]' );
		if ( $btn.hasClass( 'is-open' ) ) {
			$btn.removeClass( 'is-open' );
			$panelRow.hide();
			return;
		}
		$btn.addClass( 'is-open' );
		$panelRow.show();
		fetchRowLevelPage( cat, ( rowPanels[ cat ] && rowPanels[ cat ].page ) || 1 );
	} );

	// Individual row checkbox: toggles that id, always moves the category to 'partial' or 'none'.
	$( document ).on( 'change', '.ncup-row-checkbox', function () {
		var cat = $( this ).data( 'cat' );
		var id  = parseInt( $( this ).data( 'id' ), 10 );
		var sel = rowSelections[ cat ];
		if ( 'all' === sel.mode ) {
			// Coming from "all" mode: start a fresh partial set from just this click.
			sel.ids = new Set();
		}
		if ( this.checked ) {
			sel.ids.add( id );
		} else {
			sel.ids.delete( id );
		}
		sel.mode = sel.ids.size > 0 ? 'partial' : 'none';
		syncCategoryCheckbox( cat );
		$( '.ncup-row-select-all[data-cat="' + cat + '"]' ).prop( 'checked', false );
	} );

	// "Select all N" inside the expanded panel.
	$( document ).on( 'change', '.ncup-row-select-all', function () {
		var cat = $( this ).data( 'cat' );
		var sel = rowSelections[ cat ];
		sel.mode = this.checked ? 'all' : 'none';
		sel.ids  = new Set();
		syncCategoryCheckbox( cat );
		$( '.ncup-row-checkbox[data-cat="' + cat + '"]' ).prop( 'checked', this.checked );
	} );

	// The category's own top-level checkbox: for row-level categories, clicking it
	// always resets to a plain all/none toggle, clearing any partial selection —
	// partial selection is only reachable via the expand panel's row checkboxes.
	$( document ).on( 'click', '.ncup-cat-checkbox', function () {
		var cat = this.value;
		if ( ! isRowLevel( cat ) ) {
			return;
		}
		rowSelections[ cat ] = { mode: this.checked ? 'all' : 'none', ids: new Set() };
		$( '.ncup-row-checkbox[data-cat="' + cat + '"]' ).prop( 'checked', this.checked );
		$( '.ncup-row-select-all[data-cat="' + cat + '"]' ).prop( 'checked', this.checked );
	} );

	// ---------------- Selection + modal ----------------

	function selectedCategories() {
		var cats = [];
		$( '.ncup-cat-checkbox' ).each( function () {
			var cat = this.value;
			if ( isRowLevel( cat ) ) {
				if ( 'none' !== rowSelections[ cat ].mode ) {
					cats.push( cat );
				}
			} else if ( this.checked ) {
				cats.push( cat );
			}
		} );
		return cats;
	}

	function categorySelectedCount( cat ) {
		if ( isRowLevel( cat ) && 'partial' === rowSelections[ cat ].mode ) {
			return rowSelections[ cat ].ids.size;
		}
		var count = $( '.ncup-count[data-cat="' + cat + '"]' ).text().replace( /\D/g, '' );
		return parseInt( count, 10 ) || 0;
	}

	function selectedTotal() {
		var total = 0;
		$.each( selectedCategories(), function ( i, cat ) {
			total += categorySelectedCount( cat );
		} );
		return total;
	}

	function selectedIdsPayload() {
		var payload = {};
		$.each( selectedCategories(), function ( i, cat ) {
			if ( isRowLevel( cat ) && 'partial' === rowSelections[ cat ].mode ) {
				payload[ cat ] = Array.from( rowSelections[ cat ].ids );
			}
		} );
		return payload;
	}

	$( '#ncup-clean-btn' ).on( 'click', function () {
		var cats = selectedCategories();
		if ( ! cats.length ) {
			window.alert( ncup.i18n.nothing_selected );
			return;
		}
		// Populate the modal: row count, high-risk warning, partial-selection info, Nota CTA.
		$( '#ncup-modal-count' ).text( sprintf( ncup.i18n.confirm_title, selectedTotal().toLocaleString() ) );
		var hasHigh = $( '.ncup-cat-checkbox:checked[data-risk="high"]' ).length > 0;
		$( '#ncup-modal-highrisk' ).text( ncup.i18n.high_risk_line ).toggle( hasHigh );

		var $partialInfo = $( '#ncup-modal-partial-info' ).empty();
		$.each( cats, function ( i, cat ) {
			if ( isRowLevel( cat ) && 'partial' === rowSelections[ cat ].mode ) {
				var total = parseInt( $( '.ncup-count[data-cat="' + cat + '"]' ).text().replace( /\D/g, '' ), 10 ) || 0;
				var line  = sprintf2( ncup.i18n.selected_of_total, rowSelections[ cat ].ids.size, total );
				$partialInfo.append( $( '<p></p>' ).text( ( ncup.categories[ cat ] || cat ) + ' — ' + line ) );
			}
		} );

		var backupLabels = {
			active: ncup.i18n.backup_active,
			inactive: ncup.i18n.backup_inactive,
			missing: ncup.i18n.backup_missing
		};
		$( '#ncup-modal-backup' ).text( backupLabels[ ncup.nota.state ] ).attr( 'href', ncup.nota.url );
		$( '#ncup-modal-proceed' ).text( ncup.i18n.clean_anyway );
		$( '#ncup-modal-cancel' ).text( ncup.i18n.cancel );
		$( '#ncup-modal' ).css( 'display', 'flex' );
	} );

	$( '#ncup-modal-cancel' ).on( 'click', function () {
		$( '#ncup-modal' ).hide();
	} );

	$( '#ncup-modal-proceed' ).on( 'click', function () {
		$( '#ncup-modal' ).hide();
		autoResumeTried = false;
		ajax( 'start', {
			categories: selectedCategories(),
			keep_revisions: $( '#ncup-keep-revisions' ).val() || 0,
			wc_log_days: $( '#ncup-wc-log-days' ).val() || 30,
			selected_ids: selectedIdsPayload()
		} ).done( function ( res ) {
			if ( ! res.success ) {
				window.alert( res.data && res.data.message ? res.data.message : ncup.i18n.error );
				return;
			}
			showProgress();
			startPolling();
		} ).fail( function () {
			window.alert( ncup.i18n.error );
		} );
	} );

	// ---------------- Cancel / resume ----------------

	$( '#ncup-cancel-btn' ).on( 'click', function () {
		ajax( 'cancel' );
	} );

	$( '#ncup-resume-btn' ).on( 'click', function () {
		$( this ).hide();
		ajax( 'resume' );
	} );

	// ---------------- Re-scan ----------------

	$( '#ncup-rescan-btn' ).on( 'click', function () {
		$( this ).prop( 'disabled', true ).text( ncup.i18n.scanning );
		ajax( 'scan' ).always( function () {
			window.location.reload();
		} );
	} );

	// ---------------- Keep-revisions field sync ----------------

	// The "keep N revisions" value appears in two places (the scan row and
	// the Settings card). Without this, editing one and cleaning via the
	// other silently sends the stale value and overwrites the saved setting.
	$( '#ncup-keep-revisions, #ncup-settings-keep' ).on( 'input', function () {
		$( '#ncup-keep-revisions, #ncup-settings-keep' ).not( this ).val( this.value );
	} );

	// The WooCommerce "keep logs newer than N days" value appears in two places
	// (the Clean tab row and the Settings card) for the same reason as keep-revisions above.
	$( '#ncup-wc-log-days, #ncup-settings-wc-log-days' ).on( 'input', function () {
		$( '#ncup-wc-log-days, #ncup-settings-wc-log-days' ).not( this ).val( this.value );
	} );

	// ---------------- Table health ----------------

	var $tableModalTrigger = null;

	$( '.ncup-table-optimize-btn' ).on( 'click', function () {
		$tableModalTrigger = $( this );
		var table = $( this ).data( 'table' );
		$( '#ncup-table-modal-title' ).text( sprintf( ncup.i18n.confirm_optimize_title, table ) );
		$( '#ncup-table-modal-warning' ).text( ncup.i18n.table_optimize_warning );
		var backupLabels = {
			active: ncup.i18n.backup_active,
			inactive: ncup.i18n.backup_inactive,
			missing: ncup.i18n.backup_missing
		};
		$( '#ncup-table-modal-backup' ).text( backupLabels[ ncup.nota.state ] ).attr( 'href', ncup.nota.url );
		$( '#ncup-table-modal-proceed' ).text( ncup.i18n.optimize_anyway );
		$( '#ncup-table-modal-cancel' ).text( ncup.i18n.cancel );
		$( '#ncup-table-modal' ).css( 'display', 'flex' );
	} );

	$( '#ncup-table-modal-cancel' ).on( 'click', function () {
		$( '#ncup-table-modal' ).hide();
	} );

	$( '#ncup-table-modal-proceed' ).on( 'click', function () {
		$( '#ncup-table-modal' ).hide();
		var $btn   = $tableModalTrigger;
		var table  = $btn.data( 'table' );
		var $row   = $btn.closest( 'tr' );
		var originalText = $btn.text();
		ajax( 'table_optimize', { table: table } ).done( function ( res ) {
			if ( res.success ) {
				$row.find( '.ncup-table-overhead' ).text( '—' );
				$btn.prop( 'disabled', true ).text( ncup.i18n.optimized );
				setTimeout( function () {
					$btn.prop( 'disabled', false ).text( originalText );
				}, 2000 );
			} else {
				window.alert( res.data && res.data.message ? res.data.message : ncup.i18n.error );
			}
		} ).fail( function () {
			window.alert( ncup.i18n.error );
		} );
	} );

	// ---------------- Settings ----------------

	$( '#ncup-settings-form' ).on( 'submit', function ( e ) {
		e.preventDefault();
		ajax( 'save_settings', {
			weekly_enabled: $( '#ncup-weekly-enabled' ).is( ':checked' ) ? 1 : '',
			keep_revisions: $( '#ncup-settings-keep' ).val() || 0,
			wc_log_days: $( '#ncup-settings-wc-log-days' ).val() || 30
		} ).done( function ( res ) {
			window.alert( res.success ? ncup.i18n.saved : ncup.i18n.error );
		} );
	} );

	// ---------------- Unused Options ----------------

	var optionsScanTimer  = null;
	var optionsScanActive = false;

	function startOptionsScanPolling() {
		if ( optionsScanActive ) {
			return;
		}
		optionsScanActive = true;
		pollOptionsScan();
	}

	function stopOptionsScanPolling() {
		optionsScanActive = false;
		clearTimeout( optionsScanTimer );
		optionsScanTimer = null;
	}

	function pollOptionsScan() {
		// Calls options_scan_resume (not options_scan_status) so the browser
		// itself drives each chunk forward — this scan is always started by
		// an admin watching the page, so there is no need to depend on
		// WP-Cron's spawn_cron() to advance between chunks. Harmless no-op
		// when no scan is currently running (also used to show the last
		// cached result on initial page load).
		//
		// Uses a self-rescheduling setTimeout (not setInterval): each call
		// now advances a chunk (a write), not just reads status, so the next
		// call must wait for the previous one to finish rather than firing
		// on a fixed clock — otherwise two overlapping calls could race on
		// the same scan state.
		ajax( 'options_scan_resume' ).done( function ( res ) {
			if ( ! res.success ) {
				return;
			}
			var s = res.data;
			if ( s.active ) {
				optionsScanActive = true;
				$( '#ncup-options-scan-summary' ).text( ncup.i18n.options_scan_scanning + ' ' + s.progress_pct + '%' );
				$( '#ncup-options-scan-progress-track' ).show();
				$( '#ncup-options-scan-progress-bar' ).css( 'width', s.progress_pct + '%' );
				$( '#ncup-options-scan-current' ).text( s.current ? sprintf( ncup.i18n.options_scan_current, s.current ) : '' );
				$( '#ncup-options-scan-btn' ).prop( 'disabled', true );
				$( '#ncup-options-scan-stop-btn' ).show();
				// No artificial delay: each call already does a full
				// time-budgeted chunk of real work server-side, so the
				// natural round-trip time is the only pacing needed.
				optionsScanTimer = setTimeout( pollOptionsScan, 0 );
				return;
			}
			stopOptionsScanPolling();
			renderOptionsScanResult( s.result );
		} );
	}

	function renderOptionsScanResult( result ) {
		var $summary        = $( '#ncup-options-scan-summary' );
		var $table          = $( '#ncup-options-scan-table' );
		var $tbody          = $( '#ncup-options-scan-tbody' ).empty();
		var $footer         = $( '#ncup-options-scan-footer' );
		var $earlyExit      = $( '#ncup-options-scan-early-exit' );
		var $deleteControls = $( '#ncup-options-delete-controls' );

		$( '#ncup-options-scan-progress-track' ).hide();
		$( '#ncup-options-scan-current' ).text( '' );
		$( '#ncup-options-scan-btn' ).prop( 'disabled', false );
		$( '#ncup-options-scan-stop-btn' ).hide().prop( 'disabled', false );
		$( '#ncup-options-select-all' ).prop( 'checked', false );

		if ( ! result ) {
			$summary.text( ncup.i18n.options_scan_never );
			$table.hide();
			$footer.text( '' );
			$earlyExit.text( '' );
			$deleteControls.hide();
			return;
		}

		var rows = [];
		$.each( result.not_found, function ( i, item ) {
			rows.push( { name: item.name, value_preview: item.value_preview, note: ncup.i18n.options_note_not_found, deletable: true } );
		} );
		$.each( result.inactive_only, function ( i, item ) {
			rows.push( { name: item.name, value_preview: item.value_preview, note: ncup.i18n.options_note_inactive, deletable: false } );
		} );

		var hasDeletable = false;

		if ( ! rows.length ) {
			$summary.text( ncup.i18n.options_scan_none_found );
			$table.hide();
		} else {
			$summary.text( '' );
			$.each( rows, function ( i, row ) {
				var $tr    = $( '<tr></tr>' );
				var $check = $( '<td></td>' );
				if ( row.deletable ) {
					hasDeletable = true;
					$check.append(
						$( '<input type="checkbox" class="ncup-option-delete-checkbox" />' )
							.val( row.name )
							.on( 'change', updateOptionsDeleteButtonState )
					);
				}
				var $name = $( '<td></td>' ).append( $( '<code></code>' ).text( row.name ) );
				// Value preview is a truncated, plain-text-only rendering of
				// the raw option_value — always via .text(), never .html(),
				// and never unserialized anywhere (see with_value_previews()
				// on the PHP side for why).
				if ( row.value_preview ) {
					$name.append( $( '<br>' ) ).append( $( '<code class="ncup-value-preview"></code>' ).text( row.value_preview ) );
				}
				var $note = $( '<td></td>' ).text( row.note );
				$tr.append( $check ).append( $name ).append( $note );
				$tbody.append( $tr );
			} );
			$table.show();
		}

		$deleteControls.toggle( hasDeletable );
		updateOptionsDeleteButtonState();

		$footer.text( sprintf4( ncup.i18n.options_scan_footer, result.files_scanned, result.plugins_count, result.themes_count, result.scanned_ago ) );

		if ( result.files_total && result.files_scanned < result.files_total ) {
			$earlyExit.text( sprintf( ncup.i18n.options_scan_early_exit, result.files_total ) );
		} else {
			$earlyExit.text( '' );
		}
	}

	function updateOptionsDeleteButtonState() {
		var checked = $( '.ncup-option-delete-checkbox:checked' ).length;
		$( '#ncup-options-delete-btn' )
			.prop( 'disabled', 0 === checked )
			.text( sprintf( ncup.i18n.options_delete_btn_label, checked ) );
	}

	$( document ).on( 'change', '#ncup-options-select-all', function () {
		$( '.ncup-option-delete-checkbox' ).prop( 'checked', this.checked );
		updateOptionsDeleteButtonState();
	} );

	$( '#ncup-options-delete-btn' ).on( 'click', function () {
		var names = $( '.ncup-option-delete-checkbox:checked' ).map( function () {
			return this.value;
		} ).get();
		if ( ! names.length ) {
			return;
		}
		$( '#ncup-options-delete-modal' ).data( 'names', names );
		$( '#ncup-options-delete-modal-title' ).text( sprintf( ncup.i18n.options_delete_confirm_title, names.length ) );
		var backupLabels = {
			active: ncup.i18n.backup_active,
			inactive: ncup.i18n.backup_inactive,
			missing: ncup.i18n.backup_missing
		};
		$( '#ncup-options-delete-modal-backup' ).text( backupLabels[ ncup.nota.state ] ).attr( 'href', ncup.nota.url );
		$( '#ncup-options-delete-modal-proceed' ).text( ncup.i18n.options_delete_anyway );
		$( '#ncup-options-delete-modal-cancel' ).text( ncup.i18n.cancel );
		$( '#ncup-options-delete-modal' ).css( 'display', 'flex' );
	} );

	$( '#ncup-options-delete-modal-cancel' ).on( 'click', function () {
		$( '#ncup-options-delete-modal' ).hide();
	} );

	$( '#ncup-options-delete-modal-proceed' ).on( 'click', function () {
		var names = $( '#ncup-options-delete-modal' ).data( 'names' ) || [];
		$( '#ncup-options-delete-modal' ).hide();
		ajax( 'options_delete', { names: names } ).done( function ( res ) {
			if ( ! res.success ) {
				window.alert( res.data && res.data.message ? res.data.message : ncup.i18n.error );
				return;
			}
			var deleted = ( res.data && res.data.deleted ) || [];
			$.each( deleted, function ( i, name ) {
				$( '.ncup-option-delete-checkbox' ).filter( function () {
					return this.value === name;
				} ).closest( 'tr' ).remove();
			} );
			$( '#ncup-options-select-all' ).prop( 'checked', false );
			$( '#ncup-options-delete-controls' ).toggle( $( '.ncup-option-delete-checkbox' ).length > 0 );
			updateOptionsDeleteButtonState();
		} ).fail( function () {
			window.alert( ncup.i18n.error );
		} );
	} );

	$( '#ncup-options-scan-btn' ).on( 'click', function () {
		var $btn = $( this ).prop( 'disabled', true );
		// Immediate feedback — step_init() itself can take a moment on sites
		// with many plugins (it walks the whole installed codebase to build
		// the file list before the first progress update is even possible).
		$( '#ncup-options-scan-table' ).hide();
		$( '#ncup-options-scan-summary' ).text( ncup.i18n.options_scan_preparing );
		ajax( 'options_scan_start' ).done( function ( res ) {
			if ( ! res.success ) {
				window.alert( res.data && res.data.message ? res.data.message : ncup.i18n.error );
				$btn.prop( 'disabled', false );
				return;
			}
			// Stays disabled while the scan runs — renderOptionsScanResult() re-enables it on completion.
			startOptionsScanPolling();
		} ).fail( function () {
			window.alert( ncup.i18n.error );
			$btn.prop( 'disabled', false );
		} );
	} );

	$( '#ncup-options-scan-stop-btn' ).on( 'click', function () {
		$( this ).prop( 'disabled', true );
		ajax( 'options_scan_cancel' );
		// No local state change needed here — the polling loop already in
		// flight will see active: false on its next tick (once the running
		// process_chunk()/resume() call notices the cancel flag) and call
		// renderOptionsScanResult(), which re-hides this button.
	} );

	// Show the last cached result (if any) on initial page load. This calls
	// options_scan_resume rather than starting a new scan — if one happens
	// to already be active (e.g. started from another browser tab), it's a
	// harmless resume and polling continues normally; otherwise it's a
	// single no-op round trip that just returns the cached result.
	startOptionsScanPolling();

	// ---------------- Page load ----------------

	// If a cleanup is already running when the page loads, jump straight to the progress view.
	if ( ncup.active ) {
		showProgress();
		startPolling();
	}
} )( jQuery );
