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

	// ---------------- Selection + modal ----------------

	function selectedCategories() {
		return $( '.ncup-cat-checkbox:checked' ).map( function () {
			return this.value;
		} ).get();
	}

	function selectedTotal() {
		var total = 0;
		$( '.ncup-cat-checkbox:checked' ).each( function () {
			var count = $( '.ncup-count[data-cat="' + this.value + '"]' ).text().replace( /\D/g, '' );
			total += parseInt( count, 10 ) || 0;
		} );
		return total;
	}

	$( '#ncup-clean-btn' ).on( 'click', function () {
		var cats = selectedCategories();
		if ( ! cats.length ) {
			window.alert( ncup.i18n.nothing_selected );
			return;
		}
		// Populate the modal: row count, high-risk warning, Nota CTA.
		$( '#ncup-modal-count' ).text( sprintf( ncup.i18n.confirm_title, selectedTotal().toLocaleString() ) );
		var hasHigh = $( '.ncup-cat-checkbox:checked[data-risk="high"]' ).length > 0;
		$( '#ncup-modal-highrisk' ).text( ncup.i18n.high_risk_line ).toggle( hasHigh );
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
			keep_revisions: $( '#ncup-keep-revisions' ).val() || 0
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
			keep_revisions: $( '#ncup-settings-keep' ).val() || 0
		} ).done( function ( res ) {
			window.alert( res.success ? ncup.i18n.saved : ncup.i18n.error );
		} );
	} );

	// ---------------- Page load ----------------

	// If a cleanup is already running when the page loads, jump straight to the progress view.
	if ( ncup.active ) {
		showProgress();
		startPolling();
	}
} )( jQuery );
