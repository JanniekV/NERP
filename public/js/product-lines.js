// "Add product" / "Remove" rows in forms with several products (stock movement, later the sale form).
(function () {
  var lines = document.getElementById('lines');
  var template = document.getElementById('line-template');
  var addButton = document.getElementById('add-line');
  if (!lines || !template || !addButton) { return; }

  var counter = lines.children.length;

  function linkLabels(line) {
    // Give each new row unique ids so its labels point at its own fields.
    counter += 1;
    var select = line.querySelector('select');
    var input = line.querySelector('input');
    var labels = line.querySelectorAll('label');
    select.id = 'product-new-' + counter;
    input.id = 'quantity-new-' + counter;
    labels[0].setAttribute('for', select.id);
    labels[1].setAttribute('for', input.id);
  }

  addButton.addEventListener('click', function () {
    var line = template.content.firstElementChild.cloneNode(true);
    linkLabels(line);
    lines.appendChild(line);
    line.querySelector('select').focus();
  });

  lines.addEventListener('click', function (event) {
    var button = event.target.closest('.js-remove-line');
    if (!button) { return; }
    var line = button.closest('.sl-line');
    if (lines.children.length > 1) {
      line.remove();
    } else {
      // Keep one row: just empty it.
      line.querySelector('select').value = '0';
      line.querySelector('input').value = '';
    }
  });
})();
