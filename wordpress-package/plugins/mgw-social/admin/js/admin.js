(function ($) {
  'use strict';

  var mediaFrame = null;
  var activeCard = null;

  function httpsUrl(url) {
    if (!url) {
      return '';
    }
    if (url.indexOf('http://') === 0) {
      return 'https://' + url.slice(7);
    }
    return url;
  }

  function applyAttachment(attachment) {
    if (!activeCard || !activeCard.length) {
      return;
    }
    var $card = activeCard;
    var $input = $card.find('input.mgw-image-url');
    var $preview = $card.find('img.mgw-image-preview');
    var $empty = $card.find('.mgw-image-empty');
    var url = httpsUrl(attachment && attachment.url ? attachment.url : '');
    if (!url) {
      return;
    }
    $input.val(url).trigger('change');
    if ($preview.length) {
      $preview.attr('src', url).show();
    } else if ($card.find('form').length) {
      $preview = $('<img class="mgw-image-preview" alt="" />').attr('src', url);
      $preview.insertBefore($card.find('form').first());
    }
    if ($empty.length) {
      $empty.hide();
    }
    $card.find('.mgw-upload-status').text('Image selected — click Save edits.').css('color', '#1e4620').show();
  }

  function openMediaPicker($button) {
    if (typeof wp === 'undefined' || !wp.media) {
      window.alert('Media Library did not load. Hard-refresh this page (Ctrl+F5), then try again.');
      return;
    }

    activeCard = $button.closest('.mgw-card, .mgw-fb-editor');

    if (!mediaFrame) {
      mediaFrame = wp.media({
        frame: 'select',
        title: 'Select social post image',
        button: { text: 'Use this image' },
        multiple: false,
        library: {
          type: 'image',
          orderby: 'date',
          order: 'DESC'
        }
      });

      mediaFrame.on('select', function () {
        var attachment = mediaFrame.state().get('selection').first().toJSON();
        applyAttachment(attachment);
      });

      mediaFrame.on('open', function () {
        try {
          if (mediaFrame.content && typeof mediaFrame.content.mode === 'function') {
            mediaFrame.content.mode('upload');
          }
        } catch (err) {
          // ignore
        }
      });
    }

    mediaFrame.open();
  }

  function closeModal() {
    var $modal = $('#mgw-post-modal');
    if (!$modal.length) {
      return;
    }
    $modal.removeClass('is-open').attr('aria-hidden', 'true');
    try {
      var url = new URL(window.location.href);
      url.searchParams.delete('post_id');
      window.history.replaceState({}, '', url.toString());
    } catch (err) {
      // ignore
    }
  }

  function openCompose(day) {
    var $modal = $('#mgw-compose-modal');
    if (!$modal.length) {
      return;
    }
    if (day) {
      $modal.find('#mgw-compose-day').val(day);
    }
    $modal.addClass('is-open').attr('aria-hidden', 'false');
  }

  function closeCompose() {
    var $modal = $('#mgw-compose-modal');
    if (!$modal.length) {
      return;
    }
    $modal.removeClass('is-open').attr('aria-hidden', 'true');
    try {
      var url = new URL(window.location.href);
      url.searchParams.delete('compose');
      url.searchParams.delete('compose_day');
      window.history.replaceState({}, '', url.toString());
    } catch (err) {
      // ignore
    }
  }

  function syncComposePanels() {
    var mode = $('input[name="compose_mode"]:checked').val() || 'preset';
    $('[data-mode-panel]').each(function () {
      var panel = $(this).attr('data-mode-panel');
      $(this).prop('hidden', panel !== mode);
    });
  }

  $(function () {
    $(document).on('click', '.mgw-upload-image', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openMediaPicker($(this));
    });

    $(document).on('click', '[data-mgw-close-modal]', function (e) {
      e.preventDefault();
      closeModal();
    });

    $(document).on('click', '[data-mgw-open-compose]', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openCompose($(this).attr('data-compose-day') || '');
    });

    $(document).on('click', '[data-mgw-close-compose]', function (e) {
      e.preventDefault();
      closeCompose();
    });

    $(document).on('change', 'input[name="compose_mode"]', syncComposePanels);

    $(document).on('keydown', function (e) {
      if (e.key === 'Escape') {
        closeCompose();
        closeModal();
      }
    });

    syncComposePanels();

    var $open = $('#mgw-post-modal.is-open');
    if ($open.length) {
      $open.find('textarea.mgw-caption').trigger('focus');
    }
  });
})(jQuery);
