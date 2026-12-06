@foreach ($sections as $section)
    @php
        [$heading, $fields, $condition] = $section + [2 => null];
    @endphp
    <fieldset class="rounded-lg border border-slate-200 px-4 pb-4" @isset($condition) data-condition="{{ $condition }}" data-show-when="1" @endisset>
        <legend class="px-2 font-semibold">{{ $heading }}</legend>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($fields as $name => $field)
                @php
                    $label = $field[0];
                    $type = $field[1] ?? 'text';
                    $value = old($name, $errors->any() && $type === 'funds' ? [] : ($values[$name] ?? ''));
                    $options = match ($type) {
                        'yesno' => [1 => 'Yes', 0 => 'No'],
                        default => is_array($type) ? array_combine($type, $type) : [],
                    };
                    $inputClass = 'block w-full rounded border border-slate-300 bg-white px-3 py-2';
                @endphp
                <div class="min-w-0 space-y-1" @isset($field[2]) data-condition="{{ $field[2] }}" data-show-when="{{ $field[3] ? '1' : '0' }}" @endisset>
                    @if ($type === 'funds')
                        <span class="block text-sm font-medium">{{ $label }}</span>
                        @foreach (['Self-funded', 'Family funded'] as $option)
                            <label class="block"><input type="checkbox" name="funds[]" value="{{ $option }}" @checked(in_array($option, (array) $value, true))> {{ $option }}</label>
                        @endforeach
                    @else
                        <label class="block text-sm font-medium" for="intake-{{ $name }}">{{ $label }}</label>
                        @if ($options)
                            <select id="intake-{{ $name }}" name="{{ $name }}" class="{{ $inputClass }}">
                                <option value="">Select</option>
                                @foreach ($options as $key => $option)
                                    <option value="{{ $key }}" @selected(is_scalar($value) && (string) $key === (string) $value)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($type === 'textarea')
                            <textarea id="intake-{{ $name }}" name="{{ $name }}" rows="3" maxlength="5000" class="{{ $inputClass }}">{{ is_scalar($value) ? $value : '' }}</textarea>
                        @elseif ($type === 'checkbox')
                            <input type="hidden" name="{{ $name }}" value="0">
                            <input id="intake-{{ $name }}" name="{{ $name }}" type="checkbox" value="1" @checked($value === true || (string) (is_scalar($value) ? $value : '') === '1')>
                        @else
                            <input id="intake-{{ $name }}" name="{{ $name }}"
                                type="{{ in_array($type, ['date', 'email', 'tel'], true) ? $type : 'text' }}"
                                value="{{ is_scalar($value) ? $value : '' }}" class="{{ $inputClass }}"
                                @if ($type === 'usi') maxlength="10" pattern="[A-Za-z0-9]{10}" title="10 letters or digits"
                                @elseif ($type === 'year') maxlength="4" inputmode="numeric" pattern="[0-9]{4}"
                                @elseif ($type !== 'date') maxlength="254" @endif>
                        @endif
                    @endif
                    @error($name)<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </fieldset>
@endforeach
<script>
    (() => {
        const form = document.currentScript.closest('form');
        const update = () => {
            for (const section of form.querySelectorAll('[data-condition]')) {
                const source = form.querySelector('#intake-' + section.dataset.condition);
                const active = source.type === 'checkbox' ? source.checked : source.value === '1';
                const visible = active === (section.dataset.showWhen === '1');
                section.hidden = !visible;
                for (const input of section.querySelectorAll('input, select, textarea')) {
                    input.disabled = !visible;
                }
            }
        };
        form.addEventListener('change', update);
        update();
    })();
</script>
