/* e家记 前端交互 */
(function () {
  'use strict';
  var cfg = window.EblogConfig || { loggedIn: false, isAdmin: false };

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  var lb = $('#lightbox');
  var currentAttachId = 0;
  var lightboxList = [];
  var lightboxIndex = -1;
  var lbShowingOriginal = false;

  /* 灯箱触摸缩放状态（手机端） */
  var lbZoom = { scale: 1, x: 0, y: 0, lastTap: 0 };
  function applyLbZoom(animate) {
    var img = $('#lightbox-img');
    if (!img) return;
    img.style.transition = animate ? 'transform .18s ease-out' : 'none';
    img.style.transform = 'translate(' + lbZoom.x + 'px,' + lbZoom.y + 'px) scale(' + lbZoom.scale + ')';
    img.style.cursor = lbZoom.scale > 1.01 ? 'grab' : '';
  }
  function resetLbZoom() {
    lbZoom.scale = 1; lbZoom.x = 0; lbZoom.y = 0;
    applyLbZoom(false);
  }

  function collectLightboxList() {
    var list = [];
    $$('[data-photo-item]').forEach(function (el) {
      var img = $('img', el);
      var isVideo = el.getAttribute('data-media-type') === 'video';
      list.push({
        title: el.getAttribute('data-name') || '图片预览',
        view: el.getAttribute('data-view') || (img ? img.src : ''),
        orig: el.getAttribute('data-orig') || (img ? img.src : ''),
        thumb: img ? img.src : '',
        attachId: parseInt(el.getAttribute('data-attach-id') || '0', 10),
        animated: el.getAttribute('data-animated') === '1',
        mediaType: isVideo ? 'video' : 'image',
        takenAt: el.getAttribute('data-taken-at') || '',
        origDim: el.getAttribute('data-orig-dim') || '',
        origSize: el.getAttribute('data-orig-size') || '',
        origBytes: parseInt(el.getAttribute('data-orig-bytes') || '0', 10) || 0,
        viewDim: el.getAttribute('data-view-dim') || '',
        viewSize: el.getAttribute('data-view-size') || '',
        viewBytes: parseInt(el.getAttribute('data-view-bytes') || '0', 10) || 0,
        canDelete: el.getAttribute('data-can-delete') === '1',
        note: ''
      });
    });
    return list;
  }
  function buildLightboxStrip() {
    var strip = $('#lightbox-strip');
    if (!strip) return;
    strip.innerHTML = '';
    lightboxList.forEach(function (it, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'lb-strip-item';
      var src = it.thumb || (it.mediaType === 'video' ? 'assets/video-poster.svg' : (it.view || it.orig || ''));
      b.innerHTML = '<img src="' + src.replace(/"/g, '&quot;') + '" alt="">' +
        (it.mediaType === 'video' ? '<span class="video-badge">▶</span>' : '');
      b.title = it.title || ('第 ' + (i + 1) + ' 项');
      b.addEventListener('click', function () {
        lightboxIndex = i;
        renderLightbox();
      });
      strip.appendChild(b);
    });
  }
  /** 刷新灯箱底部的尺寸/容量信息与「查看原图」按钮状态 */
  function updateLbInfo() {
    if (lightboxIndex < 0 || !lightboxList[lightboxIndex]) return;
    var opt = lightboxList[lightboxIndex];
    var idx = lightboxIndex;
    var original = lbShowingOriginal;
    var img = $('#lightbox-img');
    var dim = original ? (opt.origDim || opt.viewDim) : (opt.viewDim || opt.origDim);
    var size = original
      ? (opt.origSize || (opt.origBytes ? fmtSize(opt.origBytes) : ''))
      : (opt.viewSize || (opt.viewBytes ? fmtSize(opt.viewBytes) : ''));
    if (!dim && img && img.naturalWidth && !original) {
      dim = img.naturalWidth + '×' + img.naturalHeight;
    }
    var info = $('#lightbox-info');
    if (info) {
      var parts = [dim, size].filter(Boolean);
      if (lbZoom.scale > 1.01) parts.push(Math.round(lbZoom.scale * 100) + '%');
      info.textContent = parts.join(' · ');
      info.hidden = !info.textContent;
    }
    var msg = $('#lightbox-msg');
    if (msg) msg.textContent = '';
    var origBtn = $('#lightbox-original');
    var isHeicOrig = /\.hei[cf](?:\?|$)/i.test(opt.orig || '');
    if (origBtn) {
      var canToggle = opt.mediaType !== 'video' && opt.orig && opt.view && opt.orig !== opt.view;
      origBtn.hidden = !canToggle;
      origBtn.textContent = isHeicOrig ? '下载 HEIC 原图' : (original ? '返回预览图' : '查看原图');
    }
    // 正文内图片无预设容量时，用 HEAD 请求补充文件大小
    if (size === '' && !opt.sizeFetched && opt.mediaType !== 'video') {
      var url = original ? (opt.orig || '') : (opt.view || '');
      if (url) {
        opt.sizeFetched = true;
        fetch(url, { method: 'HEAD' }).then(function (r) {
          var len = parseInt(r.headers.get('Content-Length') || '0', 10);
          if (!len) return;
          if (original) { opt.origBytes = len; opt.origSize = fmtSize(len); }
          else { opt.viewBytes = len; opt.viewSize = fmtSize(len); }
          if (lightboxIndex === idx && lbShowingOriginal === original && lb && !lb.hidden) updateLbInfo();
        }).catch(function () {});
      }
    }
  }

  function renderLightbox() {
    if (!lb || lightboxIndex < 0 || lightboxIndex >= lightboxList.length) return;
    resetLbZoom();
    lbShowingOriginal = false;
    var opt = lightboxList[lightboxIndex];
    var isVideo = opt.mediaType === 'video';
    var img = $('#lightbox-img');
    var video = $('#lightbox-video');
    currentAttachId = opt.attachId || 0;
    $('#lightbox-title').textContent = opt.title || '图片预览';
    if (isVideo) {
      if (img) { img.pause && img.pause(); img.removeAttribute('src'); img.hidden = true; }
      if (video) { video.src = opt.orig || opt.view || ''; video.hidden = false; }
    } else {
      if (video) { video.pause(); video.removeAttribute('src'); video.hidden = true; }
      if (img) {
        img.onload = updateLbInfo;
        img.src = opt.view || opt.orig || '';
        img.hidden = false;
      }
    }
    updateLbInfo();
    var del = $('#lightbox-delete');
    if (del) del.style.display = (currentAttachId > 0 && cfg.loggedIn && opt.canDelete) ? '' : 'none';
    var counter = $('#lightbox-counter');
    if (counter) counter.textContent = lightboxList.length > 1 ? (lightboxIndex + 1) + ' / ' + lightboxList.length : '';
    var prev = $('#lightbox-prev');
    var next = $('#lightbox-next');
    if (prev) prev.hidden = lightboxList.length < 2;
    if (next) next.hidden = lightboxList.length < 2;
    var strip = $('#lightbox-strip');
    if (strip) {
      var items = strip.children;
      for (var j = 0; j < items.length; j++) items[j].classList.toggle('active', j === lightboxIndex);
      var active = items[lightboxIndex];
      if (active) {
        if (window.innerWidth <= 640) {
          strip.scrollLeft = Math.max(0, active.offsetLeft - strip.clientWidth / 2 + active.offsetWidth / 2);
        } else {
          strip.scrollTop = Math.max(0, active.offsetTop - strip.clientHeight / 2 + active.offsetHeight / 2);
        }
      }
    }
  }
  function openLightbox(opt, list, index) {
    if (!lb) return;
    if (list && list.length) {
      lightboxList = list;
      lightboxIndex = index >= 0 ? index : 0;
    } else {
      lightboxList = [opt || {}];
      lightboxIndex = 0;
    }
    buildLightboxStrip();
    lb.hidden = false;
    renderLightbox();
  }
  function stepLightbox(delta) {
    if (!lb || lb.hidden || lightboxList.length < 2) return;
    lightboxIndex = (lightboxIndex + delta + lightboxList.length) % lightboxList.length;
    renderLightbox();
  }
  function closeLightbox() {
    if (lb) lb.hidden = true;
    lbShowingOriginal = false;
    resetLbZoom();
    var img = $('#lightbox-img');
    if (img) img.removeAttribute('src');
    var video = $('#lightbox-video');
    if (video) { video.pause(); video.removeAttribute('src'); }
    lightboxIndex = -1;
  }
  var prevBtn = $('#lightbox-prev');
  var nextBtn = $('#lightbox-next');
  if (prevBtn) prevBtn.addEventListener('click', function () { stepLightbox(-1); });
  if (nextBtn) nextBtn.addEventListener('click', function () { stepLightbox(1); });
  var originalBtn = $('#lightbox-original');
  if (originalBtn) originalBtn.addEventListener('click', function () {
    if (!lb || lb.hidden || lightboxIndex < 0) return;
    var opt = lightboxList[lightboxIndex];
    if (!opt || opt.mediaType === 'video' || !opt.orig || !opt.view || opt.orig === opt.view) return;
    // HEIC 原图浏览器通常无法直接显示，改为直接下载原文件
    if (/\.hei[cf](?:\?|$)/i.test(opt.orig)) {
      var a = document.createElement('a');
      a.href = opt.orig;
      a.download = decodeURIComponent((opt.orig.split('/').pop() || '').split('?')[0]);
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      return;
    }
    var img = $('#lightbox-img');
    if (!img) return;
    lbShowingOriginal = !lbShowingOriginal;
    resetLbZoom();
    img.src = lbShowingOriginal ? opt.orig : opt.view;
    updateLbInfo();
  });
  $$('[data-close="1"]').forEach(function (el) {
    el.addEventListener('click', function () {
      closeLightbox();
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeLightbox(); }
    if (lb && !lb.hidden) {
      if (e.key === 'ArrowLeft') { e.preventDefault(); stepLightbox(-1); }
      if (e.key === 'ArrowRight') { e.preventDefault(); stepLightbox(1); }
    }
  });

  /* 手机端灯箱手势：左右滑动切换；双指捏合 / 双击缩放；放大后单指拖动平移 */
  var lbBody = $('.lightbox-body');
  if (lbBody) {
    var touchState = null;
    function touchDist(a, b) {
      var dx = a.clientX - b.clientX, dy = a.clientY - b.clientY;
      return Math.sqrt(dx * dx + dy * dy);
    }
    function clampLbPan() {
      var img = $('#lightbox-img');
      if (!img || lbZoom.scale <= 1.01) { lbZoom.x = 0; lbZoom.y = 0; return; }
      var maxX = Math.max(40, (img.offsetWidth * lbZoom.scale - lbBody.clientWidth) / 2 + 60);
      var maxY = Math.max(40, (img.offsetHeight * lbZoom.scale - lbBody.clientHeight) / 2 + 60);
      lbZoom.x = Math.max(-maxX, Math.min(maxX, lbZoom.x));
      lbZoom.y = Math.max(-maxY, Math.min(maxY, lbZoom.y));
    }
    lbBody.addEventListener('touchstart', function (e) {
      if (!lb || lb.hidden) return;
      if (e.target.closest && e.target.closest('.lb-nav')) return;
      var cur = lightboxList[lightboxIndex] || {};
      if (cur.mediaType === 'video') return;
      if (e.touches.length === 2) {
        touchState = { mode: 'pinch', dist: touchDist(e.touches[0], e.touches[1]), scale: lbZoom.scale };
        e.preventDefault();
        return;
      }
      if (e.touches.length === 1) {
        var p = e.touches[0];
        var now = Date.now();
        if (now - lbZoom.lastTap < 300) {
          lbZoom.scale = lbZoom.scale > 1.2 ? 1 : 2.2;
          lbZoom.x = 0; lbZoom.y = 0;
          applyLbZoom(true);
          lbZoom.lastTap = 0;
          touchState = null;
          e.preventDefault();
          return;
        }
        lbZoom.lastTap = now;
        touchState = { mode: 'pan', sx: p.clientX, sy: p.clientY, tx: lbZoom.x, ty: lbZoom.y, moved: false };
      }
    }, { passive: false });
    lbBody.addEventListener('touchmove', function (e) {
      if (!lb || lb.hidden || !touchState) return;
      if (e.touches.length === 2 && touchState.mode === 'pinch') {
        e.preventDefault();
        var d = touchDist(e.touches[0], e.touches[1]);
        lbZoom.scale = Math.max(1, Math.min(5, touchState.scale * (d / Math.max(1, touchState.dist))));
        if (lbZoom.scale <= 1.01) { lbZoom.x = 0; lbZoom.y = 0; }
        else clampLbPan();
        applyLbZoom(false);
      } else if (e.touches.length === 1 && touchState.mode === 'pan') {
        var p = e.touches[0];
        var dx = p.clientX - touchState.sx, dy = p.clientY - touchState.sy;
        if (lbZoom.scale > 1.01) {
          e.preventDefault();
          lbZoom.x = touchState.tx + dx;
          lbZoom.y = touchState.ty + dy;
          clampLbPan();
          applyLbZoom(false);
        } else if (Math.abs(dx) > 10 || Math.abs(dy) > 10) {
          touchState.moved = true;
        }
      }
    }, { passive: false });
    lbBody.addEventListener('touchend', function (e) {
      if (!touchState) return;
      if (touchState.mode === 'pan' && lbZoom.scale <= 1.01 && touchState.moved && e.changedTouches.length) {
        var dx = e.changedTouches[0].clientX - touchState.sx;
        var dy = e.changedTouches[0].clientY - touchState.sy;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.3) {
          stepLightbox(dx < 0 ? 1 : -1);
        }
      }
      if (e.touches.length === 0) {
        touchState = null;
        if (lbZoom.scale <= 1.01) resetLbZoom();
      }
    }, { passive: false });

    /* 电脑端：鼠标滚轮以指针为中心缩放，放大后按住左键拖动平移，双击快速放大/复位 */
    function wheelZoom(clientX, clientY, factor) {
      var img = $('#lightbox-img');
      if (!img || img.hidden) return;
      var oldScale = lbZoom.scale;
      var newScale = Math.max(1, Math.min(5, oldScale * factor));
      if (newScale <= 1.01) {
        resetLbZoom();
        updateLbInfo();
        return;
      }
      var bodyRect = lbBody.getBoundingClientRect();
      var baseCx = img.offsetLeft + img.offsetWidth / 2;
      var baseCy = img.offsetTop + img.offsetHeight / 2;
      var dx = (clientX - bodyRect.left) - baseCx;
      var dy = (clientY - bodyRect.top) - baseCy;
      var ratio = newScale / oldScale;
      lbZoom.x = dx - (dx - lbZoom.x) * ratio;
      lbZoom.y = dy - (dy - lbZoom.y) * ratio;
      lbZoom.scale = newScale;
      clampLbPan();
      applyLbZoom(false);
      updateLbInfo();
    }
    lbBody.addEventListener('wheel', function (e) {
      if (!lb || lb.hidden) return;
      var cur = lightboxList[lightboxIndex] || {};
      if (cur.mediaType === 'video' || (e.target.closest && e.target.closest('.lb-nav'))) return;
      e.preventDefault();
      var delta = e.deltaY;
      if (e.deltaMode === 1) delta *= 16;
      else if (e.deltaMode === 2) delta *= 100;
      delta = Math.max(-240, Math.min(240, delta));
      wheelZoom(e.clientX, e.clientY, Math.exp(-delta * 0.0015));
    }, { passive: false });
    lbBody.addEventListener('dblclick', function (e) {
      if (!lb || lb.hidden) return;
      var cur = lightboxList[lightboxIndex] || {};
      if (cur.mediaType === 'video' || (e.target.closest && e.target.closest('.lb-nav'))) return;
      e.preventDefault();
      wheelZoom(e.clientX, e.clientY, lbZoom.scale > 1.2 ? 1 / lbZoom.scale : 2.2 / lbZoom.scale);
    });
    var dragState = null;
    lbBody.addEventListener('mousedown', function (e) {
      if (!lb || lb.hidden || e.button !== 0) return;
      if (lbZoom.scale <= 1.01 || (e.target.closest && e.target.closest('.lb-nav'))) return;
      var img = $('#lightbox-img');
      if (!img || img.hidden) return;
      dragState = { sx: e.clientX, sy: e.clientY, tx: lbZoom.x, ty: lbZoom.y };
      img.style.cursor = 'grabbing';
      e.preventDefault();
    });
    document.addEventListener('mousemove', function (e) {
      if (!dragState || !lb || lb.hidden) return;
      lbZoom.x = dragState.tx + (e.clientX - dragState.sx);
      lbZoom.y = dragState.ty + (e.clientY - dragState.sy);
      clampLbPan();
      applyLbZoom(false);
    });
    document.addEventListener('mouseup', function () {
      if (!dragState) return;
      dragState = null;
      applyLbZoom(false);
    });
  }

  var deleteBtn = $('#lightbox-delete');
  if (deleteBtn) {
    deleteBtn.addEventListener('click', function () {
      if (!currentAttachId) return;
      if (!confirm('确定删除这张图片吗？删除后无法恢复。')) return;
      deleteBtn.disabled = true;
      var fd = new FormData();
      fd.append('id', String(currentAttachId));
      fetch('delete_image.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          deleteBtn.disabled = false;
          if (!data.ok) { alert(data.error || '删除失败'); return; }
          var item = document.querySelector('.photo-item[data-attach-id="' + currentAttachId + '"]');
          if (item) {
            if (window.EblogCoverPicker) window.EblogCoverPicker.remove(item.getAttribute('data-orig') || '');
            item.parentNode.removeChild(item);
          }
          closeLightbox();
        })
        .catch(function () { deleteBtn.disabled = false; alert('网络错误，请重试'); });
    });
  }

  /* 上传进度显示：百分比、已传/总量、实时速率 */
  function fmtSize(n) {
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    if (n >= 1024) return (n / 1024).toFixed(0) + ' KB';
    return Math.max(0, n).toFixed(0) + ' B';
  }
  function fmtSpeed(bps) {
    if (bps >= 1048576) return (bps / 1048576).toFixed(1) + ' MB/s';
    if (bps >= 1024) return (bps / 1024).toFixed(0) + ' KB/s';
    return Math.max(0, bps).toFixed(0) + ' B/s';
  }
  function showToast(msg) {
    var t = $('#eb-toast');
    if (!t) {
      t = document.createElement('div');
      t.id = 'eb-toast';
      t.className = 'eb-toast';
      document.body.appendChild(t);
    }
    t.textContent = msg;
    t.hidden = false;
    if (t._timer) clearTimeout(t._timer);
    t._timer = setTimeout(function () { t.hidden = true; }, 3000);
  }
  function getUploadHud() {
    var hud = $('#eb-upload-hud');
    if (hud) return hud;
    hud = document.createElement('div');
    hud.id = 'eb-upload-hud';
    hud.className = 'upload-hud';
    hud.hidden = true;
    hud.innerHTML = '<div class="uh-head"><span class="uh-title">正在上传…</span><span class="uh-pct">0%</span></div>'
      + '<div class="uh-bar"><div class="uh-fill"></div></div>'
      + '<div class="uh-meta"><span class="uh-speed"></span><span class="uh-bytes"></span></div>';
    document.body.appendChild(hud);
    return hud;
  }
  function xhrUpload(fd, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'upload.php', true);
      var lastLoaded = 0, lastTs = 0, smooth = 0;
      xhr.upload.onprogress = function (e) {
        var now = Date.now();
        if (lastTs > 0) {
          var dt = (now - lastTs) / 1000;
          if (dt >= 0.08) {
            var bps = Math.max(0, (e.loaded - lastLoaded) / dt);
            smooth = smooth > 0 ? smooth * 0.55 + bps * 0.45 : bps;
          }
        }
        lastLoaded = e.loaded;
        lastTs = now;
        onProgress({
          loaded: e.loaded,
          total: e.total,
          computable: e.lengthComputable,
          pct: e.lengthComputable && e.total > 0 ? Math.min(100, Math.round(e.loaded / e.total * 100)) : 0,
          speed: smooth
        });
      };
      xhr.onload = function () {
        onProgress({ done: true, pct: 100 });
        if (xhr.status >= 200 && xhr.status < 300) resolve(xhr.responseText);
        else reject(new Error('服务器返回异常 HTTP ' + xhr.status + '：' + (xhr.responseText || '').slice(0, 160)));
      };
      xhr.onerror = function () { reject(new Error('网络错误，请检查连接')); };
      xhr.ontimeout = function () { reject(new Error('上传超时，请重试')); };
      xhr.send(fd);
    });
  }

  /* 批量上传图片（静态图 >5MB 高画质压缩至约 70%；动图原样保留） */
  function uploadImages(files, articleId, mode, onDone, statusEl) {
    if (!files || !files.length) return;
    if (!cfg.loggedIn) {
      alert('请先登录后再上传图片');
      location.href = 'login.php';
      return;
    }
    var fd = new FormData();
    fd.append('article_id', String(articleId || 0));
    fd.append('mode', mode || 'album');
    var totalBytes = 0;
    for (var i = 0; i < files.length; i++) {
      fd.append('images[]', files[i]);
      totalBytes += (files[i].size || 0);
    }
    var hud = getUploadHud();
    var titleEl = $('.uh-title', hud), pctEl = $('.uh-pct', hud), fillEl = $('.uh-fill', hud);
    var speedEl = $('.uh-speed', hud), bytesEl = $('.uh-bytes', hud);
    hud.classList.remove('processing', 'done');
    titleEl.textContent = '正在上传 ' + files.length + ' 张图片';
    pctEl.textContent = '0%';
    fillEl.style.width = '0%';
    speedEl.textContent = '准备中…';
    bytesEl.textContent = '共 ' + fmtSize(totalBytes);
    hud.hidden = false;
    if (statusEl) statusEl.textContent = '正在上传 ' + files.length + ' 张图片…';

    var hideTimer = null;
    function hideHud(delay) {
      if (hideTimer) clearTimeout(hideTimer);
      hideTimer = setTimeout(function () { hud.hidden = true; }, delay || 500);
    }
    xhrUpload(fd, function (p) {
      if (p.done) {
        // 网络发送完毕不等于处理完成：停在 90% 并提示服务端正在处理
        fillEl.style.width = '90%';
        pctEl.textContent = '处理中';
        speedEl.textContent = '上传完毕，服务器正在保存并生成缩略图…';
        bytesEl.textContent = fmtSize(totalBytes) + ' / ' + fmtSize(totalBytes);
        hud.classList.add('processing');
        if (statusEl) statusEl.textContent = '上传完毕，正在处理图片…';
        return;
      }
      var pct = p.computable ? Math.min(90, Math.round(p.pct * 0.9)) : 0;
      fillEl.style.width = pct + '%';
      pctEl.textContent = p.computable ? pct + '%' : '上传中';
      speedEl.textContent = p.speed > 0 ? fmtSpeed(p.speed) : '测量中…';
      bytesEl.textContent = fmtSize(p.loaded) + ' / ' + fmtSize(p.total || totalBytes);
      if (statusEl) statusEl.textContent = '上传中 ' + pct + '%' + (p.speed > 0 ? ' · ' + fmtSpeed(p.speed) : '');
    })
      .then(function (txt) {
        try { return JSON.parse(txt); }
        catch (e) { throw new Error('服务器返回异常：' + txt.slice(0, 160)); }
      })
      .then(function (data) {
        hud.classList.remove('processing');
        if (data && data.ok === false && data.error) {
          hideHud(1500);
          speedEl.textContent = '处理失败';
          if (statusEl) statusEl.textContent = '';
          alert(data.error);
          return;
        }
        var ok = (data.results || []).filter(function (x) { return !x.error; });
        var errs = (data.results || []).filter(function (x) { return !!x.error; });
        if (errs.length) alert(errs.map(function (x) { return x.error; }).join('\n'));
        if (ok.length) {
          var doneMsg = ok.length + ' 张图片上传完成';
          hud.classList.add('done');
          fillEl.style.width = '100%';
          pctEl.textContent = '100%';
          titleEl.textContent = '✓ ' + doneMsg;
          speedEl.textContent = '已完成';
          showToast('✓ ' + doneMsg);
          if (statusEl) statusEl.textContent = doneMsg;
          hideHud(2200);
          if (typeof onDone === 'function') {
            var group = statusEl && statusEl.closest('[data-upload-group]');
            if (group && group.getAttribute('data-on-upload') === 'reload') {
              try { sessionStorage.setItem('eblog_upload_notice', doneMsg); } catch (e) {}
              setTimeout(function () { location.reload(); }, 900);
            } else {
              onDone(ok);
            }
          }
        } else {
          hideHud(1500);
          if (statusEl) statusEl.textContent = '';
          alert('没有可上传的图片');
        }
      })
      .catch(function (e) {
        hud.classList.remove('processing');
        hideHud(1500);
        speedEl.textContent = '上传失败';
        if (statusEl) statusEl.textContent = '';
        alert('上传失败：' + (e && e.message ? e.message : '请检查网络或 PHP 上传配置'));
      });
  }

  function addCoverCandidate(it) {
    if (it.video || it.media_type === 'video') return; // 视频不能作为封面
    if (!window.EblogCoverCandidates) window.EblogCoverCandidates = [];
    window.EblogCoverCandidates.push({
      name: it.name || '', orig: it.orig, thumb: it.thumb || it.orig,
      orig_path: it.orig_path || '', animated: !!it.animated
    });
    if (window.EblogCoverPicker) window.EblogCoverPicker.refresh();
  }

  function bindUploadGroups() {
    $$('[data-upload-group]').forEach(function (group) {
      var btn = $('[data-upload-trigger]', group);
      var input = $('[data-upload-input]', group);
      var status = $('[data-upload-status]', group);
      if (!btn || !input) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        try {
          input.click();
        } catch (err) {
          input.style.position = 'static';
          input.style.width = '200px';
          input.style.height = '30px';
          input.style.opacity = '1';
          input.style.pointerEvents = 'auto';
          alert('浏览器拦截了自动选择文件，请点击出现的“选择文件”按钮');
        }
      });
      input.addEventListener('change', function () {
        var files = Array.prototype.slice.call(input.files || []);
        uploadImages(files,
          parseInt(group.getAttribute('data-article-id') || '0', 10),
          group.getAttribute('data-mode') || 'album',
          function (items) {
            var cb = group.getAttribute('data-on-upload');
            if (cb === 'editor' && window.EblogEditor && window.EblogEditor.insertImages) {
              window.EblogEditor.insertImages(items);
              items.forEach(addCoverCandidate);
            } else if (cb === 'cover') {
              // 不改变已选封面：默认模式仍指向第一张，已手动选中的保持原选择
              items.forEach(addCoverCandidate);
              if (window.EblogCoverPicker) window.EblogCoverPicker.refresh();
            } else if (cb === 'reload') {
              location.reload();
            } else if (cb === 'album') {
              items.forEach(addCoverCandidate);
              var grid = $('[data-photo-grid]', group) || $('#photo-grid');
              if (grid && window.EblogRender && window.EblogRender.appendPhotos) {
                window.EblogRender.appendPhotos(grid, items);
              } else {
                location.reload();
              }
            }
          },
          status);
        input.value = '';
      });
    });
  }

  /* 相册缩略图点击（支持左右箭头翻看上一张/下一张） */
  function bindPhotoThumbs() {
    $$('[data-photo-item]').forEach(function (el, idx) {
      el.setAttribute('data-list-index', String(idx));
      var img = $('img', el);
      if (!img) return;
      img.onclick = function () {
        var list = collectLightboxList();
        var id = parseInt(el.getAttribute('data-attach-id') || '0', 10);
        var i = parseInt(el.getAttribute('data-list-index') || '0', 10);
        for (var k = 0; k < list.length; k++) {
          if (list[k].attachId === id && id > 0) { i = k; break; }
        }
        if (i < 0 || i >= list.length) i = 0;
        openLightbox(list[i], list, i);
      };
    });
    function openExtraImage(img) {
      var list = collectLightboxList();
      var orig = img.getAttribute('data-orig') || img.src;
      var found = -1;
      for (var k = 0; k < list.length; k++) {
        if (list[k].orig === orig || list[k].view === img.src) { found = k; break; }
      }
      if (found < 0) {
        list.push({ title: img.getAttribute('alt') || '图片预览', view: img.src, orig: orig,
          thumb: img.src, attachId: 0, animated: false, mediaType: 'image', takenAt: '' });
        found = list.length - 1;
      }
      openLightbox(list[found], list, found);
    }
    $$('[data-view-image]').forEach(function (img) {
      img.onclick = function () { openExtraImage(img); };
    });
    $$('.article-content img').forEach(function (img) {
      img.onclick = function () { openExtraImage(img); };
    });
  }

  /* 管理员权限校验（V6 按账号角色） */
  function requireAdmin(callback) {
    if (cfg.isAdmin) { callback(); return; }
    if (!cfg.loggedIn) {
      alert('请先登录');
      location.href = 'login.php';
      return;
    }
    alert('需要管理员权限，请联系管理员');
  }

  /* 删除文章的联动确认 */
  function bindDeleteArticle() {
    $$('[data-delete-article]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var title = form.getAttribute('data-title') || '该文章';
        if (!confirm('确定删除《' + title + '》吗？\n将同步删除正文、插入的图片、附件图片及全部评论，不可恢复。')) return;
        requireAdmin(function () { form.submit(); });
      });
    });
  }

  /* ---------------- 表情与颜色弹出选择器 ---------------- */
  var EMOJIS = [
    '😀','😃','😄','😁','😆','😅','😂','🤣','😊','😇','🙂','🙃','😉','😍','🥰','😘',
    '😋','😜','🤪','🤗','🤔','🤭','😏','😒','😞','😔','😟','😢','😭','😤','😠','😡',
    '🤯','😳','🥵','🥶','😱','😨','🥺','😴','🤒','🤕','😎','🤓','🧐','🥳','😌','😬',
    '👍','👎','👏','🙌','💪','✌️','🤞','🤟','👌','🤙','🙏','👋','🤝','💕','❤️','💖',
    '💗','💓','💞','💘','🧡','💛','💚','💙','💜','🖤','💐','🌸','🌻','🌹','🍀','🌈',
    '☀️','🌙','⭐','✨','🎉','🎂','🎁','🎈','🎊','🍎','🍓','🍉','🍌','🍰','🍺','🍻',
    '☕','🍵','🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐨','🐯','🦁','🐮','🐷','🐸',
    '🐵','🐔','🐧','🐦','🕊️','🐟','🐬','🐳','🌺','🌿','🍁','🍂','🚗','🚕','✈️','🚀',
    '🏠','🏡','🏖️','🏔️','🌊','🏝️','🎵','🎶','📷','📸','💡','📝','✅','❌','💯','🔥'
  ];
  var COLORS = ['#2c3e50','#e74c3c','#ff6b6b','#e67e22','#f1c40f','#2ecc71','#1abc9c',
    '#3498db','#2c6fa8','#9b59b6','#e84393','#795548','#ffffff','#000000','#7f8c8d','#ff99cc'];

  function closePopups(except) {
    $$('.emoji-panel, .color-pop, .table-picker, .shape-panel').forEach(function (p) {
      if (p !== except) p.hidden = true;
    });
  }
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.emoji-wrap')) closePopups(null);
  });

  function buildEmojiPanel(targetId) {
    var panel = document.createElement('div');
    panel.className = 'emoji-panel';
    panel.hidden = true;
    EMOJIS.forEach(function (em) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = em;
      b.title = em;
      b.addEventListener('click', function () {
        insertIntoEditable(targetId, em);
        panel.hidden = true;
      });
      panel.appendChild(b);
    });
    return panel;
  }

  function buildColorPanel(targetId, mode) {
    var panel = document.createElement('div');
    panel.className = 'color-pop';
    panel.hidden = true;
    COLORS.forEach(function (color) {
      var b = document.createElement('button');
      b.type = 'button';
      b.style.background = color;
      b.title = color;
      b.addEventListener('click', function () {
        applyColor(targetId, mode, color);
        panel.hidden = true;
      });
      panel.appendChild(b);
    });
    var reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'color-reset';
    reset.textContent = '恢复默认';
    reset.addEventListener('click', function () {
      applyColor(targetId, mode, 'inherit');
      panel.hidden = true;
    });
    panel.appendChild(reset);
    return panel;
  }

  /* ---------------- 富文本编辑器与可编辑区域 ---------------- */
  var savedRanges = {};
  var activeEditable = null;

  function currentEditable() {
    return activeEditable && activeEditable.isConnected !== false ? activeEditable : $('#editor-area');
  }
  function saveRange(el) {
    if (!el) return;
    var sel = window.getSelection();
    if (sel && sel.rangeCount && el.contains(sel.anchorNode)) {
      savedRanges[el.id || 'editor-area'] = sel.getRangeAt(0).cloneRange();
    }
  }
  function restoreRange(el) {
    if (!el) return;
    activeEditable = el;
    el.focus();
    var r = savedRanges[el.id || 'editor-area'];
    if (r && el.contains(r.commonAncestorContainer)) {
      try {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(r);
      } catch (e) {}
    } else {
      var range = document.createRange();
      range.selectNodeContents(el);
      range.collapse(false);
      var sel2 = window.getSelection();
      sel2.removeAllRanges();
      sel2.addRange(range);
    }
  }
  function insertIntoEditable(targetId, text) {
    var el = document.getElementById(targetId);
    if (!el) return;
    restoreRange(el);
    var ok = false;
    try { ok = document.execCommand('insertText', false, text); } catch (e) {}
    if (!ok) {
      var sel = window.getSelection();
      if (sel && sel.rangeCount) {
        var r = sel.getRangeAt(0);
        r.deleteContents();
        var node = document.createTextNode(text);
        r.insertNode(node);
        r.setStartAfter(node);
        r.collapse(true);
        sel.removeAllRanges();
        sel.addRange(r);
      } else {
        el.appendChild(document.createTextNode(text));
      }
    }
    saveRange(el);
  }
  function applyColor(targetId, mode, color) {
    var el = document.getElementById(targetId);
    if (!el) return;
    restoreRange(el);
    document.execCommand('styleWithCSS', false, 'true');
    document.execCommand(mode, false, color);
    saveRange(el);
  }
  function normalizeFontTags(root) {
    $$('font', root).forEach(function (f) {
      var style = [];
      if (f.getAttribute('color')) style.push('color: ' + f.getAttribute('color'));
      if (f.getAttribute('face')) style.push('font-family: ' + f.getAttribute('face'));
      var size = parseInt(f.getAttribute('size') || '0', 10);
      var sizeMap = {1: 10, 2: 13, 3: 16, 4: 18, 5: 24, 6: 32, 7: 48};
      if (sizeMap[size]) style.push('font-size: ' + sizeMap[size] + 'px');
      var span = document.createElement('span');
      if (style.length) span.setAttribute('style', style.join('; '));
      while (f.firstChild) span.appendChild(f.firstChild);
      f.parentNode.replaceChild(span, f);
    });
  }

  /* 正文图片按比例拖拽缩放 */
  var resizeHandle = document.createElement('div');
  resizeHandle.id = 'eb-resize-handle';
  resizeHandle.hidden = true;
  document.body.appendChild(resizeHandle);
  var selectedImg = null;

  function clearImageSelection() {
    if (selectedImg) selectedImg.classList.remove('eb-img-selected');
    selectedImg = null;
    resizeHandle.hidden = true;
    var bar = $('#img-size-bar');
    if (bar) bar.hidden = true;
  }
  function positionHandle() {
    if (!selectedImg || !selectedImg.isConnected) { clearImageSelection(); return; }
    var r = selectedImg.getBoundingClientRect();
    resizeHandle.style.left = (r.right - 7) + 'px';
    resizeHandle.style.top = (r.bottom - 7) + 'px';
    var readout = $('#img-size-readout');
    if (readout) readout.textContent = '宽 ' + Math.round(r.width) + 'px' + (selectedImg.naturalWidth ? ' / 原 ' + selectedImg.naturalWidth + 'px' : '');
  }
  function selectImage(img) {
    if (!img || !img.closest('#editor-area')) return;
    if (selectedImg && selectedImg !== img) selectedImg.classList.remove('eb-img-selected');
    selectedImg = img;
    img.classList.add('eb-img-selected');
    resizeHandle.hidden = false;
    var bar = $('#img-size-bar');
    if (bar) bar.hidden = false;
    positionHandle();
  }
  function setImageWidth(img, width) {
    var host = $('#editor-area');
    var maxW = host ? Math.max(160, host.clientWidth - 36) : 900;
    width = Math.max(60, Math.min(width, maxW));
    img.style.width = Math.round(width) + 'px';
    img.style.height = 'auto';
    img.removeAttribute('width');
    img.removeAttribute('height');
    positionHandle();
    saveRange(host);
  }
  resizeHandle.addEventListener('mousedown', function (e) {
    if (!selectedImg) return;
    e.preventDefault();
    e.stopPropagation();
    var img = selectedImg;
    var startX = e.clientX;
    var startW = img.getBoundingClientRect().width;
    document.body.style.userSelect = 'none';
    var onMove = function (ev) {
      setImageWidth(img, startW + (ev.clientX - startX));
    };
    var onUp = function () {
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
      document.body.style.userSelect = '';
      positionHandle();
      saveRange($('#editor-area'));
    };
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
  });
  /* 手机端触摸拖拽缩放（与鼠标共用 setImageWidth） */
  resizeHandle.addEventListener('touchstart', function (e) {
    if (!selectedImg || !e.touches.length) return;
    e.preventDefault();
    e.stopPropagation();
    var img = selectedImg;
    var startX = e.touches[0].clientX;
    var startW = img.getBoundingClientRect().width;
    var onTouchMove = function (ev) {
      if (!ev.touches.length) return;
      ev.preventDefault();
      setImageWidth(img, startW + (ev.touches[0].clientX - startX));
    };
    var onTouchEnd = function () {
      document.removeEventListener('touchmove', onTouchMove);
      document.removeEventListener('touchend', onTouchEnd);
      document.removeEventListener('touchcancel', onTouchEnd);
      positionHandle();
      saveRange($('#editor-area'));
    };
    document.addEventListener('touchmove', onTouchMove, { passive: false });
    document.addEventListener('touchend', onTouchEnd);
    document.addEventListener('touchcancel', onTouchEnd);
  }, { passive: false });
  var editorHost = $('#editor-area');
  if (editorHost) {
    editorHost.addEventListener('touchstart', function (e) {
      var img = e.target && e.target.closest ? e.target.closest('img') : null;
      if (img) selectImage(img);
    }, { passive: true });
  }
  $$('[data-img-size]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!selectedImg) return;
      var kind = btn.getAttribute('data-img-size');
      var nat = selectedImg.naturalWidth || parseInt(selectedImg.getAttribute('data-nat-w') || '0', 10);
      var host = $('#editor-area');
      var maxW = host ? host.clientWidth - 36 : 900;
      if (kind === 'fit') {
        setImageWidth(selectedImg, maxW);
      } else if (nat > 0) {
        setImageWidth(selectedImg, nat * (parseInt(kind, 10) / 100));
      } else {
        setImageWidth(selectedImg, maxW * (parseInt(kind, 10) / 100));
      }
    });
  });
  window.addEventListener('resize', function () { if (selectedImg) positionHandle(); });
  window.addEventListener('scroll', function () { if (selectedImg) positionHandle(); }, true);

  document.addEventListener('selectionchange', function () {
    var sel = window.getSelection();
    var editor = $('#editor-area');
    if (!editor || !sel || !sel.rangeCount) return;
    var node = sel.anchorNode;
    if (node && editor.contains(node)) {
      var el = node.nodeType === 1 ? node : node.parentNode;
      var img = el && el.nodeName === 'IMG' ? el : (el && el.closest ? el.closest('img') : null);
      if (img) selectImage(img);
      saveRange(editor);
    }
  });

  $$('[data-emoji-target]').forEach(function (btn) {
    var wrap = btn.closest('.emoji-wrap') || btn.parentNode;
    var panel = buildEmojiPanel(btn.getAttribute('data-emoji-target'));
    wrap.appendChild(panel);
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var wasHidden = panel.hidden;
      closePopups(panel);
      panel.hidden = !wasHidden;
    });
  });
  $$('[data-color-target]').forEach(function (btn) {
    var wrap = btn.closest('.emoji-wrap') || btn.parentNode;
    var panel = buildColorPanel(btn.getAttribute('data-color-target'), btn.getAttribute('data-color-mode') || 'foreColor');
    wrap.appendChild(panel);
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var wasHidden = panel.hidden;
      closePopups(panel);
      panel.hidden = !wasHidden;
    });
  });
  $$('.editor-area').forEach(function (el) {
    if (!el.id) el.id = 'editor-' + Math.random().toString(36).slice(2, 8);
    el.addEventListener('keyup', function () { saveRange(el); });
    el.addEventListener('mouseup', function () { saveRange(el); });
    el.addEventListener('focusin', function () { activeEditable = el; });
    el.addEventListener('click', function (e) {
      if (e.target.nodeName === 'IMG' && el.id === 'editor-area') {
        selectImage(e.target);
      } else if (el.id === 'editor-area') {
        clearImageSelection();
      }
    });
  });

  $$('[data-cmd]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    btn.addEventListener('click', function () {
      var host = btn.closest('form') || btn.closest('.panel') || document;
      var el = $('#editor-area', host) || $('#cm-content', host) || currentEditable();
      restoreRange(el);
      var cmd = btn.getAttribute('data-cmd');
      var val = btn.getAttribute('data-val') || null;
      if (cmd === 'formatBlock') val = '<' + (btn.getAttribute('data-val') || 'p') + '>';
      if (cmd === 'createLink') {
        var url = prompt('请输入链接地址（http:// 或 https://）：', 'https://');
        if (!url || !/^https?:\/\//i.test(url.trim())) return;
        val = url.trim();
      }
      document.execCommand(cmd, false, val);
      saveRange(el);
    });
  });

  /* 插入表格与形状 */
  var SHAPE_ITEMS = [
    { name: '矩形', html: '<span style="display:inline-block; width:90px; height:50px; background-color:#ff6b6b; border-radius:6px; margin:6px 4px; vertical-align:middle;"></span>' },
    { name: '圆形', html: '<span style="display:inline-block; width:64px; height:64px; background-color:#7fcfc3; border-radius:50%; margin:6px 4px; vertical-align:middle;"></span>' },
    { name: '三角形', html: '<span style="font-size:48px; color:#f6b93b; line-height:1; margin:6px 4px; vertical-align:middle;">▲</span>' },
    { name: '五角星', html: '<span style="font-size:48px; color:#f6b93b; line-height:1; margin:6px 4px; vertical-align:middle;">★</span>' },
    { name: '心形', html: '<span style="font-size:48px; color:#e74c3c; line-height:1; margin:6px 4px; vertical-align:middle;">♥</span>' },
    { name: '菱形', html: '<span style="font-size:48px; color:#9b59b6; line-height:1; margin:6px 4px; vertical-align:middle;">◆</span>' },
    { name: '箭头', html: '<span style="font-size:44px; color:#2c6fa8; line-height:1; margin:6px 4px; vertical-align:middle;">➜</span>' },
    { name: '圆角标签', html: '<span style="display:inline-block; padding:6px 16px; background-color:#eef4fa; border:1px solid #b8cfe3; border-radius:16px; color:#2c6fa8; margin:6px 4px;">标签</span>' }
  ];
  function insertEditorHtml(html) {
    var el = $('#editor-area') || currentEditable();
    if (!el) return;
    restoreRange(el);
    document.execCommand('insertHTML', false, html);
    saveRange(el);
  }
  function makePickerPanel(cls, title, cols) {
    var panel = document.createElement('div');
    panel.className = cls;
    panel.hidden = true;
    var head = document.createElement('div');
    head.className = 'picker-title';
    head.textContent = title;
    panel.appendChild(head);
    var grid = document.createElement('div');
    grid.className = 'picker-grid';
    grid.style.gridTemplateColumns = 'repeat(' + cols + ',1fr)';
    panel.appendChild(grid);
    return { panel: panel, grid: grid };
  }
  $$('[data-insert-table]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    var wrap = btn.closest('.emoji-wrap');
    if (!wrap) return;
    var picker = makePickerPanel('table-picker', '插入表格（行 × 列）', 6);
    wrap.appendChild(picker.panel);
    for (var r = 1; r <= 6; r++) {
      for (var c = 1; c <= 6; c++) {
        (function (rows, cols) {
          var b = document.createElement('button');
          b.type = 'button';
          b.textContent = rows + '×' + cols;
          b.title = '插入 ' + rows + ' 行 ' + cols + ' 列表格';
          b.addEventListener('click', function () {
            var html = '<table><tbody>';
            for (var i = 0; i < rows; i++) {
              html += '<tr>';
              for (var j = 0; j < cols; j++) html += '<td><br></td>';
              html += '</tr>';
            }
            html += '</tbody></table><p><br></p>';
            insertEditorHtml(html);
            picker.panel.hidden = true;
          });
          picker.grid.appendChild(b);
        })(r, c);
      }
    }
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      closePopups(picker.panel);
      picker.panel.hidden = !picker.panel.hidden;
    });
  });
  $$('[data-shape-trigger]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    var wrap = btn.closest('.emoji-wrap');
    if (!wrap) return;
    var picker = makePickerPanel('shape-panel', '插入形状', 4);
    wrap.appendChild(picker.panel);
    SHAPE_ITEMS.forEach(function (it) {
      var b = document.createElement('button');
      b.type = 'button';
      b.title = it.name;
      b.innerHTML = it.html;
      b.addEventListener('click', function () {
        insertEditorHtml(it.html);
        picker.panel.hidden = true;
      });
      picker.grid.appendChild(b);
    });
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      closePopups(picker.panel);
      picker.panel.hidden = !picker.panel.hidden;
    });
  });

  /* 字号设置：直接为选区文字包裹 span style，避免 styleWithCSS 开启后 fontSize 命令失效 */
  function applyFontSize(targetId, px) {
    var el = document.getElementById(targetId);
    if (!el || !px) return false;
    restoreRange(el);
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return false;
    var range = sel.getRangeAt(0);
    if (range.collapsed) {
      alert('请先选中要调整字号的文字');
      return false;
    }
    var frag = range.extractContents();
    function walk(node) {
      if (node.nodeType === 3) {
        if (!node.nodeValue || !node.nodeValue.replace(/\s/g, '')) return;
        var parent = node.parentNode;
        if (!parent) return;
        if (parent.nodeName === 'SPAN' && parent.style) {
          parent.style.fontSize = px + 'px';
          return;
        }
        var span = document.createElement('span');
        span.style.fontSize = px + 'px';
        parent.insertBefore(span, node);
        span.appendChild(node);
      } else if (node.nodeType === 1 || node.nodeType === 11) {
        Array.prototype.slice.call(node.childNodes).forEach(walk);
      }
    }
    walk(frag);
    var first = frag.firstChild;
    var last = frag.lastChild;
    range.insertNode(frag);
    normalizeFontTags(el);
    if (first && last) {
      var nr = document.createRange();
      nr.setStartBefore(first);
      nr.setEndAfter(last);
      sel.removeAllRanges();
      sel.addRange(nr);
    }
    saveRange(el);
    return true;
  }
  var fontSel = $('#editor-fontsize');
  if (fontSel) {
    fontSel.addEventListener('change', function () {
      if (fontSel.value !== '') applyFontSize('editor-area', fontSel.value);
      fontSel.value = '';
    });
  }
  var familySel = $('#editor-fontfamily');
  if (familySel) {
    familySel.addEventListener('change', function () {
      var el = $('#editor-area');
      restoreRange(el);
      document.execCommand('fontName', false, familySel.value);
      normalizeFontTags(el);
      saveRange(el);
      familySel.value = '';
    });
  }

  window.EblogEditor = {
    beforeSubmit: function () {
      $$('.editor-area').forEach(normalizeFontTags);
      clearImageSelection();
    },
    insertImages: function (items) {
      var editor = $('#editor-area');
      if (!editor) return;
      restoreRange(editor);
      var sel = window.getSelection();
      var range = (sel && sel.rangeCount && editor.contains(sel.anchorNode))
        ? sel.getRangeAt(0) : null;
      var firstImg = null;
      var maxW = Math.max(160, editor.clientWidth - 36);
      items.forEach(function (it) {
        var p = document.createElement('p');
        var isVideo = !!it.video || it.media_type === 'video';
        var media = document.createElement(isVideo ? 'video' : 'img');
        media.src = it.orig;
        if (isVideo) {
          media.setAttribute('controls', '');
          media.setAttribute('playsinline', '');
          media.style.maxWidth = Math.min(600, maxW) + 'px';
        } else {
          media.alt = it.name || '';
          media.style.width = Math.min(600, maxW) + 'px';
          media.style.height = 'auto';
        }
        p.appendChild(media);
        if (range) {
          range.deleteContents();
          range.insertNode(p);
          range.setStartAfter(p);
          range.collapse(true);
        } else {
          editor.appendChild(p);
        }
        if (!isVideo && !firstImg) firstImg = media;
      });
      if (firstImg) {
        selectImage(firstImg);
        // 记录原图宽度供百分比按钮使用
        var probe = new Image();
        probe.onload = function () { firstImg.setAttribute('data-nat-w', String(probe.naturalWidth)); };
        probe.src = firstImg.src;
      }
      saveRange(editor);
    }
  };

  /* ---------------- 封面图选择（默认第一张，可从已上传图片中改选） ---------------- */
  if ($('#cover-picker')) {
    var coverInput = $('#cover-input');
    var coverPreview = $('#cover-preview');
    var coverThumbs = $('#cover-thumbs');
    var candidates = window.EblogCoverCandidates || [];

    function effectiveCover() {
      var val = coverInput.value === 'none' ? '' : coverInput.value;
      if (val === '') {
        return candidates.length ? (candidates[0].orig_path || candidates[0].orig || '') : '';
      }
      return val;
    }
    function renderPreview() {
      var val = effectiveCover();
      if (val === '') {
        coverPreview.innerHTML = '<span class="no-cover">暂未上传图片，发布后不显示封面</span>';
        return;
      }
      var found = null;
      candidates.forEach(function (c) { if (c.orig_path === val || c.orig === val) found = c; });
      var src = found ? (found.animated ? found.orig : (found.thumb || found.orig)) : val;
      var isDefault = coverInput.value === '' || coverInput.value === 'none';
      coverPreview.innerHTML = '<img src="' + src.replace(/"/g, '&quot;') + '" alt="封面预览">' +
        (found && found.animated ? '<span class="cover-gif">动图</span>' : '') +
        (isDefault ? '<span class="cover-tag">默认封面 · 第一张</span>' : '<span class="cover-tag">已选封面</span>');
    }
    function renderThumbs() {
      var active = effectiveCover();
      coverThumbs.innerHTML = '';
      candidates.forEach(function (c) {
        var div = document.createElement('div');
        div.className = 'cover-thumb' + ((active === c.orig_path || active === c.orig) ? ' active' : '');
        div.title = c.name || '选择为封面';
        div.innerHTML = '<img src="' + (c.thumb || c.orig).replace(/"/g, '&quot;') + '" alt="' +
          (c.name || '').replace(/"/g, '&quot;') + '" loading="lazy">' +
          (c.animated ? '<span class="cover-gif">动图</span>' : '') +
          '<span class="ct-name">' + (c.name || '图片').replace(/</g, '&lt;') + '</span>';
        div.addEventListener('click', function () {
          coverInput.value = c.orig_path || c.orig;
          renderThumbs();
          renderPreview();
        });
        coverThumbs.appendChild(div);
      });
    }
    $('#cover-auto').addEventListener('click', function () {
      coverInput.value = ''; renderThumbs(); renderPreview();
    });
    window.EblogCoverPicker = {
      refresh: function () { renderThumbs(); renderPreview(); },
      remove: function (origUrl) {
        if (!origUrl) return;
        for (var i = candidates.length - 1; i >= 0; i--) {
          var c = candidates[i];
          if (c.orig === origUrl || c.orig_path === origUrl) {
            if (coverInput.value === c.orig_path || coverInput.value === c.orig) coverInput.value = '';
            candidates.splice(i, 1);
          }
        }
        renderThumbs();
        renderPreview();
      }
    };
    renderThumbs();
    renderPreview();
  }

  window.EblogRender = {
    appendPhotos: function (grid, items) {
      var empty = $('.empty-tip', grid.parentNode);
      if (empty) empty.parentNode.removeChild(empty);
      items.forEach(function (it) {
        var isVideo = !!it.video || it.media_type === 'video';
        var div = document.createElement('div');
        div.className = 'photo-item' + (isVideo ? ' video-item' : '');
        div.setAttribute('data-photo-item', '');
        div.setAttribute('data-attach-id', String(it.id || 0));
        div.setAttribute('data-name', it.name || '图片');
        div.setAttribute('data-orig', it.orig);
        div.setAttribute('data-view', it.view);
        div.setAttribute('data-media-type', isVideo ? 'video' : 'image');
        div.setAttribute('data-taken-at', it.taken_at || '');
        div.setAttribute('data-can-delete', '1');
        if (it.animated) div.setAttribute('data-animated', '1');
        var thumb = it.thumb || (isVideo ? 'assets/video-poster.svg' : it.orig);
        div.innerHTML = '<img src="' + thumb + '" alt="' + (it.name || '').replace(/"/g, '&quot;') + '" loading="lazy">' +
          (isVideo ? '<span class="video-badge">▶ 视频</span>' : '') +
          (it.animated ? '<span class="cover-gif">动图</span>' : '') +
          '<div class="photo-cap"><span class="photo-name" title="' + (it.name || '').replace(/"/g, '&quot;') + '">' + (it.name || '').replace(/</g, '&lt;') + '</span><span class="photo-uploader">上传者：' + (cfg.nickname || '家庭成员').replace(/</g, '&lt;') + '</span></div>' +
          '<button type="button" class="photo-del" title="删除">&times;</button>';
        grid.appendChild(div);
      });
      bindPhotoThumbs();
      bindPhotoDelete();
    }
  };

  function bindPhotoDelete() {
    $$('[data-photo-item] .photo-del').forEach(function (btn) {
      btn.onclick = function () {
        var el = btn.closest('[data-photo-item]');
        if (!el || !confirm('确定删除这张图片吗？')) return;
        var fd = new FormData();
        fd.append('id', el.getAttribute('data-attach-id') || '0');
        fetch('delete_image.php', { method: 'POST', body: fd })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.ok) {
              if (window.EblogCoverPicker) window.EblogCoverPicker.remove(el.getAttribute('data-orig') || '');
              el.parentNode.removeChild(el);
            } else alert(data.error || '删除失败');
          });
      };
    });
  }

  /* 正文直接粘贴截图 / 拖拽图片上传并插入光标位置 */
  function editorImageFiles(dataTransfer) {
    if (!dataTransfer) return [];
    var list = [];
    var items = dataTransfer.items || [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].kind === 'file' && /^(image|video)\//i.test(items[i].type)) {
        var f = items[i].getAsFile && items[i].getAsFile();
        if (f) list.push(f);
      }
    }
    if (!list.length && dataTransfer.files && dataTransfer.files.length) {
      var fs = dataTransfer.files;
      for (var j = 0; j < fs.length; j++) {
        if (/^(image|video)\//i.test(fs[j].type)) list.push(fs[j]);
      }
    }
    return list;
  }
  function insertUploadedToEditor(files) {
    var editor = $('#editor-area');
    if (!editor || !files.length) return;
    saveRange(editor);
    var articleId = parseInt(editor.getAttribute('data-article-id') || '0', 10);
    var status = $('[data-on-upload="editor"] [data-upload-status]');
    uploadImages(files, articleId, 'content', function (items) {
      if (window.EblogEditor && window.EblogEditor.insertImages) {
        window.EblogEditor.insertImages(items);
      }
      items.forEach(addCoverCandidate);
    }, status);
  }
  function bindEditorPaste() {
    var editor = $('#editor-area');
    if (!editor) return;
    editor.addEventListener('paste', function (e) {
      var cd = e.clipboardData || window.clipboardData;
      if (!cd) return;
      var files = editorImageFiles(cd);
      if (files.length) {
        e.preventDefault();
        insertUploadedToEditor(files);
        return;
      }
      // 阻止把 data:base64 内嵌图片直接粘进正文（提交时会被安全过滤丢弃）
      var html = cd.getData ? cd.getData('text/html') : '';
      if (/<img[^>]+src=["']?\s*data:image\//i.test(html)) {
        e.preventDefault();
        alert('请按 Ctrl+V 粘贴剪贴板中的截图，或点击“添加图片”上传文件');
      }
    });
  }
  function bindEditorDrop() {
    var editor = $('#editor-area');
    if (!editor) return;
    editor.addEventListener('dragover', function (e) {
      if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) {
        e.preventDefault();
        editor.classList.add('drag-over');
      }
    });
    editor.addEventListener('dragleave', function () { editor.classList.remove('drag-over'); });
    editor.addEventListener('drop', function (e) {
      if (!e.dataTransfer) return;
      var files = editorImageFiles(e.dataTransfer);
      if (!files.length) return;
      e.preventDefault();
      editor.classList.remove('drag-over');
      insertUploadedToEditor(files);
    });
  }

  /* 离开撰写页时清理未提交的临时上传图片，避免下次打开仍显示旧封面候选 */
  window.addEventListener('pagehide', function () {
    if (!$('#cover-picker') || !$('[data-upload-group][data-article-id="0"]')) return;
    if (!window.EblogCoverCandidates || !window.EblogCoverCandidates.length) return;
    if (navigator.sendBeacon) {
      navigator.sendBeacon('cleanup_tmp.php');
    }
  });

  /* 移动端侧滑抽屉：收纳顶部导航、当前页侧边栏与账号入口 */
  function bindDrawer() {
    var toggle = $('#menu-toggle');
    var drawer = $('#mobile-drawer');
    var mask = $('#drawer-mask');
    if (!toggle || !drawer || !mask) return;
    var closeBtn = $('#drawer-close');
    var navBox = $('#drawer-nav');
    var sideBox = $('#drawer-side');
    var footBox = $('#drawer-foot');

    function cloneClean(el) {
      if (!el) return '';
      var box = document.createElement('div');
      box.innerHTML = el.innerHTML;
      $$('[id]', box).forEach(function (n) { n.removeAttribute('id'); });
      return box.innerHTML;
    }
    if (navBox) navBox.innerHTML = cloneClean($('.site-nav .nav-inner'));
    if (sideBox) sideBox.innerHTML = cloneClean($('.admin-sidebar') || $('.sidebar'));
    if (footBox) footBox.innerHTML = cloneClean($('.header-account'));

    var closeTimer = null;
    function openDrawer() {
      if (closeTimer) clearTimeout(closeTimer);
      drawer.hidden = false;
      mask.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      requestAnimationFrame(function () { document.body.classList.add('drawer-open'); });
    }
    function closeDrawer() {
      document.body.classList.remove('drawer-open');
      toggle.setAttribute('aria-expanded', 'false');
      if (closeTimer) clearTimeout(closeTimer);
      closeTimer = setTimeout(function () {
        if (!document.body.classList.contains('drawer-open')) {
          drawer.hidden = true;
          mask.hidden = true;
        }
      }, 260);
    }
    toggle.addEventListener('click', function () {
      if (document.body.classList.contains('drawer-open')) closeDrawer();
      else openDrawer();
    });
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    mask.addEventListener('click', closeDrawer);
    drawer.addEventListener('click', function (e) {
      if (e.target && e.target.closest && e.target.closest('a')) closeDrawer();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && document.body.classList.contains('drawer-open')) closeDrawer();
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 860 && document.body.classList.contains('drawer-open')) closeDrawer();
    });
  }

  /* 人物 / 地点 / 标签编辑弹窗（文章详情页） */
  function bindTagModal() {
    var modal = $('#tag-modal');
    if (!modal) return;
    var form = $('#tag-modal-form');
    var msg = $('#tag-modal-msg');
    function close() { modal.hidden = true; if (msg) msg.textContent = ''; }
    $$('[data-tag-close]', modal).forEach(function (el) {
      el.addEventListener('click', close);
    });
    $$('[data-tag-edit]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var articleId = btn.getAttribute('data-article-id') || '0';
        var attachId = btn.getAttribute('data-attachment-id') || '0';
        var data = (window.EblogArticleTags || {})[attachId] || {};
        $('#tag-article-id').value = articleId;
        $('#tag-attachment-id').value = attachId;
        $('#tag-persons').value = data.person || '';
        $('#tag-places').value = data.place || '';
        $('#tag-tags').value = data.tag || '';
        $('#tag-modal-title').textContent = attachId === '0' ? '设置文章标签（应用于全部照片）' : '设置这张照片的标签';
        if (msg) msg.textContent = '';
        modal.hidden = false;
      });
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form);
      fetch('tag_save.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) {
          var ct = r.headers.get('content-type') || '';
          if (r.ok && ct.indexOf('json') !== -1) return r.json();
          return r.text().then(function (t) {
            var detail = t.indexOf('Fatal error') !== -1 ? '：服务端执行出错' : '';
            throw new Error('保存失败（HTTP ' + r.status + '）' + detail);
          });
        })
        .then(function (data) {
          if (data.ok) {
            if (msg) msg.textContent = '标签已保存，正在刷新…';
            location.reload();
          } else if (msg) {
            msg.textContent = data.error || '保存失败';
          }
        })
        .catch(function (err) {
          if (msg) msg.textContent = (err && err.message) ? err.message : '网络错误，保存失败';
        });
    });
  }

  function initPage() {
    try {
      var notice = sessionStorage.getItem('eblog_upload_notice');
      if (notice) {
        sessionStorage.removeItem('eblog_upload_notice');
        showToast('✓ ' + notice);
      }
    } catch (e) {}
    bindDrawer();
    bindUploadGroups();
    bindPhotoThumbs();
    bindPhotoDelete();
    bindDeleteArticle();
    bindEditorPaste();
    bindEditorDrop();
    bindTagModal();
    // 修正缩放手柄定位方式
    resizeHandle.style.position = 'fixed';
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPage);
  } else {
    initPage();
  }
})();
