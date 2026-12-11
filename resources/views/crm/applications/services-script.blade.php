<script>
(() => {
    const dialog = document.getElementById('application-service-dialog');
    const form = dialog.querySelector('form');
    const type = form.elements.type;
    const option = form.elements.option;
    const quantity = form.elements.quantity;
    const duration = form.elements.duration;
    const discount = form.elements.discount;
    const applyDiscount = form.querySelector('[data-apply-discount]');
    const gst = form.elements.apply_gst;
    const gstField = form.querySelector('[data-service-gst]');
    const canOverrideGst = !gst.disabled;

    function loadGst() {
        const editingSameType = row?.type === type.value;
        const enabled = (editingSameType ? row.details.gst_enabled : null) ?? configuredCosts[type.value]?.gst;
        gstField.hidden = !enabled;
        gst.disabled = !enabled || !canOverrideGst;
        gst.checked = Boolean((editingSameType ? row.details.gst_applies : null) ?? enabled);
    }

    const amount = form.elements.amount;
    const agentVariation = form.elements.agent_fee_variation;
    const agentFees = @js($agentFees);
    const agentVariationField = form.querySelector('[data-agent-variation-field]');
    const screenshot = form.elements.screenshot;
    const error = form.querySelector('[role="alert"]');
    const submit = form.querySelector('[type="submit"]');
    const remove = form.querySelector('[data-remove-service]');
    const totalBox = form.querySelector('[data-service-total]');
    const fields = [...form.querySelectorAll('[data-service-types]')];
    const visaLines = [...form.querySelectorAll('[data-visa-line]')];
    const storeUrl = @js(route('applications.services.store', $application));
    const rows = @js($rowsForEdit);
    const configuredFees = @js((object) $visaOptions);
    const configuredCosts = @js($configuredCosts);
    const money = cents => 'A$ ' + (cents / 100).toLocaleString('en-AU', {
        minimumFractionDigits: 2, maximumFractionDigits: 2,
    });
    let row = null;
    let feeOptions = {};
    let busy = false;
    let historicalOption = null;
    let renamedOption = null;

    function isCustomCost() {
        return type.value.startsWith('cost-');
    }

    function loadAgentFees() {
        const historical = row?.type === 'agent' ? row.details.agent_fee_variation : null;
        const names = agentFees.variations.map(fee => fee.name);
        if (historical && !names.includes(historical)) names.push(historical);
        agentVariation.replaceChildren(new Option('Default fee', ''), ...names.map(name => new Option(name, name)));
        agentVariation.value = historical ?? '';
        agentVariationField.classList.toggle('hidden', names.length === 0);
    }

    function prefillAgentAmount() {
        const selected = agentFees.variations.find(fee => fee.name === agentVariation.value);
        const cents = selected ? selected.amount : agentFees.amount;
        amount.value = cents == null ? '' : (cents / 100).toFixed(2);
    }

    function render() {
        const custom = isCustomCost();
        const consultation = type.value === 'consultation';
        const selectedType = custom ? 'cost' : type.value;
        const editingSameType = row?.type === type.value;
        for (const field of fields) {
            field.hidden = field.disabled = !field.dataset.serviceTypes.split(' ').includes(selectedType);
        }
        form.elements.description.required = type.value === 'other' || (custom && Boolean(
            editingSameType ? row.details.description_required : configuredCosts[type.value]?.required,
        ));
        form.querySelector('[data-consultation-duration]').hidden = duration.disabled = !consultation;
        form.querySelector('[data-service-quantity]').hidden = quantity.disabled = consultation;
        form.querySelector('[data-service-discount]').hidden = discount.disabled = !consultation || !applyDiscount.checked;

        const visa = type.value === 'visa';
        const rates = feeOptions[option.value]?.rates;
        form.querySelector('[data-visa-option]').hidden = !rates || Object.keys(feeOptions).length < 2;
        form.querySelector('[data-no-visa-fees]').hidden = !!rates;
        let total = 0;
        for (const line of visaLines) {
            const key = line.dataset.visaLine;
            const price = rates?.[key];
            const input = line.querySelector('input');
            line.hidden = input.disabled = !price || !visa;
            if (price) {
                const lineTotal = price * Number(input.value);
                line.querySelector('[data-visa-rate]').textContent = money(price) + ' per applicant';
                line.querySelector('[data-visa-total]').textContent = money(lineTotal);
                total += lineTotal;
            }
        }

        const rate = custom ? null : (editingSameType ? row.details.rate : configuredCosts[type.value]?.amount);
        const subtotalLine = form.querySelector('[data-consultation-subtotal]');
        const discountLine = form.querySelector('[data-consultation-discount]');
        subtotalLine.hidden = !consultation;
        discountLine.hidden = !consultation || !applyDiscount.checked;
        if (rate != null) {
            quantity.readOnly = type.value === 'gsr';
            form.querySelector('[data-fixed-rate]').textContent = money(rate);
            form.querySelector('[data-rate-unit]').textContent = {
                translation: 'Per page', afp: 'Per check', gsr: 'One per application', consultation: 'Per 60 minutes',
            }[type.value];
            total = rate * (type.value === 'gsr' ? 1 : Number(quantity.value));
            if (consultation) {
                const subtotal = Math.round(rate * Number(duration.value) / 60);
                const percent = applyDiscount.checked ? Number(discount.value) : 0;
                const reduction = Math.round(subtotal * percent / 100);
                subtotalLine.querySelector('span').textContent = 'Subtotal (' + duration.value + ' min)';
                subtotalLine.querySelector('strong').textContent = money(subtotal);
                discountLine.querySelector('span').textContent = 'Discount (' + percent + '%)';
                discountLine.querySelector('strong').textContent = '− ' + money(reduction);
                total = subtotal - reduction;
            }
        }
        form.querySelector('[data-amount-label]').textContent = custom || type.value === 'other' ? 'Price (AUD)' : 'Amount (AUD)';
        totalBox.hidden = !(visa && rates) && rate == null;
        totalBox.querySelector('output').textContent = money(total);
        submit.disabled = busy || !type.value || (visa && !rates);
    }

    function chooseFees() {
        feeOptions = { ...configuredFees };
        if (row?.type === 'visa') {
            feeOptions[row.details.option] = row.details;
        }
        option.replaceChildren(...Object.entries(feeOptions).map(([key, value]) => new Option(value.name || 'Standard fee', key)));
        if (row?.type === 'visa') option.value = row.details.option;
    }

    function open(id) {
        row = rows[id] ?? null;
        historicalOption?.remove();
        historicalOption = null;
        if (renamedOption) {
            renamedOption.option.text = renamedOption.label;
            renamedOption = null;
        }
        form.reset();
        loadAgentFees();
        chooseFees();
        if (row) {
            const current = [...type.options].find(item => item.value === row.type);
            if (!current) {
                historicalOption = new Option(row.name, row.type);
                type.add(historicalOption);
            } else if (current.text !== row.name && (row.type in configuredCosts || row.type.startsWith('cost-'))) {
                renamedOption = { option: current, label: current.text };
                current.text = row.name;
            }
            type.value = row.type;
            for (const [key, value] of Object.entries(row.details)) {
                if (form.elements[key] && typeof value !== 'object') form.elements[key].value = value;
            }
            applyDiscount.checked = row.details.discount != null;
        }
        for (const line of visaLines) {
            const key = line.dataset.visaLine;
            if (key !== 'primary') line.querySelector('input').value = row?.details.quantities?.[key] ?? 0;
        }
        form.querySelector('[data-screenshot-status]').textContent = row?.screenshot
            ? 'Screenshot attached. Paste or choose an image to replace it.'
            : 'Paste a screenshot or choose a PNG, JPEG or WebP image.';
        dialog.querySelector('h2').textContent = row ? 'Edit service' : 'Add a service';
        submit.textContent = row ? 'Save' : 'Add';
        remove.hidden = !row;
        error.hidden = true;
        render();
        loadGst();
        dialog.showModal();
    }

    async function save(method) {
        if (busy) return;
        busy = true;
        error.hidden = true;
        remove.disabled = true;
        render();
        const body = method === 'DELETE' ? new FormData() : new FormData(form);
        if (method !== 'DELETE' && !gst.disabled) body.set('apply_gst', gst.checked ? '1' : '0');
        body.set('_token', form.elements._token.value);
        if (method !== 'POST') body.set('_method', method);

        try {
            const response = await fetch(row?.url ?? storeUrl, {
                method: 'POST', body, headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                const result = await response.json().catch(() => ({}));
                throw new Error(Object.values(result.errors ?? {}).flat().join('\n') || result.message || 'The service could not be saved. Try again.');
            }
            window.location.reload();
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
            busy = false;
            remove.disabled = false;
            render();
        }
    }

    document.getElementById('add-application-service').addEventListener('click', () => open(null));
    document.querySelectorAll('[data-edit-service]').forEach(button => {
        button.addEventListener('click', () => open(button.dataset.editService));
    });
    dialog.querySelectorAll('[data-service-close]').forEach(button => {
        button.addEventListener('click', () => { if (!busy) dialog.close(); });
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    form.addEventListener('input', render);
    agentVariation.addEventListener('change', prefillAgentAmount);
    type.addEventListener('change', () => {
        const sameType = row?.type === type.value;
        quantity.value = sameType ? row.details.quantity ?? 1 : 1;
        duration.value = sameType ? row.details.duration ?? 60 : 60;
        discount.value = sameType ? row.details.discount ?? '' : '';
        applyDiscount.checked = discount.value !== '';
        form.elements.description.value = sameType ? row.details.description ?? '' : '';
        form.elements.name.value = sameType ? row.details.name ?? '' : '';
        loadGst();
        const preset = configuredCosts[type.value]?.amount;
        amount.value = sameType ? row.details.amount ?? '' : isCustomCost() && preset != null ? (preset / 100).toFixed(2) : '';
        if (type.value === 'agent' && !sameType) prefillAgentAmount();
        render();
    });
    dialog.querySelectorAll('[data-duration-step]').forEach(button => {
        button.addEventListener('click', () => {
            if (button.dataset.durationStep === '1') duration.stepUp();
            else duration.stepDown();
            render();
        });
    });
    dialog.addEventListener('paste', event => {
        if (type.value !== 'oshc') return;
        const file = [...(event.clipboardData?.files ?? [])].find(item => item.type.startsWith('image/'));
        if (!file) return;
        event.preventDefault();
        const transfer = new DataTransfer();
        transfer.items.add(file);
        screenshot.files = transfer.files;
    });
    form.addEventListener('submit', event => { event.preventDefault(); save(row ? 'PATCH' : 'POST'); });
    remove.addEventListener('click', () => {
        if (window.confirm('Remove this service from the application?')) save('DELETE');
    });
})();
</script>
