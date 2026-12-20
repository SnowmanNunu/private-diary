@extends('layouts.app')

@section('title', '写日记 · '.config('app.name'))

@section('content')
<div class="editor-head">
    <div>
        <h1>{{ $entry?->exists ? '编辑日记' : '写日记' }}</h1>
        <p class="muted save-state" id="save-state" data-state="idle">输入内容会自动保存。</p>
        <p class="muted word-count" id="word-count"></p>
    </div>
    <div class="editor-date">
        <label for="editor-date-picker">日期</label>
        <input id="editor-date-picker" type="date" value="{{ $date }}" min="1900-01-01">
    </div>
</div>

<div class="toolbar" aria-label="Markdown 工具栏">
    <button type="button" data-md="bold">粗体</button>
    <button type="button" data-md="italic">斜体</button>
    <button type="button" data-md="heading">标题</button>
    <button type="button" data-md="list">列表</button>
    <button type="button" data-md="quote">引用</button>
    <button type="button" data-md="code">代码</button>
    <button type="button" data-md="link">链接</button>
    <button type="button" id="preview-toggle">预览</button>
    <button type="button" id="focus-toggle">专注</button>
</div>

@if (! empty($templates))
    <div class="template-bar">
        <label for="template-select">日记模板</label>
        <select id="template-select">
            <option value="">选择模板…</option>
            @foreach ($templates as $key => $template)
                <option value="{{ $key }}" data-hint="{{ $template['hint'] ?? '' }}">{{ $template['label'] ?? $key }}</option>
            @endforeach
        </select>
        <button type="button" id="template-apply">套用</button>
        <span class="muted template-hint" id="template-hint">套用模板会替换正文，已有内容会先询问。</span>
    </div>
@endif

<section class="draft-banner" id="draft-banner" hidden>
    <div>
        <strong>已恢复本机草稿</strong>
        <p class="muted" id="draft-banner-time"></p>
    </div>
    <div class="draft-banner-actions">
        <button type="button" id="draft-keep">保留继续写</button>
        <button type="button" id="draft-discard" class="danger">丢弃草稿</button>
    </div>
</section>

@if ($conflict)
    <section class="conflict-card">
        <h2>检测到版本冲突</h2>
        <p class="muted">另一台设备（或离线草稿）已经更新了这一天的日记。你刚写的内容已保存为冲突副本，不会被丢弃。</p>
        <div class="conflict-compare">
            <h3>服务器上的版本（版本 {{ $conflict['server']['revision'] }}）</h3>
            <p><strong>{{ $conflict['server']['title'] ?: '无标题' }}</strong></p>
            <p class="muted">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($conflict['server']['body'] ?? ''))), 300) ?: '（无正文）' }}</p>
        </div>
        <div class="conflict-actions">
            <button type="button" id="conflict-overwrite" class="primary">用我刚写的内容覆盖</button>
            <a href="{{ route('diary.create', ['date' => $date]) }}" onclick="return confirm('放弃本机未保存的修改，重新载入服务器版本？');">重新载入服务器版本</a>
        </div>
    </section>
@endif

@if ($conflicts->isNotEmpty())
    <section class="conflict-card">
        <h2>冲突副本（{{ $conflicts->count() }}）</h2>
        <p class="muted">这些内容曾因版本冲突没有写入日记，可恢复为当前内容或删除。</p>
        @foreach ($conflicts as $copy)
            <div class="conflict-copy">
                <p class="muted">{{ $copy->created_at->format('Y-m-d H:i') }} · 来源 {{ $copy->source }} · 版本 {{ $copy->client_revision }} → {{ $copy->server_revision }}</p>
                <h3>{{ $copy->title ?: '无标题' }}</h3>
                <p>{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($copy->body ?? ''))), 200) ?: '（无正文）' }}</p>
                <div class="conflict-actions">
                    <form method="POST" action="{{ route('diary.conflict.restore', [$date, $copy]) }}">
                        @csrf
                        <button type="submit">恢复为当前内容</button>
                    </form>
                    <form method="POST" action="{{ route('diary.conflict.destroy', [$date, $copy]) }}"
                          onsubmit="return confirm('确定删除这份冲突副本？');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="danger">删除副本</button>
                    </form>
                </div>
            </div>
        @endforeach
    </section>
