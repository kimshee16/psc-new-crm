@foreach (\App\Models\ServiceCost::GROUPS as $group => $heading)
    <section class="mb-5 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <h2 class="px-4 py-3 text-base font-bold">{{ $heading }}</h2>
        <table>
            <thead>
                <tr>
                    <th scope="col">Service</th>
                    <th scope="col">Pre-fill amount (AUD)</th>
                    <th scope="col">GST enabled</th>
                    <th scope="col">Description mandatory</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($serviceCosts->get($group, collect())->concat([null]) as $cost)
                    @php
                        $formId = $cost ? "cost-{$cost->id}" : "new-{$group}";
                        $formErrors = $errors->getBag($formId);
                        $retry = $formErrors->any();
                        $amount = $cost?->amount_cents;
                        $label = $cost?->name ?? "New {$heading} service";
                    @endphp
                    <tr>
                        <td>
                            <form id="{{ $formId }}" method="POST" action="{{ $cost ? route('configuration.service-costs.update', $cost) : route('configuration.service-costs.store') }}">
                                @csrf
                                @if ($cost)
                                    @method('PATCH')
                                @else
                                    <input type="hidden" name="group" value="{{ $group }}">
                                @endif
                                <input name="name" aria-label="{{ $label }} name" placeholder="Service name" value="{{ $retry ? old('name') : $cost?->name }}" class="config-control" maxlength="150" required>
                            </form>
                            @foreach ($formErrors->all() as $message)
                                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @endforeach
                        </td>
                        <td>
                            @if ($group === 'psc' || $cost?->key === 'translation')
                                <input form="{{ $formId }}" name="amount" aria-label="{{ $label }} amount in AUD" type="number" min="0" max="999999999.99" step="0.01" value="{{ $retry ? old('amount') : ($amount === null ? '' : number_format($amount / 100, 2, '.', '')) }}" class="config-control" @required($cost?->key !== null)>
                            @else
                                <span aria-hidden="true">&ndash;</span>
                            @endif
                        </td>
                        <td>
                            <input form="{{ $formId }}" type="checkbox" name="gst_enabled" value="1" aria-label="Enable GST for {{ $label }}" @checked($retry ? old('gst_enabled') : $cost?->gst_enabled)>
                        </td>
                        <td>
                            @if ($cost?->key === null)
                                <input form="{{ $formId }}" type="checkbox" name="description_required" value="1" aria-label="Require description for {{ $label }}" @checked($retry ? old('description_required') : $cost?->description_required)>
                            @else
                                <span aria-hidden="true">&ndash;</span>
                            @endif
                        </td>
                        <td>
                            <div class="config-row-actions">
                                <button form="{{ $formId }}" class="config-action bg-[#1f7890] text-white">{{ $cost ? 'Save' : 'Add' }}</button>
                                @if ($cost && $cost->key === null)
                                    <form method="POST" action="{{ route('configuration.service-costs.destroy', $cost) }}" onsubmit="return confirm('Remove this service cost option?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="config-action text-red-700">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endforeach
