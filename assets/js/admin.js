/* MineKomik - admin JS: tempel gambar clipboard (Ctrl+V), upload, preview */
(function () {
  'use strict';

  function csrfToken() {
    var m = document.getElementById('csrfMeta');
    return m ? m.getAttribute('content') : '';
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function uploadBlob(blob) {
    var fd = new FormData();
    fd.append('action', 'upload');
    fd.append('_csrf', csrfToken());
    var name = blob.name || ('paste-' + Date.now() + '.png');
    fd.append('image', blob, name);
    return fetch('api.php', {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrfToken() }
    }).then(function (r) { return r.json(); });
  }

  function addPastedPage(zone, url) {
    var form = zone.closest('form');
    var list = form ? form.querySelector('.mc-pasted-list') : null;
    if (!list) { return; }
    var wrap = document.createElement('div');
    wrap.className = 'mc-pasted-item';
    wrap.innerHTML =
      '<input type="hidden" name="pages_pasted[]" value="' + escapeHtml(url) + '">' +
      '<img src="' + escapeHtml(url) + '" alt="">' +
      '<button type="button" class="mc-pasted-remove" title="Batalkan">x</button>';
    wrap.querySelector('.mc-pasted-remove').addEventListener('click', function () {
      wrap.parentNode.removeChild(wrap);
    });
    list.appendChild(wrap);
  }

  function showPreview(zone, url) {
    var prev = zone.querySelector('.mc-paste-preview');
    if (prev) { prev.innerHTML = '<img src="' + escapeHtml(url) + '" alt="preview">'; }
  }

  function setStatus(zone, msg, isErr) {
    var s = zone.querySelector('.mc-paste-status');
    if (!s) {
      s = document.createElement('div');
      s.className = 'mc-paste-status';
      zone.appendChild(s);
    }
    s.textContent = msg;
    s.classList.toggle('mc-error', !!isErr);
  }

  function handleImageBlob(zone, blob) {
    setStatus(zone, 'Mengupload...', false);
    uploadBlob(blob).then(function (res) {
      if (!res || !res.ok) {
        setStatus(zone, 'Gagal: ' + ((res && res.error) || 'tidak diketahui'), true);
        return;
      }
      var url = res.url;
      var multi = zone.getAttribute('data-multi') === '1';
      if (multi) {
        addPastedPage(zone, url);
      } else {
        var target = document.getElementById(zone.getAttribute('data-target'));
        if (target) { target.value = url; }
      }
      showPreview(zone, url);
      setStatus(zone, 'Gambar ditempel & diupload.', false);
    }).catch(function (err) {
      setStatus(zone, 'Gagal upload: ' + err, true);
    });
  }

  function imagesFromClipboard(e) {
    var items = (e.clipboardData && e.clipboardData.items) || [];
    var files = [];
    for (var i = 0; i < items.length; i++) {
      var it = items[i];
      if (it.kind === 'file' && it.type && it.type.indexOf('image/') === 0) {
        var f = it.getAsFile();
        if (f) { files.push(f); }
      }
    }
    return files;
  }

  function init() {
    var zones = document.querySelectorAll('.mc-paste-zone');
    zones.forEach(function (zone) {
      zone.addEventListener('paste', function (e) {
        var files = imagesFromClipboard(e);
        if (files.length) {
          e.preventDefault();
          files.forEach(function (f) { handleImageBlob(zone, f); });
        }
      });
      zone.addEventListener('click', function () { zone.focus(); });
    });

    document.addEventListener('paste', function (e) {
      var active = document.activeElement;
      if (active && active.classList && active.classList.contains('mc-paste-zone')) { return; }
      var files = imagesFromClipboard(e);
      if (!files.length) { return; }
      var form = active && active.closest ? active.closest('form') : null;
      var zone = form ? form.querySelector('.mc-paste-zone') : document.querySelector('.mc-paste-zone');
      if (!zone) { return; }
      e.preventDefault();
      files.forEach(function (f) { handleImageBlob(zone, f); });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
