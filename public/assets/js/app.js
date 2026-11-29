(function () {
    'use strict';

    function formatBytesCompact(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function canvasToBlobPromise(canvas, mime, quality) {
        return new Promise(function (resolve) {
            if (!canvas.toBlob) {
                resolve(null);
                return;
            }
            try {
                canvas.toBlob(function (blob) { resolve(blob || null); }, mime, quality);
            } catch (e) {
                resolve(null);
            }
        });
    }

    function loadImageElement(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                resolve(img);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('Image decode failed'));
            };
            img.src = url;
        });
    }

    /**
     * Compress & resize an image in the browser using Canvas before upload.
     * - Preserves animated GIFs untouched.
     * - Caps width/height at maxDimension (never upscales).
     * - Prefers WebP (preserves alpha + high compression), falls back to JPEG.
     * - Strips EXIF metadata automatically via canvas re-encoding.
     * - Never returns a file larger than the original unless resized.
     */
    function compressImageFile(file, opts) {
        var origSize = file ? file.size : 0;
        var fallback = { file: file, originalSize: origSize, finalSize: origSize, compressed: false };
        if (!file || !file.type || file.type === 'image/gif' || file.type.indexOf('image/') !== 0) {
            return Promise.resolve(fallback);
        }

        var maxDim = (opts && opts.maxDimension) || 1920;
        var quality = (opts && typeof opts.quality === 'number') ? opts.quality : 0.82;

        return loadImageElement(file).then(function (img) {
            var srcW = img.naturalWidth || img.width;
            var srcH = img.naturalHeight || img.height;
            if (!srcW || !srcH) return fallback;

            var scale = Math.min(1, maxDim / Math.max(srcW, srcH));
            var dstW = Math.max(1, Math.round(srcW * scale));
            var dstH = Math.max(1, Math.round(srcH * scale));
            var wasResized = dstW < srcW || dstH < srcH;

            var canvas = document.createElement('canvas');
            canvas.width = dstW;
            canvas.height = dstH;
            var ctx = canvas.getContext('2d');
            if (!ctx) return fallback;
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, 0, 0, dstW, dstH);

            // Try WebP first (supports transparency and great compression for screenshots & photos)
            return canvasToBlobPromise(canvas, 'image/webp', quality).then(function (webpBlob) {
                if (webpBlob && webpBlob.type === 'image/webp') {
                    return { blob: webpBlob, ext: 'webp', mime: 'image/webp' };
                }
                // Fallback to JPEG for browsers without WebP encoding
                if (file.type === 'image/jpeg') {
                    return canvasToBlobPromise(canvas, 'image/jpeg', quality).then(function (jpgBlob) {
                        return jpgBlob ? { blob: jpgBlob, ext: 'jpg', mime: 'image/jpeg' } : null;
                    });
                }
                // For PNG without WebP encoder, try JPEG if resized or large (fill white background)
                if (wasResized || origSize > 300 * 1024) {
                    var opaqueCanvas = document.createElement('canvas');
                    opaqueCanvas.width = dstW;
                    opaqueCanvas.height = dstH;
                    var octx = opaqueCanvas.getContext('2d');
                    if (octx) {
                        octx.fillStyle = '#ffffff';
                        octx.fillRect(0, 0, dstW, dstH);
                        octx.drawImage(img, 0, 0, dstW, dstH);
                        return canvasToBlobPromise(opaqueCanvas, 'image/jpeg', quality).then(function (jpgBlob) {
                            return jpgBlob ? { blob: jpgBlob, ext: 'jpg', mime: 'image/jpeg' } : null;
                        });
                    }
                }
                return null;
            }).then(function (encoded) {
                if (!encoded || !encoded.blob) return fallback;
                if (!wasResized && encoded.blob.size >= origSize) {
                    return fallback;
                }
                var base = (file.name || 'image').replace(/\.[^.]+$/, '') || 'image';
                var newName = base + '.' + encoded.ext;
                var outFile;
                try {
                    outFile = new File([encoded.blob], newName, { type: encoded.mime, lastModified: Date.now() });
                } catch (e) {
                    outFile = encoded.blob;
                    outFile.name = newName;
                }
                return {
                    file: outFile,
                    originalSize: origSize,
                    finalSize: encoded.blob.size,
                    compressed: true
                };
            });
        }).catch(function () {
            return fallback;
        });
    }

    function getCsrfToken() {
        var el = document.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') : '';
    }

    var mermaidInitialized = false;
    var mermaidSeq = 0;

    function initMermaid() {
        if (mermaidInitialized || !window.mermaid) return;
        window.mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: 'default',
            suppressErrorRendering: true
        });
        mermaidInitialized = true;
    }

    function renderMermaid(container) {
        if (!window.mermaid || !container) return;
        initMermaid();
        var nodes = container.querySelectorAll('pre.mermaid:not([data-mermaid-processed])');
        nodes.forEach(function (node) {
            node.setAttribute('data-mermaid-processed', '1');
            var source = (node.textContent || '').trim();
            if (!source) return;
            var renderId = 'potmum-mermaid-' + (++mermaidSeq);
            try {
                var result = window.mermaid.render(renderId, source);
                Promise.resolve(result).then(function (out) {
                    var svg = (typeof out === 'string') ? out : (out && out.svg ? out.svg : '');
                    if (!svg) return;
                    var wrapper = document.createElement('div');
                    wrapper.className = 'mermaid-diagram';
                    wrapper.innerHTML = svg;
                    var svgEl = wrapper.querySelector('svg');
                    if (svgEl) {
                        var vb = svgEl.getAttribute('viewBox');
                        if (vb) {
                            var parts = vb.trim().split(/[\s,]+/);
                            if (parts.length === 4) {
                                var vbW = parseFloat(parts[2]);
                                var vbH = parseFloat(parts[3]);
                                if (vbW > 0 && isFinite(vbW)) {
                                    svgEl.setAttribute('width', String(Math.ceil(vbW)));
                                    if (vbH > 0 && isFinite(vbH)) {
                                        svgEl.setAttribute('height', String(Math.ceil(vbH)));
                                    } else {
                                        svgEl.removeAttribute('height');
                                    }
                                    svgEl.style.maxWidth = '100%';
                                    svgEl.style.height = 'auto';
                                }
                            }
                        }
                    }
                    if (node.parentNode) {
                        node.parentNode.replaceChild(wrapper, node);
                    }
                }).catch(function (err) {
                    var errBox = document.createElement('div');
                    errBox.className = 'mermaid-error';
                    errBox.textContent = 'Mermaid 構文エラー: ' + (err && err.message ? err.message : '図を描画できませんでした');
                    if (node.parentNode) {
                        node.parentNode.insertBefore(errBox, node);
                    }
                });
            } catch (err) {
                var errBox = document.createElement('div');
                errBox.className = 'mermaid-error';
                errBox.textContent = 'Mermaid 構文エラー: ' + (err && err.message ? err.message : '図を描画できませんでした');
                if (node.parentNode) {
                    node.parentNode.insertBefore(errBox, node);
                }
            }
        });
    }

    // Render Mermaid diagrams on initial page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { renderMermaid(document); });
    } else {
        renderMermaid(document);
    }

    // -------------------------------------------------------------------------
    // Dropdown menus & Flash alerts
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        var toggle = e.target.closest('.dropdown-toggle');
        if (toggle) {
            e.preventDefault();
            var dd = toggle.closest('.dropdown');
            var wasOpen = dd.classList.contains('is-open');
            document.querySelectorAll('.dropdown.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
            if (!wasOpen) {
                dd.classList.add('is-open');
            }
            return;
        }
        if (!e.target.closest('.dropdown')) {
            document.querySelectorAll('.dropdown.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
        }

        var closeBtn = e.target.closest('.alert-close');
        if (closeBtn) {
            var alertBox = closeBtn.closest('.alert');
            if (alertBox) alertBox.remove();
        }

        var printBtn = e.target.closest('.js-print-page');
        if (printBtn) {
            e.preventDefault();
            window.print();
        }

        var copyCodeBtn = e.target.closest('.js-copy-code');
        if (copyCodeBtn) {
            e.preventDefault();
            var frame = copyCodeBtn.closest('.code-frame');
            var codeEl = frame ? frame.querySelector('pre code') : null;
            if (codeEl) {
                var codeText = codeEl.textContent || '';
                var onCopied = function () {
                    var orig = copyCodeBtn.textContent;
                    copyCodeBtn.textContent = 'コピー済み';
                    copyCodeBtn.classList.add('is-copied');
                    setTimeout(function () {
                        copyCodeBtn.textContent = orig;
                        copyCodeBtn.classList.remove('is-copied');
                    }, 1600);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(codeText).then(onCopied).catch(function () {});
                } else {
                    var tmp = document.createElement('textarea');
                    tmp.value = codeText;
                    tmp.style.position = 'fixed';
                    tmp.style.opacity = '0';
                    document.body.appendChild(tmp);
                    tmp.select();
                    try { document.execCommand('copy'); onCopied(); } catch (err) {}
                    document.body.removeChild(tmp);
                }
            }
        }

        var addIpBtn = e.target.closest('.js-add-my-ip');
        if (addIpBtn) {
            e.preventDefault();
            var myIp = addIpBtn.getAttribute('data-ip') || '';
            var ta = document.querySelector('.js-whitelist-textarea');
            if (myIp && ta) {
                var lines = ta.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
                var exists = lines.some(function (l) { return l.split('#')[0].trim() === myIp; });
                if (!exists) {
                    ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + myIp + ' # 管理者';
                }
                ta.focus();
            }
        }
    });

    var basicAuthToggle = document.querySelector('.js-toggle-basic-auth');
    if (basicAuthToggle) {
        basicAuthToggle.addEventListener('change', function () {
            var box = document.querySelector('.js-basic-auth-fields');
            if (box) {
                box.style.display = basicAuthToggle.checked ? '' : 'none';
            }
        });
    }

    var slackToggle = document.querySelector('.js-toggle-slack-fields');
    if (slackToggle) {
        slackToggle.addEventListener('change', function () {
            var box = document.querySelector('.js-slack-fields');
            if (box) box.style.display = slackToggle.checked ? '' : 'none';
        });
    }

    var mailToggle = document.querySelector('.js-toggle-mail-fields');
    if (mailToggle) {
        mailToggle.addEventListener('change', function () {
            var box = document.querySelector('.js-mail-fields');
            if (box) box.style.display = mailToggle.checked ? '' : 'none';
        });
    }

    var mailDriverSel = document.querySelector('.js-mail-driver-select');
    if (mailDriverSel) {
        mailDriverSel.addEventListener('change', function () {
            var box = document.querySelector('.js-smtp-fields');
            if (box) box.style.display = mailDriverSel.value === 'smtp' ? '' : 'none';
        });
    }

    // -------------------------------------------------------------------------
    // Like & Stock toggle buttons
    // -------------------------------------------------------------------------
    document.querySelectorAll('.js-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url = btn.getAttribute('data-url');
            var checked = btn.getAttribute('data-checked') === '1';
            var method = checked ? 'DELETE' : 'POST';

            btn.disabled = true;
            fetch(url, {
                method: method,
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            })
                .then(function (res) {
                    if (!res.ok) throw new Error('Request failed');
                    return res.status === 204 ? {} : res.json();
                })
                .then(function (json) {
                    var next = !checked;
                    btn.setAttribute('data-checked', next ? '1' : '0');
                    btn.textContent = next ? btn.getAttribute('data-label-on') : btn.getAttribute('data-label-off');
                    btn.classList.toggle('btn-success', next);
                    btn.classList.toggle('btn-primary', !next);

                    var countSel = btn.getAttribute('data-update-count');
                    if (countSel && json && json.data && typeof json.data.like_count === 'number') {
                        var countEl = document.querySelector(countSel);
                        if (countEl) countEl.textContent = String(json.data.like_count);
                    }
                })
                .catch(function () {
                    alert('処理に失敗しました。');
                })
                .finally(function () {
                    btn.disabled = false;
                });
        });
    });

    // -------------------------------------------------------------------------
    // Comment Form (Edit / Preview / Submit)
    // -------------------------------------------------------------------------
    var commentRoot = document.querySelector('.js-comment-form');
    if (commentRoot) {
        var postUrl = commentRoot.getAttribute('data-post-url');
        var previewUrl = commentRoot.getAttribute('data-preview-url');
        var tabEdit = commentRoot.querySelector('.js-comment-tab-edit');
        var tabPreview = commentRoot.querySelector('.js-comment-tab-preview');
        var editArea = commentRoot.querySelector('.js-comment-edit-area');
        var previewArea = commentRoot.querySelector('.js-comment-preview-area');
        var bodyEl = commentRoot.querySelector('.js-comment-body');
        var countEl = commentRoot.querySelector('.js-comment-count');
        var submitBtn = commentRoot.querySelector('.js-comment-submit');
        var formEl = commentRoot.querySelector('.js-comment-submit-form');

        function updateCount() {
            var remaining = 2048 - bodyEl.value.length;
            countEl.textContent = String(remaining);
            countEl.classList.toggle('text-danger', remaining < 0);
            submitBtn.disabled = remaining < 0 || bodyEl.value.trim().length === 0;
        }
        bodyEl.addEventListener('input', updateCount);
        updateCount();

        tabEdit.querySelector('a').addEventListener('click', function (e) {
            e.preventDefault();
            tabEdit.classList.add('is-active');
            tabPreview.classList.remove('is-active');
            editArea.style.display = '';
            previewArea.style.display = 'none';
        });

        tabPreview.querySelector('a').addEventListener('click', function (e) {
            e.preventDefault();
            tabPreview.classList.add('is-active');
            tabEdit.classList.remove('is-active');
            editArea.style.display = 'none';
            previewArea.style.display = '';
            previewArea.innerHTML = '<p class="text-muted">プレビュー読み込み中...</p>';

            var fd = new URLSearchParams();
            fd.set('body', bodyEl.value);
            fetch(previewUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: fd.toString(),
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    previewArea.innerHTML = (json.data && json.data.markdown_html) || '<p class="text-muted">（プレビューなし）</p>';
                    renderMermaid(previewArea);
                })
                .catch(function () {
                    previewArea.innerHTML = '<p class="text-danger">プレビューの取得に失敗しました。</p>';
                });
        });

        formEl.addEventListener('submit', function (e) {
            e.preventDefault();
            if (bodyEl.value.trim().length === 0) return;
            submitBtn.disabled = true;

            var fd = new URLSearchParams();
            fd.set('body', bodyEl.value);
            fetch(postUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: fd.toString(),
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json().then(function (json) {
                        if (!res.ok) throw new Error((json.meta && json.meta.message) || '投稿に失敗しました');
                        return json;
                    });
                })
                .then(function (json) {
                    if (json.data && json.data.url) {
                        window.location.href = json.data.url;
                    }
                    window.location.reload();
                })
                .catch(function (err) {
                    alert(err.message || 'エラーが発生しました');
                    submitBtn.disabled = false;
                });
        });
    }

    // -------------------------------------------------------------------------
    // Article Editor (Tags, Live Preview, Image Upload, Save)
    // -------------------------------------------------------------------------
    var editorRoot = document.querySelector('.js-article-editor');
    if (editorRoot) {
        var articleId = editorRoot.getAttribute('data-id') || '';
        var isPublished = editorRoot.getAttribute('data-is-published') === '1';
        var saveUrl = editorRoot.getAttribute('data-save-url');
        var saveMethod = editorRoot.getAttribute('data-method') || 'POST';
        var previewUrlEd = editorRoot.getAttribute('data-preview-url');
        var draftsUrl = editorRoot.getAttribute('data-drafts-url');
        var uploadUrl = editorRoot.getAttribute('data-upload-url');

        var titleInput = editorRoot.querySelector('.js-editor-title');
        var bodyTextarea = editorRoot.querySelector('.js-editor-body');
        var previewEl = editorRoot.querySelector('.js-editor-preview');
        var noteInput = editorRoot.querySelector('.js-editor-note');
        var publishSelect = editorRoot.querySelector('.js-publish-type-select');
        var submitEdBtn = editorRoot.querySelector('.js-editor-submit');
        var tagForm = editorRoot.querySelector('.js-tag-form');
        var tagChips = editorRoot.querySelector('.js-tag-chips');
        var tagInput = editorRoot.querySelector('.js-tag-input');
        var pictureInput = editorRoot.querySelector('.js-picture-input');
        var dropZone = editorRoot.querySelector('.js-drop-zone');
        var gutterEl = editorRoot.querySelector('.js-editor-gutter');
        var statusPill = editorRoot.querySelector('.js-editor-status-pill');
        var editorMain = editorRoot.querySelector('.js-editor-main');
        var syncScrollCb = editorRoot.querySelector('.js-sync-scroll');
        var cheatsheetBtn = editorRoot.querySelector('.js-toggle-cheatsheet');
        var cheatsheetCloseBtn = editorRoot.querySelector('.js-close-cheatsheet');
        var cheatsheetEl = editorRoot.querySelector('.js-editor-cheatsheet');
        var slashMenuEl = editorRoot.querySelector('.js-slash-menu');
        var autosaveStatusEl = editorRoot.querySelector('.js-autosave-status');
        var draftDeleteForm = editorRoot.querySelector('.js-draft-delete-form');

        var dirty = false;
        var tags = [];
        var previewTimer = null;
        var lastLineCount = 0;
        var autosaveTimer = null;
        var autosaveInFlight = false;
        var autosavePending = false;
        var editVersion = 0;
        var uploadPlaceholderSeq = 0;
        var sessionUploadedFiles = [];
        var localBackupKey = 'potmum_autosave_' + saveUrl;

        function setAutosaveStatus(text, stateClass) {
            if (!autosaveStatusEl) return;
            autosaveStatusEl.className = 'editor-autosave-status js-autosave-status' + (stateClass ? ' ' + stateClass : '');
            autosaveStatusEl.textContent = text;
        }

        function formatNowHm() {
            var d = new Date();
            var hh = String(d.getHours()).padStart(2, '0');
            var mm = String(d.getMinutes()).padStart(2, '0');
            return hh + ':' + mm;
        }

        function clearDirty() {
            dirty = false;
            window.removeEventListener('beforeunload', onBeforeUnload);
        }

        function saveLocalBackup() {
            try {
                window.localStorage.setItem(localBackupKey, JSON.stringify({
                    title: titleInput.value,
                    tags: tags.slice(),
                    body: bodyTextarea.value,
                    savedAt: formatNowHm()
                }));
                setAutosaveStatus('一時保存済み (' + formatNowHm() + ')', 'is-saved');
            } catch (e) {}
        }

        function clearLocalBackup() {
            try { window.localStorage.removeItem(localBackupKey); } catch (e) {}
        }

        function runAutosave() {
            if (isPublished) {
                saveLocalBackup();
                return Promise.resolve();
            }
            var title = titleInput.value;
            var body = bodyTextarea.value;
            if (title.trim().length === 0 && body.trim().length === 0) {
                setAutosaveStatus('', '');
                return Promise.resolve();
            }
            if (autosaveInFlight) {
                autosavePending = true;
                return Promise.resolve();
            }

            autosaveInFlight = true;
            var versionAtStart = editVersion;
            setAutosaveStatus('下書き自動保存中...', 'is-saving');

            var fd = new URLSearchParams();
            fd.set('title', title);
            fd.set('tags_text', tags.join(' '));
            fd.set('body', body);
            fd.set('note', noteInput ? noteInput.value : '');
            fd.set('publish_type', 'draft_item');
            fd.set('autosave', '1');

            return fetch(saveUrl, {
                method: saveMethod,
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: fd.toString(),
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json().then(function (json) {
                        if (!res.ok) throw new Error((json.meta && json.meta.message) || '自動保存に失敗しました');
                        return json;
                    });
                })
                .then(function (json) {
                    if (json.data && json.data.id) {
                        var wasNew = !articleId;
                        articleId = String(json.data.id);
                        editorRoot.setAttribute('data-id', articleId);
                        saveMethod = 'PUT';
                        if (json.data.update_url) {
                            saveUrl = json.data.update_url;
                            editorRoot.setAttribute('data-save-url', saveUrl);
                        }
                        if (wasNew && json.data.edit_url && window.history && window.history.replaceState) {
                            window.history.replaceState(null, '', json.data.edit_url);
                        }
                        if (draftDeleteForm && json.data.url) {
                            draftDeleteForm.action = json.data.url;
                            draftDeleteForm.hidden = false;
                        }
                    }
                    if (editVersion === versionAtStart) {
                        clearDirty();
                    }
                    setAutosaveStatus('下書きを自動保存しました (' + formatNowHm() + ')', 'is-saved');
                })
                .catch(function () {
                    setAutosaveStatus('自動保存に失敗しました', 'is-error');
                })
                .finally(function () {
                    autosaveInFlight = false;
                    if (autosavePending) {
                        autosavePending = false;
                        scheduleAutosave(1200);
                    }
                });
        }

        function scheduleAutosave(delayMs) {
            if (autosaveTimer) clearTimeout(autosaveTimer);
            var wait = typeof delayMs === 'number' ? delayMs : 2500;
            autosaveTimer = setTimeout(runAutosave, wait);
        }

        function markDirty() {
            editVersion++;
            if (!dirty) {
                dirty = true;
                window.addEventListener('beforeunload', onBeforeUnload);
            }
            setAutosaveStatus(isPublished ? '未保存の変更あり' : '下書き変更あり...', '');
            scheduleAutosave();
        }

        function onBeforeUnload(e) {
            e.preventDefault();
            e.returnValue = 'このままページを移動すると編集内容が保存されません。';
            return e.returnValue;
        }

        // Offer one-click local recovery for already-published articles if previous unsaved draft exists
        if (isPublished && autosaveStatusEl) {
            try {
                var rawBk = window.localStorage.getItem(localBackupKey);
                if (rawBk) {
                    var bk = JSON.parse(rawBk);
                    if (bk && (bk.body !== bodyTextarea.value || bk.title !== titleInput.value)) {
                        var restoreBtn = document.createElement('button');
                        restoreBtn.type = 'button';
                        restoreBtn.className = 'editor-autosave-restore';
                        restoreBtn.textContent = '前回の一時保存(' + (bk.savedAt || '') + ')を復元';
                        restoreBtn.addEventListener('click', function () {
                            if (typeof bk.title === 'string') titleInput.value = bk.title;
                            if (typeof bk.body === 'string') bodyTextarea.value = bk.body;
                            if (Array.isArray(bk.tags)) {
                                tags = bk.tags.slice(0, 5);
                                renderTags();
                            }
                            updateGutter();
                            requestPreview();
                            markDirty();
                            setAutosaveStatus('一時保存を復元しました', 'is-saved');
                        });
                        autosaveStatusEl.innerHTML = '';
                        autosaveStatusEl.appendChild(restoreBtn);
                    }
                }
            } catch (e) {}
        }

        // Line-number gutter sync
        function updateGutter() {
            if (!gutterEl) return;
            var lines = (bodyTextarea.value.match(/\n/g) || []).length + 1;
            if (lines === lastLineCount) return;
            lastLineCount = lines;
            var nums = [];
            for (var i = 1; i <= lines; i++) {
                nums.push(String(i));
            }
            gutterEl.textContent = nums.join('\n');
        }
        updateGutter();

        // Status pill sync with publish select
        var STATUS_LABELS = {
            public_item: '全体公開',
            private_item: '限定公開',
            draft_item: '下書き'
        };
        if (publishSelect && statusPill) {
            publishSelect.addEventListener('change', function () {
                if (!isPublished) {
                    return;
                }
                var val = publishSelect.value;
                statusPill.textContent = STATUS_LABELS[val] || '下書き';
                statusPill.className = 'editor-status-pill js-editor-status-pill is-' + val;
            });
        }

        // Tags management
        function renderTags() {
            tagChips.innerHTML = '';
            tags.forEach(function (t) {
                var chip = document.createElement('span');
                chip.className = 'tag-chip';
                var label = document.createElement('span');
                label.textContent = t;
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.textContent = '×';
                rm.title = '削除';
                rm.addEventListener('click', function (e) {
                    e.stopPropagation();
                    tags = tags.filter(function (x) { return x !== t; });
                    markDirty();
                    renderTags();
                });
                chip.appendChild(label);
                chip.appendChild(rm);
                tagChips.appendChild(chip);
            });
        }

        function commitTagInput(forceAll) {
            var val = tagInput.value;
            var parts = val.split(/[\s　]+/);
            var limit = forceAll ? parts.length : parts.length - 1;
            if (limit <= 0) return;
            for (var i = 0; i < limit; i++) {
                var item = parts[i].trim();
                if (item.length > 0 && tags.length < 5 && tags.indexOf(item) === -1) {
                    tags.push(item);
                    markDirty();
                }
            }
            tagInput.value = forceAll ? '' : parts[parts.length - 1];
            renderTags();
        }

        var initTags = (tagForm.getAttribute('data-initial-tags') || '').split(/[\s　]+/).filter(Boolean);
        tags = initTags.slice(0, 5);
        renderTags();

        tagForm.addEventListener('click', function () { tagInput.focus(); });
        tagInput.addEventListener('input', function () {
            if (/[\s　]/.test(tagInput.value)) {
                commitTagInput(false);
            }
        });
        tagInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                commitTagInput(true);
            } else if (e.key === 'Backspace' && tagInput.value === '' && tags.length > 0) {
                tags.pop();
                markDirty();
                renderTags();
            }
        });
        tagInput.addEventListener('blur', function () { commitTagInput(true); });

        // Live Markdown preview
        function requestPreview() {
            if (bodyTextarea.value.length === 0) {
                previewEl.innerHTML = '';
                return;
            }
            var fd = new URLSearchParams();
            fd.set('body', bodyTextarea.value);
            fetch(previewUrlEd, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: fd.toString(),
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (json.data && typeof json.data.markdown_html === 'string') {
                        previewEl.innerHTML = json.data.markdown_html;
                        renderMermaid(previewEl);
                    }
                })
                .catch(function () {});
        }

        function schedulePreview() {
            if (previewTimer) clearTimeout(previewTimer);
            previewTimer = setTimeout(requestPreview, 400);
        }

        // Insert helpers
        function insertAtCursor(text, cursorOffset) {
            var start = bodyTextarea.selectionStart;
            var end = bodyTextarea.selectionEnd;
            var val = bodyTextarea.value;
            bodyTextarea.value = val.substring(0, start) + text + val.substring(end);
            var nextPos = typeof cursorOffset === 'number' ? start + cursorOffset : start + text.length;
            bodyTextarea.selectionStart = bodyTextarea.selectionEnd = nextPos;
            bodyTextarea.focus();
            updateGutter();
            markDirty();
            schedulePreview();
        }

        function insertBlockText(block, innerCursorOffset) {
            var start = bodyTextarea.selectionStart;
            var val = bodyTextarea.value;
            var needLeadingNl = start > 0 && val.charAt(start - 1) !== '\n';
            var prefix = needLeadingNl ? '\n\n' : (start > 1 && val.charAt(start - 2) !== '\n' ? '\n' : '');
            var suffix = '\n';
            var full = prefix + block + suffix;
            var offset = typeof innerCursorOffset === 'number' ? prefix.length + innerCursorOffset : full.length;
            insertAtCursor(full, offset);
        }

        function buildMarkdownTable(cols, rows) {
            var c = Math.max(1, Math.min(15, parseInt(cols, 10) || 3));
            var r = Math.max(1, Math.min(30, parseInt(rows, 10) || 2));
            var headers = [];
            var seps = [];
            for (var i = 1; i <= c; i++) {
                headers.push('ヘッダー' + i);
                seps.push('---');
            }
            var lines = [
                '| ' + headers.join(' | ') + ' |',
                '| ' + seps.join(' | ') + ' |'
            ];
            for (var row = 1; row <= r; row++) {
                var cells = [];
                for (var col = 1; col <= c; col++) {
                    cells.push('セル' + row + '-' + col);
                }
                lines.push('| ' + cells.join(' | ') + ' |');
            }
            return lines.join('\n');
        }

        var SNIPPETS = {
            codeblock: { text: '```\n\n```', offset: 4 },
            info: { text: ':::note info\n補足テキストを入力してください\n:::', offset: 13 },
            warn: { text: ':::note warn\n警告テキストを入力してください\n:::', offset: 13 },
            alert: { text: ':::note alert\n注意テキストを入力してください\n:::', offset: 14 },
            details: { text: '<details><summary>クリックして展開</summary>\n\nここに内容を記述します\n\n</details>', offset: 44 },
            mermaid: { text: '```mermaid\ngraph LR\n    A[開始] --> B[処理] --> C[終了]\n```', offset: 11 },
            tasklist: { text: '- [ ] タスク1\n- [ ] タスク2\n- [x] 完了済みタスク', offset: 6 },
            footnote: { text: '本文の注釈[^1]\n\n[^1]: ここに脚注の説明を書きます', offset: 22 },
            reference: { text: '[リンクテキスト][ref-1]\n\n[ref-1]: https://example.com', offset: 1 },
            commentout: { text: '<!-- コメントアウト（公開時には表示されません） -->', offset: 5 }
        };

        // Popovers (Code block, Table picker, Qiita Snippets)
        function closeAllPopovers() {
            editorRoot.querySelectorAll('.js-qtb-popover.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
            editorRoot.querySelectorAll('.js-qtb-toggle.is-active').forEach(function (btn) {
                btn.classList.remove('is-active');
            });
        }

        editorRoot.querySelectorAll('.js-qtb-toggle').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var name = btn.getAttribute('data-popover');
                var pop = editorRoot.querySelector('.js-qtb-popover[data-popover-name="' + name + '"]');
                if (!pop) return;
                var wasOpen = pop.classList.contains('is-open');
                closeAllPopovers();
                if (!wasOpen) {
                    pop.classList.add('is-open');
                    btn.classList.add('is-active');
                    var firstInput = pop.querySelector('select, input');
                    if (firstInput) firstInput.focus();
                }
            });
        });

        editorRoot.querySelectorAll('.js-qtb-close').forEach(function (btn) {
            btn.addEventListener('click', function () {
                closeAllPopovers();
                bodyTextarea.focus();
            });
        });

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.qtb-popover-wrap')) {
                closeAllPopovers();
            }
            if (slashMenuEl && !e.target.closest('.js-slash-menu') && e.target !== bodyTextarea) {
                hideSlashMenu();
            }
        });

        // Code block insertion popover
        var insertCodeBtn = editorRoot.querySelector('.js-insert-codeblock');
        var codeLangSelect = editorRoot.querySelector('.js-code-lang');
        var codeFileInput = editorRoot.querySelector('.js-code-filename');
        function doInsertCodeBlock() {
            var lang = codeLangSelect ? codeLangSelect.value.trim() : '';
            var fname = codeFileInput ? codeFileInput.value.trim() : '';
            var info = lang;
            if (fname !== '') {
                info = (lang !== '' ? lang : 'text') + ':' + fname;
            }
            var selected = bodyTextarea.value.substring(bodyTextarea.selectionStart, bodyTextarea.selectionEnd);
            var fence = selected.indexOf('```') !== -1 ? '~~~' : '```';
            var header = fence + info + '\n';
            var inner = selected !== '' ? selected : '';
            var block = header + inner + '\n' + fence;
            closeAllPopovers();
            if (codeFileInput) codeFileInput.value = '';
            insertBlockText(block, header.length + inner.length);
        }
        if (insertCodeBtn) {
            insertCodeBtn.addEventListener('click', doInsertCodeBlock);
        }
        if (codeFileInput) {
            codeFileInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    doInsertCodeBlock();
                } else if (e.key === 'Escape') {
                    closeAllPopovers();
                    bodyTextarea.focus();
                }
            });
        }

        // Table insertion popover (interactive 6x6 grid + custom cols x rows)
        var tableGridEl = editorRoot.querySelector('.js-table-grid');
        var tableSizeEl = editorRoot.querySelector('.js-table-grid-size');
        var tableColsInput = editorRoot.querySelector('.js-table-cols');
        var tableRowsInput = editorRoot.querySelector('.js-table-rows');
        var tableCustomBtn = editorRoot.querySelector('.js-insert-table-custom');

        if (tableGridEl) {
            var GRID_MAX = 6;
            var gridCells = [];
            function highlightGrid(cols, rows) {
                if (tableSizeEl) tableSizeEl.textContent = cols + '列 × ' + rows + '行';
                gridCells.forEach(function (cell) {
                    var c = parseInt(cell.getAttribute('data-col'), 10);
                    var r = parseInt(cell.getAttribute('data-row'), 10);
                    cell.classList.toggle('is-hover', c <= cols && r <= rows);
                });
            }
            for (var gr = 1; gr <= GRID_MAX; gr++) {
                for (var gc = 1; gc <= GRID_MAX; gc++) {
                    (function (col, row) {
                        var cell = document.createElement('button');
                        cell.type = 'button';
                        cell.className = 'table-grid-cell';
                        cell.setAttribute('data-col', String(col));
                        cell.setAttribute('data-row', String(row));
                        cell.setAttribute('aria-label', col + '列 × ' + row + '行のテーブルを挿入');
                        cell.addEventListener('mouseenter', function () {
                            highlightGrid(col, row);
                            if (tableColsInput) tableColsInput.value = String(col);
                            if (tableRowsInput) tableRowsInput.value = String(row);
                        });
                        cell.addEventListener('focus', function () { highlightGrid(col, row); });
                        cell.addEventListener('click', function () {
                            closeAllPopovers();
                            insertBlockText(buildMarkdownTable(col, row), 2);
                        });
                        tableGridEl.appendChild(cell);
                        gridCells.push(cell);
                    })(gc, gr);
                }
            }
            highlightGrid(3, 2);
        }

        if (tableCustomBtn) {
            tableCustomBtn.addEventListener('click', function () {
                var cols = tableColsInput ? tableColsInput.value : 3;
                var rows = tableRowsInput ? tableRowsInput.value : 2;
                closeAllPopovers();
                insertBlockText(buildMarkdownTable(cols, rows), 2);
            });
        }

        // Snippet menu buttons
        editorRoot.querySelectorAll('.js-insert-snippet').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var key = btn.getAttribute('data-snippet');
                var sn = SNIPPETS[key];
                closeAllPopovers();
                if (sn) {
                    insertBlockText(sn.text, sn.offset);
                }
            });
        });

        // 3-mode view switcher (edit / split / preview)
        editorRoot.querySelectorAll('.js-view-mode').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var mode = btn.getAttribute('data-mode') || 'split';
                if (editorMain) editorMain.setAttribute('data-view-mode', mode);
                editorRoot.querySelectorAll('.js-view-mode').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                if (mode === 'preview') {
                    requestPreview();
                }
            });
        });

        // On mobile viewports, start in 'edit' mode so edit/preview toggle state matches visible pane
        if (editorMain && window.innerWidth <= 768 && editorMain.getAttribute('data-view-mode') === 'split') {
            editorMain.setAttribute('data-view-mode', 'edit');
            editorRoot.querySelectorAll('.js-view-mode').forEach(function (b) {
                b.classList.toggle('is-active', b.getAttribute('data-mode') === 'edit');
            });
        }

        // Cheat sheet toggle
        function setCheatsheetOpen(open) {
            if (!cheatsheetEl) return;
            cheatsheetEl.hidden = !open;
            previewEl.hidden = open;
            if (cheatsheetBtn) {
                cheatsheetBtn.classList.toggle('is-active', open);
                cheatsheetBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
            }
            if (open && editorMain && editorMain.getAttribute('data-view-mode') === 'edit') {
                editorMain.setAttribute('data-view-mode', 'split');
                editorRoot.querySelectorAll('.js-view-mode').forEach(function (b) {
                    b.classList.toggle('is-active', b.getAttribute('data-mode') === 'split');
                });
            }
        }
        if (cheatsheetBtn) {
            cheatsheetBtn.addEventListener('click', function () {
                setCheatsheetOpen(cheatsheetEl ? cheatsheetEl.hidden : false);
            });
        }
        if (cheatsheetCloseBtn) {
            cheatsheetCloseBtn.addEventListener('click', function () {
                setCheatsheetOpen(false);
            });
        }

        // Qiita "/" Slash Command Autocomplete
        var SLASH_COMMANDS = [
            { cmd: '/codeblock', label: 'コードブロック', desc: '```lang:filename', action: function () { return SNIPPETS.codeblock; } },
            { cmd: '/table', label: 'テーブル (3×2)', desc: '| ヘッダー | ...', action: function () { return { text: buildMarkdownTable(3, 2), offset: 2 }; } },
            { cmd: '/info', label: 'Note (補足)', desc: ':::note info', action: function () { return SNIPPETS.info; } },
            { cmd: '/warn', label: 'Note (警告)', desc: ':::note warn', action: function () { return SNIPPETS.warn; } },
            { cmd: '/alert', label: 'Note (注意)', desc: ':::note alert', action: function () { return SNIPPETS.alert; } },
            { cmd: '/details', label: '折り畳み', desc: '<details><summary>', action: function () { return SNIPPETS.details; } },
            { cmd: '/mermaid', label: 'Mermaid図表', desc: '```mermaid', action: function () { return SNIPPETS.mermaid; } },
            { cmd: '/tasklist', label: 'チェックリスト', desc: '- [ ] タスク', action: function () { return SNIPPETS.tasklist; } },
            { cmd: '/footnote', label: '脚注', desc: '[^1]: 説明', action: function () { return SNIPPETS.footnote; } },
            { cmd: '/reference', label: 'リンク参照定義', desc: '[ref]: URL', action: function () { return SNIPPETS.reference; } },
            { cmd: '/commentout', label: 'コメントアウト', desc: '<!-- ... -->', action: function () { return SNIPPETS.commentout; } }
        ];
        var slashActiveItems = [];
        var slashSelectedIdx = 0;
        var slashLineStart = 0;

        function hideSlashMenu() {
            if (!slashMenuEl) return;
            slashMenuEl.hidden = true;
            slashActiveItems = [];
            slashSelectedIdx = 0;
        }

        function applySlashCommand(item) {
            if (!item) return;
            var cursor = bodyTextarea.selectionStart;
            var val = bodyTextarea.value;
            var spec = item.action();
            var before = val.substring(0, slashLineStart);
            var after = val.substring(cursor);
            bodyTextarea.value = before + spec.text + '\n' + after;
            var pos = before.length + (typeof spec.offset === 'number' ? spec.offset : spec.text.length);
            bodyTextarea.selectionStart = bodyTextarea.selectionEnd = pos;
            hideSlashMenu();
            bodyTextarea.focus();
            updateGutter();
            markDirty();
            schedulePreview();
        }

        function renderSlashMenu() {
            if (!slashMenuEl || slashActiveItems.length === 0) {
                hideSlashMenu();
                return;
            }
            slashMenuEl.innerHTML = '';
            slashActiveItems.forEach(function (item, idx) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'slash-menu-item' + (idx === slashSelectedIdx ? ' is-selected' : '');
                btn.setAttribute('role', 'option');
                btn.innerHTML = '<span class="slash-cmd"></span><span class="slash-label"></span><span class="slash-desc"></span>';
                btn.querySelector('.slash-cmd').textContent = item.cmd;
                btn.querySelector('.slash-label').textContent = item.label;
                btn.querySelector('.slash-desc').textContent = item.desc;
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    applySlashCommand(item);
                });
                slashMenuEl.appendChild(btn);
            });
            slashMenuEl.hidden = false;
        }

        function updateSlashMenu() {
            if (!slashMenuEl) return;
            var pos = bodyTextarea.selectionStart;
            if (pos !== bodyTextarea.selectionEnd) {
                hideSlashMenu();
                return;
            }
            var val = bodyTextarea.value;
            var lineStart = val.lastIndexOf('\n', pos - 1) + 1;
            var linePrefix = val.substring(lineStart, pos);
            var m = linePrefix.match(/^(\s*)(\/[a-z]*)$/i);
            if (!m) {
                hideSlashMenu();
                return;
            }
            var query = m[2].toLowerCase();
            slashLineStart = lineStart + m[1].length;
            slashActiveItems = SLASH_COMMANDS.filter(function (c) {
                return c.cmd.indexOf(query) === 0;
            });
            if (slashActiveItems.length === 0) {
                hideSlashMenu();
                return;
            }
            if (slashSelectedIdx >= slashActiveItems.length) {
                slashSelectedIdx = 0;
            }
            renderSlashMenu();
        }

        titleInput.addEventListener('input', markDirty);
        bodyTextarea.addEventListener('input', function () {
            updateGutter();
            updateSlashMenu();
            markDirty();
            schedulePreview();
        });

        // Keyboard shortcuts: Slash menu navigation, Qiita 3x2+Tab table expansion, Tab indentation
        bodyTextarea.addEventListener('keydown', function (e) {
            if (slashMenuEl && !slashMenuEl.hidden && slashActiveItems.length > 0) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    slashSelectedIdx = (slashSelectedIdx + 1) % slashActiveItems.length;
                    renderSlashMenu();
                    return;
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    slashSelectedIdx = (slashSelectedIdx - 1 + slashActiveItems.length) % slashActiveItems.length;
                    renderSlashMenu();
                    return;
                }
                if (e.key === 'Enter' || e.key === 'Tab') {
                    e.preventDefault();
                    applySlashCommand(slashActiveItems[slashSelectedIdx]);
                    return;
                }
                if (e.key === 'Escape') {
                    e.preventDefault();
                    hideSlashMenu();
                    return;
                }
            }

            if (e.key === 'Escape') {
                closeAllPopovers();
                return;
            }

            if (e.key === 'Tab') {
                e.preventDefault();
                var start = bodyTextarea.selectionStart;
                var end = bodyTextarea.selectionEnd;
                var val = bodyTextarea.value;

                // Qiita-style 3x2 + Tab table expansion
                if (start === end) {
                    var lineStart = val.lastIndexOf('\n', start - 1) + 1;
                    var lineBefore = val.substring(lineStart, start);
                    var tblMatch = lineBefore.match(/^(\s*)(\d{1,2})[xX×](\d{1,2})$/);
                    if (tblMatch) {
                        var cols = parseInt(tblMatch[2], 10);
                        var rows = parseInt(tblMatch[3], 10);
                        if (cols >= 1 && cols <= 15 && rows >= 1 && rows <= 30) {
                            var tableMd = buildMarkdownTable(cols, rows);
                            var indent = tblMatch[1];
                            bodyTextarea.value = val.substring(0, lineStart) + indent + tableMd + '\n' + val.substring(end);
                            var nextCursor = lineStart + indent.length + 2;
                            bodyTextarea.selectionStart = bodyTextarea.selectionEnd = nextCursor;
                            updateGutter();
                            markDirty();
                            schedulePreview();
                            return;
                        }
                    }
                }

                bodyTextarea.value = val.substring(0, start) + '    ' + val.substring(end);
                bodyTextarea.selectionStart = bodyTextarea.selectionEnd = start + 4;
                updateGutter();
                markDirty();
                schedulePreview();
            }
        });

        // Scroll sync (line-number gutter + optional preview sync)
        bodyTextarea.addEventListener('scroll', function () {
            if (gutterEl) {
                gutterEl.scrollTop = bodyTextarea.scrollTop;
            }
            if (syncScrollCb && !syncScrollCb.checked) return;
            var maxScroll = bodyTextarea.scrollHeight - bodyTextarea.clientHeight;
            if (maxScroll <= 0) return;
            var ratio = bodyTextarea.scrollTop / maxScroll;
            previewEl.scrollTop = (previewEl.scrollHeight - previewEl.clientHeight) * ratio;
        });

        // Initial preview on edit
        requestPreview();

        function buildUploadFilename(file) {
            var mimeExtMap = {
                'image/png': 'png',
                'image/jpeg': 'jpg',
                'image/gif': 'gif',
                'image/webp': 'webp'
            };
            var name = (file && file.name) ? String(file.name) : '';
            if (name && /\.(?:png|jpe?g|gif|webp)$/i.test(name)) {
                return name;
            }
            var ext = (file && file.type && mimeExtMap[file.type.toLowerCase()]) || 'png';
            return 'clipboard-' + Date.now() + '.' + ext;
        }

        function uploadImageFile(file) {
            if (!file) return;
            var selected = bodyTextarea.value.substring(bodyTextarea.selectionStart, bodyTextarea.selectionEnd);
            var alt = selected || 'image';
            var tokenId = ++uploadPlaceholderSeq;
            var placeholder = '![画像を圧縮・アップロード中...](#uploading-' + tokenId + ')';
            insertAtCursor('\n' + placeholder + '\n');

            compressImageFile(file, { maxDimension: 1920, quality: 0.82 })
                .then(function (comp) {
                    var targetFile = comp.file;
                    var formData = new FormData();
                    formData.append('file', targetFile, buildUploadFilename(targetFile));

                    return fetch(uploadUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-Token': getCsrfToken(),
                            'Accept': 'application/json'
                        },
                        body: formData,
                        credentials: 'same-origin'
                    })
                        .then(function (res) {
                            return res.json().then(function (json) {
                                if (!res.ok) throw new Error((json.meta && json.meta.message) || 'アップロードに失敗しました');
                                return { json: json, comp: comp };
                            });
                        });
                })
                .then(function (result) {
                    var json = result.json;
                    var comp = result.comp;
                    if (json.data && json.data.url) {
                        if (json.data.file && sessionUploadedFiles.indexOf(json.data.file) === -1) {
                            sessionUploadedFiles.push(json.data.file);
                        }
                        var mdImg = '![' + alt + '](' + json.data.url + ')';
                        if (bodyTextarea.value.indexOf(placeholder) !== -1) {
                            bodyTextarea.value = bodyTextarea.value.replace(placeholder, mdImg);
                            updateGutter();
                            markDirty();
                            schedulePreview();
                        } else {
                            insertAtCursor('\n' + mdImg + '\n');
                        }
                        if (comp && comp.compressed && comp.finalSize < comp.originalSize) {
                            setAutosaveStatus(
                                '画像を圧縮しました (' + formatBytesCompact(comp.originalSize) + ' → ' + formatBytesCompact(comp.finalSize) + ')',
                                'is-saved'
                            );
                        }
                    }
                })
                .catch(function (err) {
                    if (bodyTextarea.value.indexOf(placeholder) !== -1) {
                        bodyTextarea.value = bodyTextarea.value.replace('\n' + placeholder + '\n', '').replace(placeholder, '');
                        updateGutter();
                    }
                    alert(err.message || '画像のアップロードに失敗しました。');
                });
        }

        if (pictureInput) {
            pictureInput.addEventListener('change', function () {
                if (pictureInput.files && pictureInput.files.length > 0) {
                    for (var i = 0; i < pictureInput.files.length; i++) {
                        uploadImageFile(pictureInput.files[i]);
                    }
                    pictureInput.value = '';
                }
            });
        }

        if (dropZone) {
            dropZone.addEventListener('dragover', function (e) {
                e.preventDefault();
                dropZone.classList.add('is-dragover');
            });
            dropZone.addEventListener('dragleave', function () {
                dropZone.classList.remove('is-dragover');
            });
            dropZone.addEventListener('drop', function (e) {
                e.preventDefault();
                dropZone.classList.remove('is-dragover');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    for (var i = 0; i < e.dataTransfer.files.length; i++) {
                        uploadImageFile(e.dataTransfer.files[i]);
                    }
                }
            });
        }

        function extractClipboardImages(clipboardData) {
            var images = [];
            if (!clipboardData) return images;
            if (clipboardData.items && clipboardData.items.length > 0) {
                for (var i = 0; i < clipboardData.items.length; i++) {
                    var item = clipboardData.items[i];
                    if (item.kind === 'file') {
                        var f = item.getAsFile();
                        if (f && ((f.type && f.type.indexOf('image/') === 0) || /\.(?:png|jpe?g|gif|webp)$/i.test(f.name || ''))) {
                            images.push(f);
                        }
                    }
                }
            }
            if (images.length === 0 && clipboardData.files && clipboardData.files.length > 0) {
                for (var j = 0; j < clipboardData.files.length; j++) {
                    var cf = clipboardData.files[j];
                    if (cf && ((cf.type && cf.type.indexOf('image/') === 0) || /\.(?:png|jpe?g|gif|webp)$/i.test(cf.name || ''))) {
                        images.push(cf);
                    }
                }
            }
            return images;
        }

        bodyTextarea.addEventListener('paste', function (e) {
            var images = extractClipboardImages(e.clipboardData);
            if (images.length > 0) {
                e.preventDefault();
                images.forEach(function (imgFile) {
                    uploadImageFile(imgFile);
                });
            }
        });

        // Save article
        function performExplicitSave() {
            commitTagInput(true);
            var title = titleInput.value;
            var body = bodyTextarea.value;
            var note = noteInput ? noteInput.value : '';
            var publishType = publishSelect.value;

            if (title.trim().length < 1 || title.length > 64) {
                alert('タイトルを1〜64文字で入力してください。');
                return;
            }
            if (body.trim().length < 1 || body.length > 100000) {
                alert('本文を1〜100,000文字で入力してください。');
                return;
            }
            if (note.length > 1000) {
                alert('変更メッセージは1,000文字以内で入力してください。');
                return;
            }

            if (autosaveTimer) {
                clearTimeout(autosaveTimer);
                autosaveTimer = null;
            }
            autosavePending = false;

            // Wait briefly if an autosave request is currently in-flight to prevent duplicate article creation
            if (autosaveInFlight) {
                setTimeout(performExplicitSave, 150);
                return;
            }

            submitEdBtn.disabled = true;
            var fd = new URLSearchParams();
            fd.set('title', title);
            fd.set('tags_text', tags.join(' '));
            fd.set('body', body);
            fd.set('note', note);
            fd.set('publish_type', publishType);
            if (sessionUploadedFiles.length > 0) {
                fd.set('uploaded_images', JSON.stringify(sessionUploadedFiles));
            }

            fetch(saveUrl, {
                method: saveMethod,
                headers: {
                    'X-CSRF-Token': getCsrfToken(),
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: fd.toString(),
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json().then(function (json) {
                        if (!res.ok) throw new Error((json.meta && json.meta.message) || '保存に失敗しました');
                        return json;
                    });
                })
                .then(function (json) {
                    clearDirty();
                    clearLocalBackup();
                    if (publishType === 'draft_item') {
                        window.location.href = draftsUrl;
                    } else if (json.data && json.data.url) {
                        window.location.href = json.data.url;
                    } else {
                        window.location.href = '/';
                    }
                })
                .catch(function (err) {
                    alert(err.message || '保存時にエラーが発生しました。');
                    submitEdBtn.disabled = false;
                });
        }

        submitEdBtn.addEventListener('click', performExplicitSave);

        if (draftDeleteForm) {
            draftDeleteForm.addEventListener('submit', function (e) {
                if (!draftDeleteForm.action || !confirm('この下書きを削除しますか？\n（この下書きのみで使用されている画像も自動で削除されます）')) {
                    e.preventDefault();
                    return;
                }
                if (autosaveTimer) clearTimeout(autosaveTimer);
                clearDirty();
                clearLocalBackup();
            });
        }
    }

    // -------------------------------------------------------------------------
    // Unused Image Manager (/setting/images)
    // -------------------------------------------------------------------------
    var bulkForm = document.querySelector('.js-image-bulk-form');
    if (bulkForm) {
        var selectAll = bulkForm.querySelector('.js-select-all-images');
        var checkboxes = Array.prototype.slice.call(bulkForm.querySelectorAll('.js-image-checkbox'));
        var selectedCountEl = bulkForm.querySelector('.js-selected-count');
        var bulkDeleteBtn = bulkForm.querySelector('.js-bulk-delete-btn');

        function syncSelectionState() {
            var checkedCount = checkboxes.filter(function (cb) { return cb.checked; }).length;
            if (selectedCountEl) {
                selectedCountEl.textContent = checkedCount + ' 件選択中';
            }
            if (bulkDeleteBtn) {
                bulkDeleteBtn.disabled = checkedCount === 0;
            }
            if (selectAll && checkboxes.length > 0) {
                selectAll.checked = checkedCount === checkboxes.length;
                selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
            }
        }

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                checkboxes.forEach(function (cb) { cb.checked = selectAll.checked; });
                syncSelectionState();
            });
        }

        checkboxes.forEach(function (cb) {
            cb.addEventListener('change', syncSelectionState);
        });
        syncSelectionState();
    }

    document.querySelectorAll('.js-single-delete-image').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.getAttribute('data-id');
            var filename = btn.getAttribute('data-filename');
            if (!confirm('画像「' + filename + '」を削除しますか？\n（ファイル本体とDBレコードが削除され、元に戻せません）')) {
                return;
            }
            var singleForm = document.querySelector('.js-single-delete-form');
            var idInput = singleForm ? singleForm.querySelector('.js-single-delete-id') : null;
            if (singleForm && idInput) {
                idInput.value = id;
                singleForm.submit();
            }
        });
    });

    // -------------------------------------------------------------------------
    // Profile Avatar Client-Side Compression (/setting)
    // -------------------------------------------------------------------------
    var avatarInput = document.getElementById('user-avatar');
    if (avatarInput) {
        avatarInput.addEventListener('change', function () {
            if (!avatarInput.files || avatarInput.files.length === 0) return;
            var origFile = avatarInput.files[0];
            compressImageFile(origFile, { maxDimension: 512, quality: 0.82 }).then(function (comp) {
                if (comp.compressed && typeof DataTransfer === 'function') {
                    try {
                        var dt = new DataTransfer();
                        dt.items.add(comp.file);
                        avatarInput.files = dt.files;
                    } catch (e) {}
                }
                var previewImg = avatarInput.closest('.avatar-upload-box')
                    ? avatarInput.closest('.avatar-upload-box').querySelector('img.avatar-image')
                    : null;
                if (previewImg && comp.file) {
                    var previewUrl = URL.createObjectURL(comp.file);
                    previewImg.onload = function () { URL.revokeObjectURL(previewUrl); };
                    previewImg.src = previewUrl;
                }
            });
        });
    }

    // -------------------------------------------------------------------------
    // Sticky Article TOC Scroll-Spy (Qiita-style Active Heading Highlight)
    // -------------------------------------------------------------------------
    (function initTocScrollSpy() {
        var tocList = document.querySelector('.article-index .toc-list');
        if (!tocList) return;
        var links = Array.prototype.slice.call(tocList.querySelectorAll('a[href^="#"]'));
        if (links.length === 0) return;

        var items = [];
        links.forEach(function (link) {
            var href = link.getAttribute('href') || '';
            var rawId = href.slice(1);
            if (!rawId) return;
            var id = rawId;
            try { id = decodeURIComponent(rawId); } catch (e) {}
            var target = document.getElementById(id);
            if (target) {
                items.push({ link: link, target: target });
            }
        });
        if (items.length === 0) return;

        var activeIndex = -1;
        var ticking = false;

        function setActive(nextIndex, shouldScrollToc) {
            if (nextIndex === activeIndex) return;
            if (activeIndex >= 0 && items[activeIndex]) {
                items[activeIndex].link.classList.remove('is-active');
            }
            activeIndex = nextIndex;
            if (activeIndex >= 0 && items[activeIndex]) {
                var activeLink = items[activeIndex].link;
                activeLink.classList.add('is-active');
                if (shouldScrollToc && tocList.scrollHeight > tocList.clientHeight) {
                    var listRect = tocList.getBoundingClientRect();
                    var itemRect = activeLink.getBoundingClientRect();
                    var pad = 28;
                    if (itemRect.top < listRect.top + pad) {
                        tocList.scrollTop -= (listRect.top + pad - itemRect.top);
                    } else if (itemRect.bottom > listRect.bottom - pad) {
                        tocList.scrollTop += (itemRect.bottom - (listRect.bottom - pad));
                    }
                }
            }
        }

        function updateActive() {
            ticking = false;
            var threshold = 104;
            var nextIndex = 0;

            var nearBottom = (window.innerHeight + window.scrollY) >= (document.documentElement.scrollHeight - 4);
            if (nearBottom) {
                nextIndex = items.length - 1;
            } else {
                for (var i = 0; i < items.length; i++) {
                    var top = items[i].target.getBoundingClientRect().top;
                    if (top <= threshold) {
                        nextIndex = i;
                    } else {
                        break;
                    }
                }
            }
            setActive(nextIndex, true);
        }

        function onScroll() {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(updateActive);
            }
        }

        items.forEach(function (item, idx) {
            item.link.addEventListener('click', function () {
                setActive(idx, false);
            });
        });

        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll, { passive: true });
        window.addEventListener('hashchange', onScroll);
        updateActive();
    })();
})();
