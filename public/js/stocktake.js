// Stocktake count screen: "Unchanged" copies the database number, and the Difference column updates while typing.
(function () {
  var form = document.querySelector('form[data-stocktake]');
  if (!form) { return; }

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
    input.addEventListener('input', function () { update(row); });
    row.querySelector('[data-unchanged]').addEventListener('click', function () {
      input.value = row.dataset.start;
      update(row);
    });
    update(row);
  });
})();
