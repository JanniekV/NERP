// Item picker: tap tiles to add products to the Amounts list.
// Used by Stock movement and New sale (any form with data-item-picker).
// Optional tile data: data-max (max per line), data-price (line + grand total), data-warning (note under the line).
(function () {
  function money(value) {
    return '$' + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  document.querySelectorAll('form[data-item-picker]').forEach(function (form) {
    var amounts = form.querySelector('[data-amounts]');
    var empty = form.querySelector('[data-amounts-empty]');
    var template = form.querySelector('[data-amount-template]');
    var totalEl = form.querySelector('[data-total]');

    function tileFor(id) { return form.querySelector('.sl-tile[data-id="' + id + '"]'); }
    function rowFor(id) { return amounts.querySelector('[data-amount-for="' + id + '"]'); }

    function updateEmpty() {
      empty.hidden = amounts.querySelector('.sl-amount') !== null;
    }

    function updateTotals() {
      if (!totalEl) { return; }
      var total = 0;
      amounts.querySelectorAll('.sl-amount').forEach(function (row) {
        var input = row.querySelector('.sl-amount__qty');
        var price = parseFloat(input.dataset.price || '0');
        var qty = parseInt(input.value, 10) || 0;
        var line = row.querySelector('[data-line-total]');
        if (line) { line.textContent = money(price * qty); }
        total += price * qty;
      });
      totalEl.textContent = money(total);
      checkGroups();
    }

    // Products in one purchase group (e.g. Salts) may together not go over their max per sale.
    var groupAlert = form.querySelector('[data-group-alert]');
    var groupAlertText = form.querySelector('[data-group-alert-text]');
    var saveButton = form.querySelector('[data-save]');
    function checkGroups() {
      if (!groupAlert) { return; }
      var groups = {};
      amounts.querySelectorAll('.sl-amount__qty[data-group]').forEach(function (input) {
        var name = input.dataset.group;
        if (!name) { return; }
        groups[name] = groups[name] || { total: 0, max: parseInt(input.dataset.groupMax, 10) || 0 };
        groups[name].total += parseInt(input.value, 10) || 0;
      });
      var problems = Object.keys(groups).filter(function (name) { return groups[name].total > groups[name].max; })
        .map(function (name) { return name + ': at most ' + groups[name].max + ' together per sale (now ' + groups[name].total + ').'; });
      groupAlert.hidden = problems.length === 0;
      groupAlertText.textContent = problems.join(' ');
      if (saveButton) { saveButton.disabled = problems.length > 0; }
    }

    function addRow(tile) {
      var id = tile.dataset.id;
      var row = template.content.firstElementChild.cloneNode(true);
      var input = row.querySelector('.sl-amount__qty');
      var meta = tile.dataset.price
        ? money(parseFloat(tile.dataset.price)) + ' each' + (tile.dataset.max ? ' · max ' + tile.dataset.max : '')
        : tile.dataset.stock + ' on hand';

      row.dataset.amountFor = id;
      row.querySelector('input[type="hidden"]').value = id;
      row.querySelector('[data-name]').textContent = tile.dataset.name;
      row.querySelector('.sl-amount__stock').textContent = meta;
      row.querySelector('[data-remove]').setAttribute('aria-label', 'Remove ' + tile.dataset.name);
      input.id = 'qty-' + id;
      row.querySelector('label').setAttribute('for', input.id);
      if (tile.dataset.max) { input.max = tile.dataset.max; }
      if (tile.dataset.group) { input.dataset.group = tile.dataset.group; input.dataset.groupMax = tile.dataset.max; }
      if (tile.dataset.price) { input.dataset.price = tile.dataset.price; }

      var warning = row.querySelector('[data-warning]');
      if (warning && tile.dataset.warning) {
        warning.textContent = tile.dataset.warning;
        warning.hidden = false;
      }

      amounts.appendChild(row);
      tile.setAttribute('aria-pressed', 'true');
      updateEmpty();
      updateTotals();
      input.select();
    }

    function removeRow(id) {
      var row = rowFor(id);
      if (row) { row.remove(); }
      var tile = tileFor(id);
      if (tile) { tile.setAttribute('aria-pressed', 'false'); }
      updateEmpty();
      updateTotals();
    }

    form.addEventListener('click', function (event) {
      var tile = event.target.closest('.sl-tile');
      if (tile && !tile.disabled) {
        if (rowFor(tile.dataset.id)) { removeRow(tile.dataset.id); } else { addRow(tile); }
        return;
      }
      var remove = event.target.closest('[data-remove]');
      if (remove) { removeRow(remove.closest('.sl-amount').dataset.amountFor); }
    });

    amounts.addEventListener('input', updateTotals);

    // Direction decides which reasons can be chosen (Stock movement only).
    var reason = form.querySelector('[data-reason]');
    function syncReasons() {
      var checked = form.querySelector('input[name="direction"]:checked');
      if (!reason || !checked) { return; }
      var firstMatch = null;
      Array.prototype.forEach.call(reason.options, function (option) {
        var match = option.dataset.direction === checked.value;
        option.hidden = !match;
        option.disabled = !match;
        if (match && !firstMatch) { firstMatch = option; }
      });
      if (reason.selectedOptions[0] && reason.selectedOptions[0].disabled && firstMatch) {
        firstMatch.selected = true;
      }
    }
    form.querySelectorAll('input[name="direction"]').forEach(function (radio) {
      radio.addEventListener('change', syncReasons);
    });

    syncReasons();
    updateEmpty();
    updateTotals();
  });

  // Choosing from a dropdown in a form with data-autosubmit opens it right away.
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (select) {
    select.addEventListener('change', function () {
      if (select.value) { select.form.submit(); }
    });
  });
})();
