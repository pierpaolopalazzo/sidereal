// Ordinamento (click sull'intestazione) + ricerca live per le tabelle.
// Uso: initTable({tableId, searchInputId, searchCols:[indici colonne da cercare]});
(function () {
  function cellText(row, i) { var c = row.cells[i]; return c ? (c.textContent || '').trim() : ''; }

  window.initTable = function (opts) {
    var table = document.getElementById(opts.tableId);
    if (!table || !table.tHead || !table.tBodies.length) return;
    var tbody = table.tBodies[0];
    var head = table.tHead.rows[0];

    // --- Ricerca live: nasconde le righe che non contengono il testo ---
    var search = opts.searchInputId ? document.getElementById(opts.searchInputId) : null;
    if (search) {
      search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        Array.prototype.forEach.call(tbody.rows, function (r) {
          if (r.dataset.empty) return;
          var hay = opts.searchCols.map(function (ci) { return cellText(r, ci); }).join(' ').toLowerCase();
          r.style.display = (!q || hay.indexOf(q) >= 0) ? '' : 'none';
        });
      });
    }

    // --- Ordinamento cliccando l'intestazione (alterna crescente/decrescente) ---
    var dir = 1, cur = -1;
    Array.prototype.forEach.call(head.cells, function (th, i) {
      th.dataset.label = th.textContent.trim();
      th.style.cursor = 'pointer';
      th.style.userSelect = 'none';
      th.addEventListener('click', function () {
        dir = (cur === i && dir === 1) ? -1 : 1;
        cur = i;
        var rows = Array.prototype.filter.call(tbody.rows, function (r) { return !r.dataset.empty; });
        rows.sort(function (a, b) {
          var x = cellText(a, i), y = cellText(b, i);
          var nx = parseFloat(x.replace(',', '.')), ny = parseFloat(y.replace(',', '.'));
          var c = (!isNaN(nx) && !isNaN(ny) && x !== '' && y !== '')
            ? (nx - ny) : x.localeCompare(y, 'it', { sensitivity: 'base' });
          return c * dir;
        });
        rows.forEach(function (r) { tbody.appendChild(r); });
        Array.prototype.forEach.call(head.cells, function (h) { h.textContent = h.dataset.label; });
        th.textContent = th.dataset.label + (dir === 1 ? ' ▲' : ' ▼');
      });
    });
  };
})();
