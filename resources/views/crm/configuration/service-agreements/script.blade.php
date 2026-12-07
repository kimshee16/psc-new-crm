<script>
    (() => {
        const templateForm = document.querySelector('[data-agreement-template]');
        if (templateForm) {
            const category = templateForm.elements.category;
            const workflow = templateForm.elements.application_workflow_id;
            const syncWorkflows = () => {
                for (const option of workflow.querySelectorAll('[data-category]')) {
                    option.disabled = option.hidden = option.dataset.category !== category.value;
                }
                if (workflow.selectedOptions[0]?.disabled) workflow.value = '';
                templateForm.elements.is_default.disabled = workflow.value === '';
            };
            category.addEventListener('change', syncWorkflows);
            workflow.addEventListener('change', syncWorkflows);
            syncWorkflows();

            const editor = templateForm.querySelector('[data-clauses-editor]');
            let selection;
            document.addEventListener('selectionchange', () => {
                const current = window.getSelection();
                if (current.rangeCount && editor.contains(current.anchorNode) && editor.contains(current.focusNode)) {
                    selection = current.getRangeAt(0).cloneRange();
                }
            });
            for (const button of templateForm.querySelectorAll('[data-clause-command]')) {
                button.addEventListener('mousedown', event => event.preventDefault());
                button.addEventListener('click', () => {
                    const command = button.dataset.clauseCommand;
                    const value = command === 'createLink' ? window.prompt('Enter an https:// or http:// URL') : null;
                    if (command === 'createLink' && !/^https?:\/\/[^\s]+$/i.test(value ?? '')) return;
                    editor.focus();
                    if (selection) {
                        const current = window.getSelection();
                        current.removeAllRanges();
                        current.addRange(selection);
                    }
                    document.execCommand(command, false, value);
                });
            }
            editor.addEventListener('paste', event => {
                event.preventDefault();
                document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
            });
            templateForm.addEventListener('submit', () => {
                templateForm.elements.clauses.value = editor.innerHTML;
            });
        }

        for (const list of document.querySelectorAll('[data-agreement-list]')) {
            const rows = list.querySelector('[data-rows]');
            let index = rows.children.length;
            const syncCost = row => {
                const type = row.querySelector('[data-cost-type]')?.value;
                for (const label of row.querySelectorAll('[data-cost-field]')) {
                    const show = label.dataset.costField === type;
                    label.classList.toggle('hidden', !show);
                    const field = label.querySelector('input, select');
                    field.disabled = !show;
                    field.required = show;
                }
            };
            const syncRemove = () => {
                for (const button of rows.querySelectorAll('[data-remove-row]')) {
                    button.disabled = !!templateForm && rows.children.length === 1;
                }
            };
            for (const row of rows.children) syncCost(row);
            syncRemove();
            list.querySelector('[data-add-row]').addEventListener('click', () => {
                if (rows.children.length >= 50) return;
                const fragment = list.querySelector('[data-row-template]').content.cloneNode(true);
                for (const field of fragment.querySelectorAll('[name]')) {
                    field.name = field.name.replace('__INDEX__', index);
                }
                index++;
                const row = fragment.firstElementChild;
                rows.append(fragment);
                syncCost(row);
                syncRemove();
                row.querySelector('input:not([type="checkbox"])')?.focus();
            });
            rows.addEventListener('change', event => {
                if (event.target.matches('[data-cost-type]')) syncCost(event.target.closest('[data-row]'));
            });
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-remove-row]');
                if (button && !button.disabled) {
                    button.closest('[data-row]').remove();
                    syncRemove();
                }
            });
        }
    })();
</script>
