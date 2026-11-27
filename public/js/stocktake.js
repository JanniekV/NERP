// Stocktake count screen:
// - "Unchanged" copies the database number, and the Difference column updates while typing.
// - Counts are saved as a draft while you type, so leaving the page does not lose them.
(function () {
  var form = document.querySelector('form[data-stocktake]');
  if (!form) { return; }

  var saveUrl = form.dataset.saveUrl;
  var status = form.querySelector('[data-save-status]');
  var pending = {};   // product input name => value, not saved yet
  var timer = null;

  function setStatus(text) {
    if (status) { status.textContent = text; }
  }

  function payload() {
    var data = new FormData();
    data.append('csrf_token', form.querySelector('input[name="csrf_token"]').value);
    data.append('stocktake_id', form.querySelector('input[name="stocktake_id"]').value);
    Object.keys(pending).forEach(function (name) { data.append(name, pending[name]); });
    return data;
  }

  function save() {
    clearTimeout(timer);
    timer = null;
    if (Object.keys(pending).length === 0) { return; }
    var data = payload();
    pending = {};
    setStatus('Saving…');
    fetch(saveUrl, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (response) { return response.json(); })
      .then(function (result) { setStatus(result.ok ? 'Counts saved' : 'Not saved: ' + result.error); })
      .catch(function () { setStatus('Not saved. Check your connection.'); });
  }

  function queue(input) {
    pending[input.name] = input.value;
    setStatus('Unsaved changes');
    clearTimeout(timer);
    timer = setTimeout(save, 700);
  }

  // Leaving the page before the timer fired: send what is left in the background.
  window.addEventListener('pagehide', function () {
    if (Object.keys(pending).length > 0 && navigator.sendBeacon) {
      navigator.sendBeacon(saveUrl, payload());
      pending = {};
    }
  });

  function update(row) {
    var input = row.querySelector('input');
    var cell = row.querySelector('[data-diff]');
    var start = parseInt(row.dataset.start, 10);

    if (input.value === '') {
      cell.textContent = '';
      cell.className = 'sl-col-num';
      return;
    }
    var diff = (parseInt(input.value, 10) || 0) - start;
    cell.textContent = diff > 0 ? '+' + diff : (diff < 0 ? '−' + Math.abs(diff) : '0');
    cell.className = 'sl-col-num ' + (diff > 0 ? 'sl-diff--plus' : (diff < 0 ? 'sl-diff--minus' : 'sl-muted'));
  }

  form.querySelectorAll('[data-count-row]').forEach(function (row) {
    var input = row.querySelector('input');
    input.addEventListener('input', function () { update(row); queue(input); });
    row.querySelector('[data-unchanged]').addEventListener('click', function () {
      input.value = row.dataset.start;
      update(row);
      queue(input);
    });
    update(row);
  });

  // Submitting (Review / Cancel) sends the counts itself, so no background save is needed.
  form.addEventListener('submit', function () { clearTimeout(timer); pending = {}; });
})();
