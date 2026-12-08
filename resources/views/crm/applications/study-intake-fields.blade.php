@foreach ($sections as $section)
    @php
        [$heading, $fields, $condition] = $section + [2 => null];
    @endphp
    <fieldset data-intake-section class="rounded-lg border border-slate-200 px-4 pb-4" @isset($condition) data-condition="{{ $condition }}" data-show-when="{{ $section[3] ?? '1' }}" data-condition-mode="{{ isset($section[3]) ? 'minimum' : 'equals' }}" @endisset>
        <legend class="px-2 font-semibold">{{ $heading }} @if($intake->template === 'university')<span data-section-progress class="ml-1 text-xs font-normal text-slate-600"></span>@endif</legend>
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
                <div class="min-w-0 space-y-1" @isset($field[2]) data-condition="{{ $field[2] }}" data-show-when="{{ is_bool($field[3]) ? (int) $field[3] : $field[3] }}" @endisset>
                    @if (in_array($type, ['funds', 'multi'], true))
                        <span class="block text-sm font-medium">{{ $label }}</span>
                        @foreach ($field[4] ?? ['Self-funded', 'Family funded'] as $option)
                            <label class="block"><input type="checkbox" name="{{ $name }}[]" value="{{ $option }}" @checked(in_array($option, (array) $value, true))> {{ $option }}</label>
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
                        @elseif ($type === 'signature')
                            <div data-signature>
                                <input type="hidden" id="intake-{{ $name }}" name="{{ $name }}" value="{{ is_string($value) && preg_match('/\Adata:image\/png;base64,[a-zA-Z0-9+\/=]+\z/D', $value) ? $value : '' }}">
                                <canvas width="600" height="180" class="w-full max-w-[600px] touch-none rounded border border-slate-300 bg-white" aria-label="Signature drawing area"></canvas>
                                <input type="file" accept="image/png,image/jpeg,image/webp" aria-label="Upload signature image" class="text-sm">
                                <button type="button" class="text-sm font-semibold text-[#1f7890] underline">Clear signature</button>
                            </div>
                        @elseif ($type === 'textarea')
                            <textarea id="intake-{{ $name }}" name="{{ $name }}" rows="3" maxlength="5000" class="{{ $inputClass }}">{{ is_scalar($value) ? $value : '' }}</textarea>
                        @elseif ($type === 'checkbox')
                            <input type="hidden" name="{{ $name }}" value="0">
                            <input id="intake-{{ $name }}" name="{{ $name }}" type="checkbox" value="1" @checked($value === true || (string) (is_scalar($value) ? $value : '') === '1')>
                        @else
                            <input id="intake-{{ $name }}" name="{{ $name }}"
                                type="{{ $type === 'count' ? 'number' : (in_array($type, ['date', 'email', 'tel', 'month'], true) ? $type : 'text') }}"
                                value="{{ is_scalar($value) ? $value : '' }}" class="{{ $inputClass }}"
                                @if ($type === 'usi') maxlength="10" pattern="[A-Za-z0-9]{10}" title="10 letters or digits"
                                @elseif ($type === 'year') maxlength="4" inputmode="numeric" pattern="[0-9]{4}"
                                @elseif ($type === 'count') min="0" max="20" step="1"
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
                if (!source) continue;
                const value = source.type === 'checkbox' ? (source.checked ? '1' : '0') : source.value;
                const expected = section.dataset.showWhen;
                const visible = !section.parentElement.closest('[hidden]') && !source.disabled && (
                    section.dataset.conditionMode === 'minimum' ? Number(value) >= Number(expected)
                        : expected === 'blank' ? value.trim() === ''
                        : value === expected || (expected === '0' && value === '')
                );
                section.hidden = !visible;
                for (const input of section.querySelectorAll('input, select, textarea')) {
                    input.disabled = !visible;
                }
            }
            for (const section of form.querySelectorAll('[data-intake-section]')) {
                const label = section.querySelector('[data-section-progress]');
                if (!label) continue;
                const controls = [...section.querySelectorAll('input[name], select[name], textarea[name]')]
                    .filter(field => !field.disabled && (field.type !== 'hidden' || field.name === 'signature'));
                const count = controls.filter(field => field.type === 'checkbox' ? field.checked : field.value.trim() !== '').length;
                label.textContent = count === 0 ? 'Blank' : count === controls.length ? 'Complete' : 'Started';
            }
        };
        for (const pad of form.querySelectorAll('[data-signature]')) {
            const canvas = pad.querySelector('canvas');
            const ctx = canvas.getContext('2d');
            const value = pad.querySelector('input[type=hidden]');
            const imageInput = pad.querySelector('input[type=file]');
            const persist = () => { value.value = canvas.toDataURL('image/png'); update(); };
            const drawImage = (url, save) => {
                const image = new Image();
                image.onload = () => {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    const scale = Math.min(canvas.width / image.width, canvas.height / image.height);
                    ctx.drawImage(image, 0, 0, image.width * scale, image.height * scale);
                    if (save) persist();
                };
                image.src = url;
            };
            let pointer = null;
            const position = event => {
                const rect = canvas.getBoundingClientRect();
                return [(event.clientX - rect.left) * canvas.width / rect.width, (event.clientY - rect.top) * canvas.height / rect.height];
            };
            canvas.addEventListener('pointerdown', event => {
                if (value.disabled || value.matches(':disabled') || pointer !== null) return;
                pointer = event.pointerId;
                canvas.setPointerCapture(pointer);
                ctx.beginPath();
                ctx.moveTo(...position(event));
            });
            canvas.addEventListener('pointermove', event => {
                if (pointer !== event.pointerId) return;
                ctx.lineWidth = 2;
                ctx.lineCap = 'round';
                ctx.lineTo(...position(event));
                ctx.stroke();
                persist();
            });
            const stop = () => { pointer = null; };
            canvas.addEventListener('pointerup', stop);
            canvas.addEventListener('pointercancel', stop);
            imageInput.addEventListener('change', () => {
                const file = imageInput.files[0];
                if (!file || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 4 * 1024 * 1024) {
                    imageInput.value = '';
                    return;
                }
                const reader = new FileReader();
                reader.addEventListener('load', () => drawImage(reader.result, true));
                reader.readAsDataURL(file);
            });
            pad.querySelector('button').addEventListener('click', () => {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                imageInput.value = value.value = '';
                update();
            });
            if (value.value) drawImage(value.value, false);
        }
        form.addEventListener('change', update);
        form.addEventListener('input', update);
        update();
    })();
</script>