@endif

<form id="editor-form" method="POST" action="{{ route('diary.store', $date) }}">
    @csrf
    <input type="hidden" name="revision" id="editor-revision" value="{{ old('revision', $entry?->revision ?? 0) }}">
    <input type="hidden" name="force" id="editor-force" value="0">
    <div class="editor-paper">
        <input type="text" name="title" id="entry-title" class="title-input"
               placeholder="标题（可留空）" maxlength="200"
               value="{{ old('title', $entry?->title ?? '') }}">

        <div class="field-row">
            <label for="entry-tags">标签</label>
            <input type="text" name="tags" id="entry-tags" class="tags-input"
                   placeholder="用逗号分隔，例如：生活, 旅行"
                   value="{{ old('tags', $entry?->tags->pluck('name')->implode(', ') ?? '') }}">
        </div>
        @if (config('diary.smart.enabled', true))
            <div class="tag-suggest" id="tag-suggest" hidden>
                <span class="muted">从正文猜到的标签：</span>
                <span class="tag-suggest-list" id="tag-suggest-list"></span>
            </div>
            <button type="button" class="link-button tag-suggest-btn" id="tag-suggest-btn">建议标签</button>
        @endif

        <div class="field-row field-row-options">
            <span class="field-label">心情</span>
            <div class="icon-option-group" role="radiogroup" aria-label="心情">
                @php($currentMood = old('mood', $entry?->mood))
                <label class="icon-option">
                    <input type="radio" name="mood" value="" @checked($currentMood === null || $currentMood === '')>
                    <span class="icon-option-body">未记录</span>
                </label>
                @foreach ($moods as $key => $label)
                    <label class="icon-option mood-{{ $key }}">
                        <input type="radio" name="mood" value="{{ $key }}" @checked($currentMood === $key)>
                        <span class="icon-option-body">{!! $icons->mood($key) !!}<span>{{ $label }}</span></span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="field-row field-row-options">
            <span class="field-label">天气</span>
            <div class="icon-option-group" role="radiogroup" aria-label="天气">
                @php($currentWeather = old('weather', $entry?->weather))
                <label class="icon-option">
                    <input type="radio" name="weather" value="" @checked($currentWeather === null || $currentWeather === '')>
                    <span class="icon-option-body">未记录</span>
                </label>
                @foreach ($weathers as $key => $label)
                    <label class="icon-option weather-{{ $key }}">
                        <input type="radio" name="weather" value="{{ $key }}" @checked($currentWeather === $key)>
                        <span class="icon-option-body">{!! $icons->weather($key) !!}<span>{{ $label }}</span></span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="editor-grid" id="editor-grid">
            <textarea name="body" id="entry-body" class="body-input"
                      placeholder="用 Markdown 写点什么……">{{ old('body', $entry?->body ?? '') }}</textarea>
            <div id="preview-pane" class="preview-pane prose" hidden></div>
        </div>

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
    </div>
</form>

