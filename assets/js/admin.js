(function ($) {
	'use strict';

	$(document).ready(function () {
		// Radio Card Decision Mode switching (Comments & Posts).
		$('.hl-radio-cards input[type="radio"]').on('change', function () {
			var $group = $(this).closest('.hl-radio-cards');
			var modeGroup = $group.data('mode-group');
			var val = $(this).val();

			$group.find('.hl-radio-card').removeClass('is-selected');
			$(this).closest('.hl-radio-card').addClass('is-selected');

			if (modeGroup === 'comments') {
				$('#hl-comments-flagged-panel').toggle(val === 'flagged');
				$('#hl-comments-category-panel').toggle(val === 'category');
			} else if (modeGroup === 'posts') {
				$('#hl-posts-flagged-panel').toggle(val === 'flagged');
				$('#hl-posts-category-panel').toggle(val === 'category');
			}
		});

		// Test saved API connection via AJAX.
		$('#hl-test-saved-key-btn').on('click', function () {
			var $btn = $(this);
			var $out = $('#hl-test-result');

			$btn.prop('disabled', true);
			$out
				.removeClass('is-success is-error')
				.text(harislabModAdmin.i18n.testing)
				.show();

			$.post(harislabModAdmin.ajaxUrl, {
				action: 'harislab_test_connection',
				nonce: harislabModAdmin.nonce
			})
				.done(function (resp) {
					if (resp && resp.success) {
						$out
							.addClass('is-success')
							.text(harislabModAdmin.i18n.connected + ' (Verdict: ' + resp.data.verdict + ')');
					} else {
						var msg = resp && resp.data && resp.data.message ? resp.data.message : 'Unknown error';
						$out.addClass('is-error').text(harislabModAdmin.i18n.failed + ' ' + msg);
					}
				})
				.fail(function () {
					$out.addClass('is-error').text(harislabModAdmin.i18n.failed + ' Network error');
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});

		// Manual post re-scan button in Post Editor meta box.
		$(document).on('click', '.harislab-rescan-post-btn', function () {
			var $btn = $(this);
			var $status = $btn.siblings('.harislab-rescan-status');
			var postId = $btn.data('post-id');
			var nonce = $btn.data('nonce');

			$btn.prop('disabled', true);
			$status.text(harislabModAdmin.i18n.rescanning);

			$.post(harislabModAdmin.ajaxUrl, {
				action: 'harislab_rescan_post',
				post_id: postId,
				nonce: nonce
			})
				.done(function (resp) {
					if (resp && resp.success) {
						$status.text(harislabModAdmin.i18n.rescanDone);
						window.location.reload();
					} else {
						var msg = resp && resp.data && resp.data.message ? resp.data.message : 'Error';
						$status.text(harislabModAdmin.i18n.rescanFailed + ' ' + msg);
						$btn.prop('disabled', false);
					}
				})
				.fail(function () {
					$status.text(harislabModAdmin.i18n.rescanFailed + ' Network error');
					$btn.prop('disabled', false);
				});
		});

		// Category Enable/Disable toggle in Category Rules.
		$(document).on('change', '.hl-cat-toggle', function () {
			var $row = $(this).closest('.hl-rule-row');
			var enabled = $(this).is(':checked');
			$row.toggleClass('is-disabled', !enabled);
			$row.find('.hl-cat-disabled-tag').toggle(!enabled);
			$row.find('.hl-select').attr('tabindex', enabled ? null : '-1');
		});

		// Existing Content Batch Scanner Modal.
		var scanCancelled = false;
		var scanRunning = false;

		function closeScanModal() {
			scanCancelled = true;
			scanRunning = false;
			$('#hl-scan-modal').fadeOut(150);
		}

		$('#hl-scan-cancel-btn, #hl-scan-close-x, #hl-scan-done-btn').on('click', closeScanModal);

		$(document).on('click', '.hl-start-existing-scan', function () {
			var scanType = $(this).data('scan-type'); // 'comments' or 'posts'
			var isPosts = scanType === 'posts';

			scanCancelled = false;
			scanRunning = true;

			var totals = {
				total: 0,
				processed: 0,
				safe: 0,
				pending: 0,
				spam: 0,
				blocked: 0
			};

			$('#hl-scan-modal-title').text(isPosts ? 'Moderating Existing Posts' : 'Moderating Existing Comments');
			$('#hl-stat-spam-label').text(isPosts ? 'Draft' : 'Spam');
			$('#hl-scan-status-text').text(isPosts ? 'Counting unscanned posts...' : 'Counting unscanned comments...');
			$('#hl-scan-progress-fill').css('width', '0%');
			$('#hl-scan-progress-count').text('0 / 0');
			$('#hl-scan-progress-pct').text('0%');
			$('#hl-stat-safe, #hl-stat-pending, #hl-stat-spam, #hl-stat-blocked').text('0');
			$('#hl-scan-error-box').hide().text('');
			$('#hl-scan-cancel-btn').show();
			$('#hl-scan-done-btn').hide();
			$('#hl-scan-modal').fadeIn(150);

			function updateUI() {
				var pct = totals.total > 0 ? Math.min(100, Math.round((totals.processed / totals.total) * 100)) : 100;
				$('#hl-scan-progress-fill').css('width', pct + '%');
				$('#hl-scan-progress-count').text(totals.processed + ' / ' + totals.total);
				$('#hl-scan-progress-pct').text(pct + '%');
				$('#hl-stat-safe').text(totals.safe);
				$('#hl-stat-pending').text(totals.pending);
				$('#hl-stat-spam').text(totals.spam);
				$('#hl-stat-blocked').text(totals.blocked);
			}

			function finishScan(message) {
				scanRunning = false;
				$('#hl-scan-status-text').text(message);
				$('#hl-scan-cancel-btn').hide();
				$('#hl-scan-done-btn').show();
			}

			function runNextBatch() {
				if (scanCancelled || !scanRunning) {
					return;
				}

				$.post(harislabModAdmin.ajaxUrl, {
					action: 'harislab_scan_existing_batch',
					nonce: harislabModAdmin.nonce,
					type: scanType
				})
					.done(function (resp) {
						if (scanCancelled) {
							return;
						}
						if (!resp || !resp.success) {
							var errMsg = resp && resp.data && resp.data.message ? resp.data.message : 'Scan failed.';
							$('#hl-scan-error-box').text(errMsg).show();
							finishScan('Scan stopped due to an error.');
							return;
						}

						var d = resp.data;
						totals.processed += d.processed || 0;
						totals.safe += d.safe || 0;
						totals.pending += d.pending || 0;
						totals.spam += d.spam || 0;
						totals.blocked += d.blocked || 0;

						if (totals.processed > totals.total) {
							totals.total = totals.processed;
						}
						updateUI();

						if (d.done || totals.processed >= totals.total) {
							$('#hl-scan-progress-fill').css('width', '100%');
							$('#hl-scan-progress-pct').text('100%');
							finishScan(isPosts ? 'All unscanned posts have been moderated.' : 'All unscanned comments have been moderated.');
							return;
						}

						runNextBatch();
					})
					.fail(function () {
						if (scanCancelled) {
							return;
						}
						$('#hl-scan-error-box').text('Network or server error while scanning batch.').show();
						finishScan('Scan interrupted.');
					});
			}

			$.post(harislabModAdmin.ajaxUrl, {
				action: 'harislab_count_unscanned',
				nonce: harislabModAdmin.nonce,
				type: scanType
			})
				.done(function (resp) {
					if (scanCancelled) {
						return;
					}
					if (!resp || !resp.success) {
						var msg = resp && resp.data && resp.data.message ? resp.data.message : 'Unable to count items.';
						$('#hl-scan-error-box').text(msg).show();
						finishScan('Could not start scan.');
						return;
					}

					totals.total = resp.data.total || 0;
					updateUI();

					if (totals.total === 0) {
						finishScan(isPosts ? 'All existing posts are already scanned.' : 'All existing comments are already scanned.');
						return;
					}

					$('#hl-scan-status-text').text('Found ' + totals.total + ' unscanned ' + (isPosts ? 'posts' : 'comments') + '. Scanning with HarisLab AI...');
					runNextBatch();
				})
				.fail(function () {
					$('#hl-scan-error-box').text('Network error while counting unscanned items.').show();
					finishScan('Could not start scan.');
				});
		});

		// Gutenberg Block Editor: show blocked moderation notice immediately after REST save.
		if (typeof wp !== 'undefined' && wp.data && wp.data.select && wp.data.dispatch) {
			var editorSelect = wp.data.select('core/editor');
			if (editorSelect) {
				var wasSaving = false;
				wp.data.subscribe(function () {
					var isSaving = editorSelect.isSavingPost();
					var isAutosaving = editorSelect.isAutosavingPost();

					if (wasSaving && !isSaving && !isAutosaving) {
						var postId = editorSelect.getCurrentPostId();
						if (postId) {
							$.post(harislabModAdmin.ajaxUrl, {
								action: 'harislab_get_post_notice',
								nonce: harislabModAdmin.nonce,
								post_id: postId
							}).done(function (resp) {
								if (resp && resp.success && resp.data && resp.data.blocked && resp.data.message) {
									wp.data.dispatch('core/notices').createErrorNotice(
										resp.data.message,
										{ id: 'harislab-blocked-notice', isDismissible: true }
									);
								} else {
									wp.data.dispatch('core/notices').removeNotice('harislab-blocked-notice');
								}
							});
						}
					}

					wasSaving = isSaving && !isAutosaving;
				});
			}
		}

		// Smooth FAQ accordion toggle.
		$(document).on('click', '.hl-faq-trigger', function () {
			var $item = $(this).closest('.hl-faq-item');
			var isOpen = $item.hasClass('is-open');
			$item.toggleClass('is-open', !isOpen);
			$(this).attr('aria-expanded', !isOpen ? 'true' : 'false');
		});

		// Dismiss remote announcement banner and persist public_key.
		$(document).on('click', '.hl-announcement-dismiss', function () {
			var $btn = $(this);
			var publicKey = $btn.data('public-key');
			$('#hl-announcement-banner').fadeOut(150);

			if (publicKey) {
				$.post(harislabModAdmin.ajaxUrl, {
					action: 'harislab_dismiss_announcement',
					nonce: harislabModAdmin.nonce,
					public_key: publicKey
				});
			}
		});
	});
})(jQuery);
