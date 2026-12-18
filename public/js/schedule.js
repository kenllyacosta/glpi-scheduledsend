/** SPDX-License-Identifier: GPL-3.0-or-later
 * Progressive enhancement scoped to ScheduledSend forms. The server validates
 * every field, ACL, recipient and date independently of this presentation.
 */
(() => {
    'use strict';

    const selector = 'form[data-ss-schedule]';
    const initialized = new WeakSet();
    const lastKind = new WeakMap();
    const control = (form, name) => form.querySelector('[name="' + name + '"]');
    const restricted = kind => kind === 'solution' || kind === 'approval';

    function group(form, key, show, field, reset) {
        const wrapper = form.querySelector('[data-ss-' + key + ']');
        const input = control(form, field);
        if (!wrapper || !input) return;
        wrapper.hidden = !show;
        input.disabled = !show;
        if (!show && reset !== undefined && input.value !== reset) {
            input.value = reset;
            // GLPI's native user selector may have a Select2 display.
            if (field === 'approval_approver_id' && window.jQuery) {
                window.jQuery(input).trigger('change.select2');
            }
        }
    }

    function editorFor(textarea) {
        return textarea && window.tinymce && window.tinymce.get(textarea.id);
    }

    function readEditor(textarea) {
        const editor = editorFor(textarea);
        return editor && editor.initialized ? editor.getContent() : textarea.value;
    }

    function writeEditor(textarea, html) {
        textarea.value = html;
        const editor = editorFor(textarea);
        if (editor && editor.initialized) editor.setContent(html);
    }

    function plainMentions(html) {
        // Parse in an inert template, preserve text, remove only structured
        // mentions. Never insert this fragment into the live document.
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        fragment.content.querySelectorAll('[data-user-mention]').forEach(node => {
            node.replaceWith(document.createTextNode(node.textContent));
        });
        return fragment.innerHTML;
    }

    function switchEditor(form, allowMentions) {
        const editors = [...form.querySelectorAll('[data-ss-editor]')];
        if (editors.length !== 2) return;
        const from = editors.find(fieldset => !fieldset.disabled);
        const to = editors.find(fieldset => fieldset.dataset.ssEditor === (allowMentions ? 'mentions' : 'plain'));
        if (!from || !to || from === to) return;
        const original = readEditor(from.querySelector('textarea'));
        const html = allowMentions ? original : plainMentions(original);
        // Exactly one enabled fieldset has a successful body control on POST.
        from.disabled = true;
        from.hidden = true;
        to.disabled = false;
        to.hidden = false;
        writeEditor(to.querySelector('textarea'), html);
        const note = form.querySelector('[data-ss-mention-note]');
        if (note) note.hidden = allowMentions || html === original;
    }

    function refresh(form) {
        const type = control(form, 'kind');
        const kind = type ? type.value : form.dataset.ssKind;
        const visibility = control(form, 'private');
        const oldKind = lastKind.get(form);
        if (visibility) {
            const locked = restricted(kind);
            if (locked) visibility.value = '0';
            else if (oldKind && restricted(oldKind)) visibility.value = '1';
            const row = form.querySelector('[data-ss-visibility]');
            const fixed = form.querySelector('[data-ss-public]');
            if (row) row.hidden = locked;
            if (fixed) fixed.hidden = !locked;
        }
        lastKind.set(form, kind);
        const isPublic = (visibility ? visibility.value : form.dataset.ssPrivate) === '0';
        group(form, 'approver', kind === 'approval', 'approval_approver_id', '0');
        group(form, 'duration', kind === 'task', 'task_duration', '0');
        const duration = control(form, 'task_duration');
        const durationPreview = form.querySelector('[data-ss-duration-preview]');
        if (duration && durationPreview) {
            const seconds = Number(duration.value);
            const valid = duration.value !== '' && Number.isInteger(seconds) && seconds >= 0 && seconds <= 86400;
            durationPreview.textContent = valid
                ? [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
                    .map(value => String(value).padStart(2, '0')).join(':')
                : '—';
        }
        const eligible = isPublic && ['followup', 'task', 'solution'].includes(kind);
        const file = control(form, 'attachments[]');
        const attachment = form.querySelector('[data-ss-attachments]');
        if (file && attachment) {
            attachment.hidden = !eligible;
            file.disabled = !eligible;
            if (!eligible) file.value = '';
        }
        const policy = control(form, 'change_policy');
        if (policy) {
            const publish = [...policy.options].find(option => option.value === 'publish');
            if (publish) {
                publish.disabled = restricted(kind);
                publish.hidden = restricted(kind);
                if (publish.disabled && policy.value === 'publish') policy.value = 'suspend';
            }
        }
        switchEditor(form, eligible);
        const preset = control(form, 'preset');
        const custom = preset && preset.value === 'custom';
        group(form, 'custom', Boolean(custom), 'due');
        const date = control(form, 'due');
        const zone = control(form, 'zone');
        const output = form.querySelector('[data-ss-output]');
        const hint = form.querySelector('[data-ss-preset-hint]');
        if (output && zone && preset) {
            const display = custom ? (date.value ? date.value.replace('T', ' ') : '—') : preset.selectedOptions[0]?.textContent;
            output.textContent = (display || '—') + ' · ' + zone.value;
        }
        if (hint) hint.hidden = Boolean(custom);
    }

    function init(form) {
        if (initialized.has(form)) return;
        initialized.add(form);
        refresh(form);
        // Invalid controls inside a closed details element must be focusable.
        form.addEventListener('invalid', event => {
            const details = event.target.closest('details');
            if (details) details.open = true;
        }, true);
    }

    function scan(root) {
        if (root.nodeType !== 1 && root.nodeType !== 9) return;
        if (root.matches?.(selector)) init(root);
        root.querySelectorAll(selector).forEach(init);
    }

    function start() {
        scan(document);
        document.addEventListener('change', event => {
            const form = event.target.closest?.(selector);
            if (form && ['kind', 'private', 'preset', 'due', 'zone', 'task_duration'].includes(event.target.name)) refresh(form);
        });
        document.addEventListener('input', event => {
            const form = event.target.closest?.(selector);
            if (form && ['due', 'zone', 'task_duration'].includes(event.target.name)) refresh(form);
        });
        // Native GLPI item tabs are loaded/replaced by AJAX.
        new MutationObserver(records => {
            for (const record of records) for (const node of record.addedNodes) scan(node);
        }).observe(document.body, {childList: true, subtree: true});
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();
