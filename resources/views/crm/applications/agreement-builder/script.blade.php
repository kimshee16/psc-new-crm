<script>
    (() => {
        const form = document.querySelector('[data-agreement-draft]');
        const agent = form.querySelector('[data-agreement-agent]');
        if (agent) {
            const showAgent = () => {
                const option = agent.selectedOptions[0];
                form.querySelector('[data-agent-details]').textContent =
                    [option?.dataset.marn, option?.dataset.email].filter(Boolean).join(' | ');
            };
            agent.addEventListener('change', showAgent);
            showAgent();
        }
        form.querySelector('[data-replace-scope]')?.addEventListener('click', event => {
            if (!confirm('Replace the scope edits and cost selections with the template defaults?')) event.preventDefault();
        });
        for (const list of form.querySelectorAll('[data-draft-list]')) {
            const rows = list.querySelector('[data-draft-rows]');
            let nextIndex = rows.children.length;
            const payment = list.hasAttribute('data-payment');
            const update = () => {
                if (!payment) return;
                const totals = {professional: 0, disbursement: 0};
                let complete = rows.children.length > 0;
                let used = false;
                for (const row of rows.children) {
                    const milestone = row.querySelector('[data-milestone]').value;
                    used ||= Boolean(milestone && milestone !== 'unused');
                    complete &&= Boolean(milestone);
                    for (const label of row.querySelectorAll('[data-milestone-field], [data-payment-amount]')) {
                        const visible = label.hasAttribute('data-payment-amount') ? milestone !== 'unused' : label.dataset.milestoneField === milestone;
                        const field = label.querySelector('input');
                        label.hidden = field.disabled = !visible;
                        field.required = visible;
                        if (visible && !field.checkValidity()) complete = false;
                        if (visible && field.dataset.paymentField) totals[field.dataset.paymentField] += Math.round(Number(field.value) * 100);
                    }
                }
                for (const [key, label] of [['professional', 'Professional fees'], ['disbursement', 'Disbursements']]) {
                    const balance = Number(list.dataset[key]) - totals[key];
                    const amount = new Intl.NumberFormat('en-AU', {style: 'currency', currency: 'AUD'}).format(Math.abs(balance) / 100);
                    list.querySelector('[data-' + key + '-balance]').textContent = label + ': ' +
                        (balance === 0 ? 'allocated' : amount + (balance > 0 ? ' still to allocate' : ' over'));
                    complete &&= balance === 0;
                }
                form.querySelector('[data-continue]').disabled = !complete || !used;
            };
            list.querySelector('[data-draft-add]').addEventListener('click', () => {
                if (rows.children.length >= (list.querySelector('input[name^="scope"]') ? 50 : 30)) return;
                const fragment = list.querySelector('[data-draft-template]').content.cloneNode(true);
                for (const field of fragment.querySelectorAll('[name]')) field.name = field.name.replace('__INDEX__', nextIndex);
                nextIndex++;
                const row = fragment.firstElementChild;
                rows.append(fragment);
                row.querySelector('input:not([type="checkbox"]), select')?.focus();
                update();
            });
            rows.addEventListener('click', event => {
                const button = event.target.closest('[data-draft-remove]');
                if (button) {
                    button.closest('[data-draft-row]').remove();
                    update();
                }
            });
            rows.addEventListener('input', update);
            rows.addEventListener('change', update);
            update();
        }
    })();
</script>
