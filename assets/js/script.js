/* BAHASAQU - script bersama: tabel (cari, filter status, pagination), tombol tampil/sembunyi password,
   konfirmasi hapus, dan penutupan sidebar di layar kecil. */
document.addEventListener('DOMContentLoaded', function () {

  // Tampilkan / sembunyikan password: <button data-toggle-password="#idInput">
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.querySelector(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      var icon = btn.querySelector('i');
      if (icon) { icon.classList.toggle('bi-eye', !show); icon.classList.toggle('bi-eye-slash', show); }
    });
  });

  // Konfirmasi sebelum aksi berbahaya: <form data-confirm="Pesan">
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // Tutup sidebar saat menu diklik (layar kecil)
  var sb = document.getElementById('sidebar');
  if (sb) sb.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { sb.classList.remove('open'); }); });

  // Tabel data: pencarian + filter status + pagination (tanpa memuat ulang halaman)
  var table = document.getElementById('tbl');
  if (!table || !table.tBodies.length) return;
  var body = table.tBodies[0];
  var rows = Array.prototype.filter.call(body.rows, function (r) { return !r.classList.contains('empty-row'); });
  var search = document.querySelector('[data-table-search]');
  var statusSel = document.querySelector('[data-table-status]');
  var sizeSel = document.querySelector('[data-table-size]');
  var pager = document.getElementById('tbl-pager');
  var info = document.getElementById('tbl-info');
  var emptyRow = body.querySelector('.empty-row');
  var page = 1;

  // Isi pilihan filter status dari kolom badge pertama
  if (statusSel) {
    var firstBadge = table.querySelector('tbody .badge');
    if (firstBadge) {
      var idx = firstBadge.closest('td').cellIndex;
      statusSel.dataset.col = idx;
      var seen = {};
      rows.forEach(function (r) { var b = r.cells[idx] && r.cells[idx].textContent.trim(); if (b) seen[b] = true; });
      Object.keys(seen).sort().forEach(function (v) { var o = document.createElement('option'); o.value = v; o.textContent = v; statusSel.appendChild(o); });
    } else { statusSel.style.display = 'none'; }
  }

  function render() {
    var q = search ? search.value.toLowerCase() : '';
    var st = statusSel && statusSel.value ? statusSel.value : '';
    var col = statusSel ? parseInt(statusSel.dataset.col, 10) : -1;
    var size = sizeSel ? parseInt(sizeSel.value, 10) : 10;
    var match = rows.filter(function (r) {
      if (q && r.textContent.toLowerCase().indexOf(q) === -1) return false;
      if (st && col >= 0 && (!r.cells[col] || r.cells[col].textContent.trim() !== st)) return false;
      return true;
    });
    var pages = Math.max(1, Math.ceil(match.length / size));
    if (page > pages) page = pages;
    rows.forEach(function (r) { r.style.display = 'none'; });
    match.slice((page - 1) * size, page * size).forEach(function (r) { r.style.display = ''; });
    if (emptyRow) emptyRow.style.display = rows.length === 0 ? '' : 'none';
    if (info) info.textContent = match.length ? 'Menampilkan ' + ((page - 1) * size + 1) + '-' + Math.min(page * size, match.length) + ' dari ' + match.length + ' data' : (rows.length ? 'Tidak ada data yang cocok.' : '');
    if (pager) {
      pager.innerHTML = '';
      if (pages > 1) {
        var add = function (label, p, active, disabled) {
          var li = document.createElement('li'); li.className = 'page-item' + (active ? ' active' : '') + (disabled ? ' disabled' : '');
          var a = document.createElement('a'); a.className = 'page-link'; a.href = '#'; a.textContent = label;
          a.addEventListener('click', function (e) { e.preventDefault(); if (!disabled) { page = p; render(); } });
          li.appendChild(a); pager.appendChild(li);
        };
        add('«', page - 1, false, page === 1);
        for (var i = 1; i <= pages; i++) { if (i === 1 || i === pages || Math.abs(i - page) <= 1) add(String(i), i, i === page, false); else if (Math.abs(i - page) === 2) add('…', page, false, true); }
        add('»', page + 1, false, page === pages);
      }
    }
  }
  [search, statusSel, sizeSel].forEach(function (el) { if (el) el.addEventListener('input', function () { page = 1; render(); }); });
  render();
});
