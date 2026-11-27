// Crafting page: choose an item, enter how many, and see right away what it takes.
// The same sums are checked again on the server (src/crafting.php) before anything is saved.
(function () {
  var form = document.querySelector('form[data-crafting]');
  var dataEl = document.getElementById('recipes-data');
  if (!form || !dataEl) { return; }

  var recipes = {};
  JSON.parse(dataEl.textContent).forEach(function (r) { recipes[r.product_id] = r; });

  var productInput = form.querySelector('[data-product]');
  var panel = form.querySelector('[data-craft-panel]');
  var empty = form.querySelector('[data-craft-empty]');
  var quantity = form.querySelector('[data-quantity]');
  var summary = form.querySelector('[data-summary]');
  var tbody = form.querySelector('[data-ingredients]');
  var alertBox = form.querySelector('[data-short-alert]');
  var alertText = form.querySelector('[data-short-text]');
  var submit = form.querySelector('[data-submit]');
  var maxBox = form.querySelector('[data-max-alert]');
  var maxText = form.querySelector('[data-max-text]');

  function cell(text, className) {
    var td = document.createElement('td');
    td.textContent = text;
    if (className) { td.className = className; }
    return td;
  }

  function render() {
    var recipe = recipes[productInput.value];
    panel.hidden = !recipe;
    empty.hidden = !!recipe;
    if (!recipe) { return; }

    form.querySelectorAll('[data-recipe-name]').forEach(function (el) { el.textContent = recipe.name; });

    var wanted = parseInt(quantity.value, 10);
    var valid = wanted > 0;
    var crafts = valid ? Math.ceil(wanted / recipe.yield) : 0;
    var produced = crafts * recipe.yield;

    if (!valid) {
      summary.textContent = recipe.yield > 1 ? 'One craft makes ' + recipe.yield + '.' : '';
    } else {
      summary.textContent = crafts + ' craft' + (crafts === 1 ? '' : 's') + ' → ' + produced + ' ' + recipe.name
        + (produced !== wanted ? ' (rounded up from ' + wanted + ')' : '');
    }

    tbody.textContent = '';
    var shortList = [];
    recipe.ingredients.forEach(function (ing) {
      var needed = ing.per_craft * crafts;
      var short = Math.max(0, needed - ing.stock);
      var tr = document.createElement('tr');
      tr.appendChild(cell(ing.name));
      tr.appendChild(cell(String(ing.per_craft), 'sl-col-num'));
      tr.appendChild(cell(valid ? String(needed) : '—', 'sl-col-num'));
      tr.appendChild(cell(String(ing.stock), 'sl-col-num'));
      tr.appendChild(cell(short > 0 ? '−' + short : '—', 'sl-col-num' + (short > 0 ? ' sl-diff--minus' : ' sl-muted')));
      if (short > 0) {
        tr.className = 'sl-row--short';
        shortList.push(ing.name + ': need ' + needed + ', in stock ' + ing.stock + ', short ' + short);
      }
      tbody.appendChild(tr);
    });

    // Only a warning: crafting above the maximum is allowed.
    var after = recipe.stock + produced;
    var over = valid && recipe.max_stock !== null && after > recipe.max_stock;
    maxBox.hidden = !over;
    if (over) {
      maxText.textContent = 'After this craft there will be ' + after + ' ' + recipe.name
        + ' in stock; the maximum is ' + recipe.max_stock + '. You can still craft it.';
    }

    alertBox.hidden = shortList.length === 0;
    alertText.textContent = shortList.join('. ') + (shortList.length ? '. Craft and log is blocked.' : '');
    submit.disabled = !valid || shortList.length > 0;
  }

  form.addEventListener('click', function (event) {
    var tile = event.target.closest('.sl-tile[data-recipe]');
    if (!tile || tile.disabled) { return; }
    form.querySelectorAll('.sl-tile[data-recipe]').forEach(function (t) {
      t.setAttribute('aria-pressed', t === tile ? 'true' : 'false');
    });
    productInput.value = tile.dataset.recipe;
    if (!quantity.value) { quantity.value = recipes[tile.dataset.recipe].yield; }
    render();
    quantity.focus();
    quantity.select();
  });

  quantity.addEventListener('input', render);
  render();
})();