<div class="attachments-panel">
    <div class="attachments-head">
        <h2>附件</h2>
        <div class="upload-actions">
            <label class="upload-button">
                上传图片
                <input type="file" id="image-input" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
            </label>
            <label class="upload-button">
                上传文档
                <input type="file" id="document-input" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip" multiple hidden>
            </label>
        </div>
    </div>
    <p class="muted">图片单张最多 8 MB；文档单个最多 20 MB（PDF、Word、Excel、PPT、TXT、CSV、ZIP）。一次最多 6 个，文件只存在你的私有目录。</p>
    <div id="upload-state" class="muted"></div>
    <div id="attachment-list" class="attachment-list">
        @foreach ($entry?->attachments ?? [] as $attachment)
            <div class="attachment-item {{ $attachment->isImage() ? '' : 'attachment-file' }}" data-id="{{ $attachment->id }}">
                @if ($attachment->isImage())
                    <a href="{{ route('attachments.show', $attachment) }}" target="_blank" rel="noopener">
                        <img src="{{ route('attachments.show', $attachment) }}" alt="{{ $attachment->original_name }}">
                    </a>
                    <div class="attachment-caption">{{ $attachment->original_name }}</div>
                @else
                    <a class="file-link" href="{{ route('attachments.preview', $attachment) }}" target="_blank" rel="noopener">
                        <span class="file-icon">{{ $attachment->badge() }}</span>
                        <span class="file-name">{{ $attachment->original_name }}</span>
                        <span class="file-meta">{{ $attachment->sizeLabel() }}</span>
                    </a>
                @endif
                <div class="attachment-actions">
                    <a class="preview-link" href="{{ route('attachments.preview', $attachment) }}" target="_blank" rel="noopener">预览</a>
                    <button type="button" class="insert-image" data-markdown="{{ $attachment->markdown(route('attachments.show', $attachment)) }}">插入</button>
                    <button type="button" class="delete-image danger">移除</button>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="editor-actions">
    <button type="submit" form="editor-form" class="primary">保存</button>
    <span class="shortcut">Ctrl/⌘ + S</span>
    @if ($entry?->exists)
        <form method="POST" action="{{ route('diary.destroy', $date) }}" class="delete-form"
              onsubmit="return confirm('确定删除这一天的日记？');">
            @csrf
            @method('DELETE')
            <button type="submit" class="danger">删除</button>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const drafts = window.OfflineDrafts;
    const entryDate = @json($date);
    const form = document.getElementById('editor-form');
    const title = document.getElementById('entry-title');
    const tags = document.getElementById('entry-tags');
    const body = document.getElementById('entry-body');
    const state = document.getElementById('save-state');
    const previewPane = document.getElementById('preview-pane');
    const previewToggle = document.getElementById('preview-toggle');
    const wordCount = document.getElementById('word-count');
    const templateSelect = document.getElementById('template-select');
    const templateApply = document.getElementById('template-apply');
    const templateHint = document.getElementById('template-hint');
    const draftBanner = document.getElementById('draft-banner');
    const draftBannerTime = document.getElementById('draft-banner-time');
    const draftKeep = document.getElementById('draft-keep');
    const draftDiscard = document.getElementById('draft-discard');
    const templates = @json($templates);
    const picker = document.getElementById('editor-date-picker');
    const previewUrl = '{{ route('diary.preview') }}';
    const uploadUrl = '{{ route('attachments.store', $date) }}';
    const revisionInput = document.getElementById('editor-revision');
    const forceInput = document.getElementById('editor-force');
    const imageInput = document.getElementById('image-input');
    const documentInput = document.getElementById('document-input');
    const uploadState = document.getElementById('upload-state');
    const attachmentList = document.getElementById('attachment-list');
    let timer = null;
    let previewTimer = null;
    let currentRevision = parseInt(revisionInput.value, 10) || 0;
    let conflictLock = false;

    function setRadio(name, value) {
        document.querySelectorAll('input[name="' + name + '"]').forEach((input) => {
            input.checked = input.value === value;
        });
    }

    function setSaveState(kind, text) {
        if (!state) return;
        state.dataset.state = kind;
        state.textContent = text;
    }

    function updateWordCount() {
        if (!wordCount) return;
        wordCount.textContent = '共 ' + body.value.replace(/\s/g, '').length + ' 字';
    }

    const restored = drafts ? drafts.get(entryDate) : null;
    if (restored && restored.pending) {
        title.value = restored.title;
        tags.value = restored.tags;
        body.value = restored.body;
        setRadio('mood', restored.mood);
        setRadio('weather', restored.weather);
        const savedAt = new Date(restored.updatedAt).toLocaleString('zh-CN');
        setSaveState('draft', '已恢复本机草稿（' + savedAt + '），联网后自动同步。');
        if (draftBanner && draftBannerTime) {
            draftBannerTime.textContent = '保存于 ' + savedAt + '。这份草稿可能比服务器上的内容更新。';
            draftBanner.hidden = false;
        }
    }
    updateWordCount();

    if (draftKeep) {
        draftKeep.addEventListener('click', () => { draftBanner.hidden = true; });
    }
    if (draftDiscard) {
        draftDiscard.addEventListener('click', () => {
            if (!confirm('丢弃本机草稿并重新载入服务器版本？未同步的内容将无法恢复。')) return;
            if (drafts) drafts.remove(entryDate);
            window.location.reload();
        });
    }

    async function postJson(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify(payload),
        });
        if (!response.ok) {
            let body = null;
            try { body = await response.json(); } catch (e) { /* 非 JSON 错误 */ }
            const error = new Error('request failed');
            error.status = response.status;
            error.body = body;
            throw error;
        }
        return response.json();
    }

    function selectedValue(name) {
        const checked = document.querySelector('input[name="' + name + '"]:checked');
        return checked ? checked.value : '';
    }

    function collect() {
        return {
            title: title.value,
            tags: tags.value,
            mood: selectedValue('mood'),
            weather: selectedValue('weather'),
            body: body.value,
            revision: currentRevision,
            force: forceInput.value === '1',
        };
    }

    function showConflict(data) {
        conflictLock = true;
        setSaveState('conflict', '版本冲突：本机内容已保留，等待你选择。');
        if (drafts) drafts.markConflict(entryDate, data);

        const card = document.createElement('section');
        card.className = 'conflict-card';
        const heading = document.createElement('h2');
        heading.textContent = '检测到版本冲突';
        const intro = document.createElement('p');
        intro.className = 'muted';
        intro.textContent = '另一台设备或离线草稿已经更新了这一天的日记，你刚写的内容已保存为冲突副本，不会丢失。';

        const compare = document.createElement('div');
        compare.className = 'conflict-compare';
        const compareTitle = document.createElement('h3');
        compareTitle.textContent = '服务器上的版本（版本 ' + data.server_revision + '）';
        const serverTitle = document.createElement('p');
        const strong = document.createElement('strong');
        strong.textContent = (data.server && data.server.title) || '无标题';
        serverTitle.appendChild(strong);
        const serverBody = document.createElement('p');
        serverBody.className = 'muted';
        serverBody.textContent = String((data.server && data.server.body) || '').replace(/\s+/g, ' ').slice(0, 300) || '（无正文）';
        compare.append(compareTitle, serverTitle, serverBody);

        const actions = document.createElement('div');
        actions.className = 'conflict-actions';
        const overwrite = document.createElement('button');
        overwrite.type = 'button';
        overwrite.className = 'primary';
        overwrite.textContent = '用我的内容覆盖';
        const reload = document.createElement('button');
        reload.type = 'button';
        reload.textContent = '重新载入服务器版本';
        actions.append(overwrite, reload);

        card.append(heading, intro, compare, actions);
        form.parentNode.insertBefore(card, form);

        overwrite.addEventListener('click', async () => {
            currentRevision = data.server_revision;
            revisionInput.value = String(currentRevision);
            forceInput.value = '1';
            conflictLock = false;
            card.remove();
            setSaveState('saving', '正在覆盖…');
            try {
                const result = await postJson(form.action, Object.assign(collect(), { autosave: true }));
                currentRevision = result.revision;
                revisionInput.value = String(result.revision);
                forceInput.value = '0';
                setSaveState('saved', '已用本机内容覆盖 ' + result.saved_at);
                if (drafts) drafts.clearConflict(entryDate, currentRevision);
            } catch (e) {
                setSaveState('offline', '覆盖失败，请手动保存。');
            }
        });

        reload.addEventListener('click', () => {
            if (confirm('放弃本机未保存的修改，重新载入服务器版本？')) window.location.reload();
        });
    }

    function scheduleSave() {
        if (conflictLock) return;
        setSaveState('saving', '正在保存…');
        if (drafts) drafts.put(entryDate, collect());
        clearTimeout(timer);
        timer = setTimeout(async () => {
            try {
                const data = await postJson(form.action, Object.assign(collect(), { autosave: true }));
                currentRevision = data.revision;
                revisionInput.value = String(data.revision);
                forceInput.value = '0';
                setSaveState('saved', '已自动保存 ' + data.saved_at);
                if (drafts) drafts.markSynced(entryDate);
            } catch (e) {
                if (e.status === 409 && e.body && e.body.conflict) {
                    showConflict(e.body);
                    return;
                }
                setSaveState('offline', '当前离线或保存失败：已存到本机草稿，联网后自动同步。');
                if (drafts) drafts.requestBackgroundSync();
            }
        }, 1200);
    }

    async function renderPreview() {
        try {
            const data = await postJson(previewUrl, { body: body.value });
            previewPane.innerHTML = data.html;
        } catch (e) {
            previewPane.textContent = '预览失败。';
        }
    }

    function schedulePreview() {
        if (previewPane.hidden) return;
        clearTimeout(previewTimer);
        previewTimer = setTimeout(renderPreview, 250);
    }

    function setPreview(on) {
        previewPane.hidden = !on;
        document.getElementById('editor-grid').classList.toggle('with-preview', on);
        previewToggle.textContent = on ? '收起预览' : '预览';
        try { localStorage.setItem('private-diary:preview', on ? '1' : '0'); } catch (e) { /* 隐私模式 */ }
        if (on) renderPreview();
    }

    let previewRemembered = false;
    try { previewRemembered = localStorage.getItem('private-diary:preview') === '1'; } catch (e) { /* 隐私模式 */ }
    if (previewRemembered) setPreview(true);

    let syncingScroll = false;
    function syncScroll(from, to) {
        if (syncingScroll) return;
        const fromMax = from.scrollHeight - from.clientHeight;
        const toMax = to.scrollHeight - to.clientHeight;
        if (fromMax <= 0 || toMax <= 0) return;
        syncingScroll = true;
        to.scrollTop = (from.scrollTop / fromMax) * toMax;
        requestAnimationFrame(() => { syncingScroll = false; });
    }
    body.addEventListener('scroll', () => { if (!previewPane.hidden) syncScroll(body, previewPane); });
    previewPane.addEventListener('scroll', () => { if (!previewPane.hidden) syncScroll(previewPane, body); });

    function applyTemplate() {
        const key = templateSelect ? templateSelect.value : '';
        const tpl = templates[key];
        if (!tpl) return;
        if (body.value.trim() && !confirm('当前正文已有内容，套用「' + (tpl.label || key) + '」会替换它。继续吗？')) return;
        body.value = typeof tpl.body === 'string' ? tpl.body : '';
        if (tpl.title && !title.value.trim()) title.value = tpl.title;
        if (tpl.tags && !tags.value.trim()) tags.value = tpl.tags;
        if (tpl.mood) setRadio('mood', tpl.mood);
        if (tpl.weather) setRadio('weather', tpl.weather);
        body.dispatchEvent(new Event('input', { bubbles: true }));
        updateWordCount();
        setSaveState('saving', '已套用模板，正在保存…');
        body.focus();
    }
    if (templateApply) templateApply.addEventListener('click', applyTemplate);
    if (templateSelect) {
        templateSelect.addEventListener('change', () => {
            const tpl = templates[templateSelect.value];
            if (templateHint) templateHint.textContent = tpl ? (tpl.hint || '') : '套用模板会替换正文，已有内容会先询问。';
        });
    }

    // v0.13 标签建议：只读分析当前文字，点选后才写入输入框
    const suggestBtn = document.getElementById('tag-suggest-btn');
    const suggestBox = document.getElementById('tag-suggest');
    const suggestList = document.getElementById('tag-suggest-list');
    const suggestUrl = '{{ route('diary.suggest-tags') }}';

    function addTag(name) {
        const current = tags.value.split(/[,，\n]+/).map((part) => part.trim()).filter(Boolean);
        if (current.some((part) => part === name)) return;
        current.push(name);
        tags.value = current.join(', ');
        tags.dispatchEvent(new Event('input', { bubbles: true }));
    }

    if (suggestBtn) {
        suggestBtn.addEventListener('click', async () => {
            suggestBtn.disabled = true;
            suggestBtn.textContent = '分析中…';
            try {
                const response = await fetch(suggestUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                    body: JSON.stringify({ title: title.value, body: body.value }),
                });
                if (!response.ok) throw new Error('request failed');
                const data = await response.json();
                const items = Array.isArray(data.suggestions) ? data.suggestions : [];
                if (suggestList) {
                    suggestList.innerHTML = '';
                    items.forEach((name) => {
                        const chip = document.createElement('button');
                        chip.type = 'button';
                        chip.className = 'tag-suggest-chip';
                        chip.textContent = name;
                        chip.addEventListener('click', () => addTag(name));
                        suggestList.appendChild(chip);
                    });
                }
                if (suggestBox) suggestBox.hidden = items.length === 0;
                if (!items.length) alert('暂时没有从正文里找到合适的标签，多写几句再试试。');
            } catch (error) {
                alert('标签建议暂时不可用，请稍后再试。');
            } finally {
                suggestBtn.disabled = false;
                suggestBtn.textContent = '建议标签';
            }
        });
    }

    [title, tags, body].forEach((el) => el.addEventListener('input', () => {
        scheduleSave();
        schedulePreview();
        updateWordCount();
    }));

    document.querySelectorAll('input[name="mood"], input[name="weather"]')
        .forEach((el) => el.addEventListener('change', scheduleSave));

    previewToggle.addEventListener('click', () => setPreview(previewPane.hidden));

    document.querySelectorAll('[data-md]').forEach((button) => {
        button.addEventListener('click', () => {
            const start = body.selectionStart;
            const end = body.selectionEnd;
            const selected = body.value.slice(start, end);
            const rules = {
                bold: ['**', '**', '粗体'],
                italic: ['*', '*', '斜体'],
                heading: ['## ', '', '标题'],
                list: ['- ', '', '列表项'],
                quote: ['> ', '', '引用'],
                code: ['`', '`', '代码'],
                link: ['[', '](https://)', '链接文字'],
            };
            const [before, after, placeholder] = rules[button.dataset.md];
            const text = selected || placeholder;
            body.value = body.value.slice(0, start) + before + text + after + body.value.slice(end);
            body.focus();
            body.selectionStart = start + before.length;
            body.selectionEnd = start + before.length + text.length;
            body.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    function insertAtCursor(text) {
        const start = body.selectionStart;
        const end = body.selectionEnd;
        body.value = body.value.slice(0, start) + text + body.value.slice(end);
        body.focus();
        body.selectionStart = body.selectionEnd = start + text.length;
        body.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function escapeHtml(value) {
        const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
        return String(value).replace(/[&<>"']/g, (char) => entities[char]);
    }

    function formatSize(bytes) {
        const value = Number(bytes) || 0;
        if (value < 1024) return value + ' B';
        if (value < 1024 * 1024) return (value / 1024).toFixed(1) + ' KB';
        return (value / 1024 / 1024).toFixed(1) + ' MB';
    }

    function addAttachment(attachment) {
        const isFile = attachment.kind === 'file';
        const item = document.createElement('div');
        item.className = 'attachment-item' + (isFile ? ' attachment-file' : '');
        item.dataset.id = attachment.id;
        const safeUrl = escapeHtml(attachment.url);
        const previewUrl = escapeHtml(attachment.preview_url || attachment.url);
        item.innerHTML = isFile
            ? '<a class="file-link" href="' + previewUrl + '" target="_blank" rel="noopener">'
                + '<span class="file-icon">' + escapeHtml(attachment.badge) + '</span>'
                + '<span class="file-name">' + escapeHtml(attachment.name) + '</span>'
                + '<span class="file-meta">' + formatSize(attachment.size) + '</span></a>'
            : '<a href="' + safeUrl + '" target="_blank" rel="noopener"><img src="' + safeUrl + '" alt="' + escapeHtml(attachment.name) + '"></a>'
                + '<div class="attachment-caption">' + escapeHtml(attachment.name) + '</div>';

        const actions = document.createElement('div');
        actions.className = 'attachment-actions';
        const preview = document.createElement('a');
        preview.className = 'preview-link';
        preview.href = previewUrl;
        preview.target = '_blank';
        preview.rel = 'noopener';
        preview.textContent = '预览';
        const insert = document.createElement('button');
        insert.type = 'button';
        insert.className = 'insert-image';
        insert.textContent = '插入';
        insert.dataset.markdown = attachment.markdown;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'delete-image danger';
        remove.textContent = '移除';
        actions.append(preview, insert, remove);
        item.appendChild(actions);
        attachmentList.appendChild(item);
    }

    async function uploadFiles(data) {
        uploadState.textContent = '正在上传…';
        try {
            const response = await fetch(uploadUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: data,
            });
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw new Error(body.message || 'upload failed');
            }
            const result = await response.json();
            result.attachments.forEach(addAttachment);
            uploadState.textContent = '已上传 ' + result.attachments.length + ' 个附件。';
        } catch (e) {
            const message = e && e.message && e.message !== 'upload failed' ? e.message : '请检查文件类型和大小。';
            uploadState.textContent = '上传失败：' + message;
        }
    }

    imageInput.addEventListener('change', async () => {
        if (!imageInput.files.length) return;
        const data = new FormData();
        Array.from(imageInput.files).forEach((file) => data.append('images[]', file));
        await uploadFiles(data);
        imageInput.value = '';
    });

    documentInput.addEventListener('change', async () => {
        if (!documentInput.files.length) return;
        const data = new FormData();
        Array.from(documentInput.files).forEach((file) => data.append('documents[]', file));
        await uploadFiles(data);
        documentInput.value = '';
    });

    attachmentList.addEventListener('click', async (event) => {
        const item = event.target.closest('.attachment-item');
        if (!item) return;

        if (event.target.classList.contains('insert-image')) {
            insertAtCursor('\n\n' + event.target.dataset.markdown + '\n');
            return;
        }

        if (event.target.classList.contains('delete-image')) {
            if (!confirm('确定移除这个附件？')) return;
            try {
                const response = await fetch('/attachments/' + item.dataset.id, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                });
                if (!response.ok) throw new Error('delete failed');
                item.remove();
            } catch (e) {
                uploadState.textContent = '移除失败。';
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            clearTimeout(timer);
            form.requestSubmit();
        }
    });

    form.addEventListener('submit', (event) => {
        clearTimeout(timer);
        if (drafts && !navigator.onLine) {
            event.preventDefault();
            drafts.put(entryDate, collect());
            setSaveState('offline', '当前离线：已保存到本机草稿。');
            drafts.requestBackgroundSync();
        }
    });

    picker.addEventListener('change', () => {
        if (picker.value) window.location.href = '{{ route('diary.create') }}?date=' + picker.value;
    });

    const serverConflictButton = document.getElementById('conflict-overwrite');
    if (serverConflictButton) {
        serverConflictButton.addEventListener('click', () => {
            forceInput.value = '1';
            form.requestSubmit();
        });
    }

    const focusToggle = document.getElementById('focus-toggle');
    if (focusToggle) {
        let focused = false;
        try { focused = localStorage.getItem('private-diary:focus') === '1'; } catch (e) { /* 隐私模式 */ }
        const applyFocus = () => {
            document.body.classList.toggle('focus-mode', focused);
            focusToggle.textContent = focused ? '退出专注' : '专注';
        };
        applyFocus();
        focusToggle.addEventListener('click', () => {
            focused = !focused;
            try { localStorage.setItem('private-diary:focus', focused ? '1' : '0'); } catch (e) { /* 隐私模式 */ }
            applyFocus();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && focused) {
                focused = false;
                try { localStorage.setItem('private-diary:focus', '0'); } catch (e) { /* 隐私模式 */ }
                applyFocus();
            }
        });
    }
})();
</script>
@endpush
