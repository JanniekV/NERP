// Item picker: tap tiles to add products to the Amounts list, and keep the
// Reason dropdown in line with the chosen Direction. Works on any form with data-item-picker.
(function () {
  document.querySelectorAll('form[data-item-picker]').forEach(function (form) {
    var amounts = form.querySelector('[data-amounts]');
    var empty = form.querySelector('[data-amounts-empty]');
    var template = form.querySelector('[data-amount-template]');

    function tileFor(id) {
      return form.querySelector('.sl-tile[data-id="' + id + '"]');
    }

    function rowFor(id) {
      return amounts.querySelector('[data-amount-for="' + id + '"]');
    }

    function updateEmpty() {
      empty.hidden = amounts.querySelector('.sl-amount') !== null;
    }

    function addRow(tile) {
      var id = tile.dataset.id;
      var row = template.content.firstElementChild.cloneNode(true);
      var input = row.querySelector('.sl-amount__qty');

      row.dataset.amountFor = id;
      row.querySelector('input[type="hidden"]').value = id;
      row.querySelector('[data-name]').textContent = tile.dataset.name;
      row.querySelector('.sl-amount__stock').textContent = tile.dataset.stock + ' on hand';
      row.querySelector('[data-remove]').setAttribute('aria-label', 'Remove ' + tile.dataset.name);
      input.id = 'qty-' + id;
      row.querySelector('label').setAttribute('for', input.id);

      amounts.appendChild(row);
      tile.setAttribute('aria-pressed', 'true');
      updateEmpty();
      input.select();
    }

    function removeRow(id) {
      var row = rowFor(id);
      if (row) { row.remove(); }
      var tile = tileFor(id);
      if (tile) { tile.setAttribute('aria-pressed', 'false'); }
      updateEmpty();
    }

    // Tap a tile: add it, or remove it when it is already chosen.
    form.addEventListener('click', function (event) {
      var tile = event.target.closest('.sl-tile');
      if (tile) {
        if (rowFor(tile.dataset.id)) {
          removeRow(tile.dataset.id);
        } else {
          addRow(tile);
        }
        return;
      }

      var remove = event.target.closest('[data-remove]');
      if (remove) {
        removeRow(remove.closest('.sl-amount').dataset.amountFor);
      }
    });

    // Direction decides which reasons can be chosen.
    var reason = form.querySelector('[data-reason]');
    var directions = form.querySelectorAll('input[name="direction"]');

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

    directions.forEach(function (radio) { radio.addEventListener('change', syncReasons); });
    syncReasons();
    updateEmpty();
  });
})();
