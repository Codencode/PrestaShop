/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import DeleteImageTypeRowActionExtension
  from '@components/grid/extension/action/row/image_type/delete-image-type-row-action-extension';
import ConfirmModal from '@components/modal/confirm-modal';
import ThumbnailRegenerator, {ThumbnailRegenerationState} from './thumbnail-regenerator';

const {$} = window;

$(() => {
  // Init image type grid
  const grid = new window.prestashop.component.Grid('image_type');
  grid.addExtension(new window.prestashop.component.GridExtensions.FiltersResetExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.ReloadListExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.ExportToSqlManagerExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.SortingExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.LinkRowActionExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.SubmitBulkActionExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.BulkActionCheckboxExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.FiltersSubmitButtonEnablerExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.ChoiceExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.ColumnTogglingExtension());
  grid.addExtension(new window.prestashop.component.GridExtensions.SubmitRowActionExtension());
  grid.addExtension(new DeleteImageTypeRowActionExtension());

  // Regenerate thumbnails system
  const $regenerateThumbnailsForm = $('form[name=regenerate_thumbnails]');
  const $regenerateThumbnailsButton = $('#regenerate-thumbnails-button');
  const $selectImage = $('#regenerate_thumbnails_image');
  const $selectImageType = $('#regenerate_thumbnails_image-type');
  const $parentImageFormat = $selectImageType.parents('.form-group');
  const formatsByTypes = $selectImage.data('formats');

  // First hide the image format select
  $parentImageFormat.hide();

  // On image type change, show the image format by the type selected
  $selectImage.on('change', () => {
    const selectedImage: string = ($selectImage.val() ?? 'all').toString();

    // Reset format selector
    $selectImageType.val(0);
    $selectImageType.children('option').hide();

    // If all is selected, hide the format selector
    if (selectedImage === 'all') {
      $parentImageFormat.hide();
    } else {
      // Else show the format selector...
      $parentImageFormat.show();
      // and the formats by the type selected
      formatsByTypes[selectedImage].forEach((formatId: number) => {
        $selectImageType.children(`option[value="${formatId}"]`).show();
      });
      // Don't forget to show the "all" option
      $selectImageType.children('option[value="0"]').show();
    }
  });

  const $progressModal = $('#thumbnail-regeneration-progress');
  const $labels = $progressModal.find('.js-thumbnail-labels');
  const domains: Record<string, string> = $labels.data('domain-labels');
  const phases: Record<string, string> = $labels.data('phase-labels');
  const $bar = $progressModal.find('.progress-bar');
  const $status = $progressModal.find('.js-thumbnail-status');
  const $stop = $progressModal.find('.js-stop-thumbnail-regeneration');
  const $close = $progressModal.find('.js-close-thumbnail-regeneration');
  const regenerator = new ThumbnailRegenerator({
    startUrl: $regenerateThumbnailsForm.data('start-url'),
    batchUrl: $regenerateThumbnailsForm.data('batch-url'),
    cancelUrl: $regenerateThumbnailsForm.data('cancel-url'),
    token: $regenerateThumbnailsForm.data('token'),
    technicalError: $regenerateThumbnailsForm.data('technical-error'),
  });
  const beforeUnload = (event: BeforeUnloadEvent): void => {
    event.preventDefault();
    // Legacy compatibility; the browser supplies the displayed message.
    event.returnValue = ' ';
  };
  let confirming = false;
  let cancellingPrevious = false;
  let cancellableRunId: string | null = null;
  let $enabledControls: JQuery;
  const showStatus = (message: string, type: string): void => {
    $status.removeClass('d-none alert-info alert-success alert-warning alert-danger')
      .addClass(`alert-${type}`).text(message);
  };
  const showPhase = (domain: string, phase: string): void => {
    const label = phases[phase] ?? '';
    $progressModal.find('.js-thumbnail-phase').text(domains[domain] ? `${domains[domain]} — ${label}` : label);
    $progressModal.find('.progress-details-text').text(label);
  };

  regenerator.on('started', (cancelling = false) => {
    window.addEventListener('beforeunload', beforeUnload);
    cancellingPrevious = cancelling;
    $enabledControls = $regenerateThumbnailsForm.find(':input:enabled');
    $enabledControls.prop('disabled', true);
    if (cancellingPrevious) {
      return;
    }
    $status.removeClass('alert-info alert-success alert-warning alert-danger').addClass('d-none').text('');
    showPhase('', 'prepare');
    $bar.css('width', '0%').removeClass('progress-bar-animated').removeAttr('aria-valuenow')
      .attr({'aria-valuemin': 0, 'aria-valuemax': 100}).find('span').text('');
    $close.addClass('d-none');
    $stop.removeClass('d-none').prop('disabled', false);
    $progressModal.modal('show');
  });
  regenerator.on('phaseStarted', (domain: string, phase: string) => {
    if (cancellingPrevious) {
      return;
    }
    showPhase(domain, phase);
    $bar.css('width', '100%').addClass('progress-bar-animated')
      .removeAttr('aria-valuenow').find('span').text('');
  });
  regenerator.on('progress', (state: ThumbnailRegenerationState) => {
    if (cancellingPrevious) {
      return;
    }
    showPhase(state.domain, state.phase);
    const percent = state.total > 0 ? Math.min(100, Math.max(0, (state.processed / state.total) * 100)) : 100;
    $bar.css('width', `${percent}%`)
      .toggleClass('progress-bar-animated', state.total === 0 && state.status === 'running');
    if (state.total > 0) {
      $bar.attr({'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': percent});
    } else {
      $bar.removeAttr('aria-valuenow');
    }
    $bar.find('span').text(state.total > 0 ? `${state.processed}/${state.total}` : phases[state.phase]);
  });
  regenerator.on('stopping', () => {
    if (cancellingPrevious) {
      return;
    }
    $stop.prop('disabled', true);
    showStatus($labels.data('stopping'), 'info');
  });
  regenerator.on('finished', () => {
    showStatus($labels.data('success'), 'success');
    ($regenerateThumbnailsForm.get(0) as HTMLFormElement).reset();
    $selectImage.trigger('change');
  });
  regenerator.on('cancelled', () => {
    if (cancellingPrevious) {
      window.showSuccessMessage($labels.data('cancelled'));
    } else {
      showStatus($labels.data('cancelled'), 'warning');
    }
  });
  regenerator.on('failed', (message: string) => {
    if (cancellingPrevious) {
      window.showErrorMessage(message);
    } else {
      showStatus(message, 'danger');
    }
  });
  regenerator.on('conflict', (runId: string) => {
    confirming = true;
    cancellableRunId = runId;
  });
  regenerator.on('settled', () => {
    window.removeEventListener('beforeunload', beforeUnload);
    $enabledControls.prop('disabled', false);
    if (cancellingPrevious) {
      cancellingPrevious = false;
      return;
    }
    $bar.removeClass('progress-bar-animated');
    $stop.addClass('d-none');
    $close.removeClass('d-none');
    if (cancellableRunId !== null) {
      const runId = cancellableRunId;
      cancellableRunId = null;
      const hideProgress = (): void => { $progressModal.modal('hide'); };
      $progressModal.one('hidden.bs.modal', () => {
        $progressModal.off('shown.bs.modal', hideProgress);
        let confirmed = false;
        const modal = new ConfirmModal({
          id: 'regeneration-cancel-confirm-modal',
          confirmTitle: $regenerateThumbnailsForm.data('cancel-title'),
          confirmMessage: $regenerateThumbnailsForm.data('cancel-message'),
          closeButtonLabel: $regenerateThumbnailsForm.data('cancel-keep'),
          confirmButtonLabel: $regenerateThumbnailsForm.data('cancel-apply'),
          closable: true,
          confirmCallback: () => { confirmed = true; },
          closeCallback: () => {
            confirming = false;
            if (confirmed) {
              void regenerator.cancel(runId);
            }
          },
        });
        modal.show();
      });
      // Bootstrap ignores hide while the opening transition is still running.
      $progressModal.one('shown.bs.modal', hideProgress);
      hideProgress();
    }
  });
  $stop.on('click', () => regenerator.stop());
  $close.on('click', () => $progressModal.modal('hide'));
  $progressModal.on('hide.bs.modal', (event) => {
    if (regenerator.isRunning()) {
      event.preventDefault();
    }
  });

  $regenerateThumbnailsForm.on('submit', (event) => {
    event.preventDefault();
    if (confirming || regenerator.isRunning()) {
      return;
    }
    confirming = true;
    let confirmed = false;

    const modal = new ConfirmModal(
      {
        id: 'regeneration-confirm-modal',
        confirmTitle: $regenerateThumbnailsButton.data('confirm-title'),
        confirmMessage: $regenerateThumbnailsButton.data('confirm-message'),
        closeButtonLabel: $regenerateThumbnailsButton.data('confirm-cancel'),
        confirmButtonLabel: $regenerateThumbnailsButton.data('confirm-apply'),
        closable: true,
        confirmCallback: () => { confirmed = true; },
        closeCallback: () => {
          confirming = false;
          if (confirmed) {
            // Wait for the confirmation modal to close before opening progress.
            void regenerator.start($regenerateThumbnailsForm.serializeArray());
          }
        },
      },
    );
    modal.show();
  });
});
