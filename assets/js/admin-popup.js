/* Nera Live Draw: when an admin picks a competition in the Live Draw page editor, check whether it already has winners
   and, if so, ask what to do. The choice is stored in the row's "If it already has winners" field. Nothing is changed in
   the competition here: any clean-up happens only when Draw is pressed. */
(function ($) {
  'use strict';
  var C = window.NeraLD || {};
  if (!$ || !window.acf) { return; }
  var guard = false;

  function api(path, body) {
    return fetch(C.rest + path, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (r) { return r.json(); });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function modal(info, done) {
    var w = info.winners.map(function (x) { return '<li>' + esc(x.name) + ' · ticket ' + esc(x.ticket) + '</li>'; }).join('');
    var $m = $('<div class="nld-modal" role="dialog" aria-modal="true"><div class="nld-modal__box"><h2>' + esc(info.title) + '</h2>' +
      '<p>This competition has <strong>already been drawn</strong> (' + info.winners.length + ' winner' + (info.winners.length === 1 ? '' : 's') + '). Do you want to choose it again?</p>' +
      '<ul>' + w + '</ul><div class="nld-modal__actions">' +
      '<button type="button" class="button button-primary" data-c="rerun">1 · Clean up the old winners and draw again</button>' +
      '<button type="button" class="button" data-c="additional">2 · Keep the old winners and draw new ones</button>' +
      '<button type="button" class="button" data-c="stop">3 · Stop, do not add this competition</button></div>' +
      '<p class="description">Option 1 removes the old winners <strong>only when Draw is pressed</strong>: their winner log is trashed, their ticket returns to a normal entry and the prize order is <strong>cancelled</strong> (emails already sent cannot be recalled). Option 2 leaves them untouched.</p>' +
      '</div></div>');
    $m.on('click', 'button', function () { var c = $(this).data('c'); $m.remove(); done(c); });
    $('body').append($m);
    $m.find('button').first().trigger('focus');
  }

  acf.addAction('ready', function () {
    $(document).on('change', '.acf-field[data-key="field_nld_comp"] select', function () {
      if (guard) { return; }
      var $sel = $(this), id = parseInt($sel.val(), 10);
      var $row = $sel.closest('.acf-row');
      var $mode = $row.find('.acf-field[data-key="field_nld_run_mode"] select');
      if (!id) { $mode.val('fresh'); return; }
      api('check', { product_id: id }).then(function (info) {
        if (!info || !info.product_id) { return; }
        if (!info.has_winners) { $mode.val('fresh'); return; }
        modal(info, function (choice) {
          if (choice === 'stop') {
            guard = true; $sel.val(null).trigger('change'); guard = false;
            $mode.val('fresh');
          } else {
            $mode.val(choice);
          }
        });
      });
    });
  });
})(window.jQuery);
